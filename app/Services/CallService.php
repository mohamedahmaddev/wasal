<?php

namespace App\Services;

use App\Events\CallSignal;
use App\Models\Call;
use App\Models\CallCandidate;
use App\Models\Message;
use App\Notifications\SocialActivity;
use App\Models\User;

/**
 * Voice and video calls are peer to peer: the server never carries the media.
 * All it does is hold the offer/answer, pass ICE candidates between the two
 * people, and keep a row so a call that rang while the phone was asleep can be
 * picked up when it wakes.
 */
class CallService
{
    public function start(User $caller, User $callee, string $kind, array $offer): Call
    {
        if ($caller->id === $callee->id) {
            abort(422, __('مش ممكن تكلم نفسك.'));
        }

        // A ring is louder than a message, so it follows the same door: whoever
        // set "who can message me" to followers or off cannot be rung past it.
        if (! $caller->canMessage($callee)) {
            abort(403, __('مش ممكن تكلم الشخص ده.'));
        }

        // Busy: a person can only be in one answered call at a time. Without
        // this, ringing someone mid-call would quietly kill the call they are on.
        $inCall = fn (int $id) => Call::where('status', Call::STATUS_ACCEPTED)
            ->where(fn ($q) => $q->where('caller_id', $id)->orWhere('callee_id', $id))
            ->exists();

        if ($inCall($callee->id)) {
            abort(409, __(':name مشغول في مكالمة تانية دلوقتي.', ['name' => $callee->name ?: $callee->username]));
        }

        if ($inCall($caller->id)) {
            abort(409, __('انت في مكالمة شغالة، اقفلها الأول.'));
        }

        // One live call per pair: a second tap on the call button must not ring twice.
        $existing = Call::where('caller_id', $caller->id)
            ->where('callee_id', $callee->id)
            ->where('status', Call::STATUS_RINGING)
            ->latest('id')
            ->first();

        if ($existing && $existing->created_at?->gt(now()->subMinute())) {
            $existing->update(['offer' => $offer, 'kind' => $kind]);

            return $existing->fresh(['caller', 'callee']);
        }

        // A person can only be in one call at a time; an older unanswered ring is dead.
        Call::where('callee_id', $callee->id)
            ->where('status', Call::STATUS_RINGING)
            ->get()
            ->each(function (Call $old) {
                $old->update(['status' => Call::STATUS_MISSED, 'ended_at' => now()]);
                $this->logInChat($old->fresh());
            });

        $call = Call::create([
            'caller_id' => $caller->id,
            'callee_id' => $callee->id,
            'kind' => $kind,
            'status' => Call::STATUS_RINGING,
            'offer' => $offer,
        ]);

        $this->signal($callee->id, 'incoming', $call->fresh(['caller', 'callee']));

        return $call->fresh(['caller', 'callee']);
    }

    public function answer(Call $call, User $callee, array $answer): Call
    {
        $this->guard($call, $callee);

        if ($call->callee_id !== $callee->id) {
            abort(403, __('المكالمة دي مش ليك.'));
        }

        if ($call->status !== Call::STATUS_RINGING) {
            abort(409, __('المكالمة خلصت.'));
        }

        $call->update([
            'status' => Call::STATUS_ACCEPTED,
            'answer' => $answer,
            'answered_at' => now(),
        ]);

        $call = $call->fresh(['caller', 'callee']);
        $this->signal($call->caller_id, 'answered', $call);

        return $call;
    }

    public function decline(Call $call, User $callee): Call
    {
        $this->guard($call, $callee);

        if ($call->callee_id !== $callee->id) {
            abort(403, __('المكالمة دي مش ليك.'));
        }

        // Only a ring can be declined. Once the call is answered, "decline" is
        // really "hang up", and rewriting it as declined would lose the record
        // of a call that was actually held.
        if ($call->status !== Call::STATUS_RINGING) {
            return $this->end($call, $callee);
        }

        $call->update([
            'status' => Call::STATUS_DECLINED,
            'ended_at' => now(),
            'ended_by' => $callee->id,
        ]);

        $call = $call->fresh(['caller', 'callee']);
        $this->logInChat($call);
        $this->signal($call->caller_id, 'declined', $call);

        return $call;
    }

    public function candidate(Call $call, User $user, array $candidate): void
    {
        $this->guard($call, $user);

        if (! $call->isOpen()) {
            return;         // late candidates from a call that already ended are noise
        }

        CallCandidate::create(['call_id' => $call->id, 'from_user_id' => $user->id, 'candidate' => $candidate]);

        CallSignal::dispatch($call->otherSideId($user->id), 'ice', [
            'call_id' => $call->id,
            'from' => $user->id,
            'candidate' => $candidate,
        ]);
    }

    public function end(Call $call, User $user): Call
    {
        $this->guard($call, $user);

        $wasOpen = $call->isOpen();
        if ($wasOpen) {
            $call->update([
                'status' => $call->status === Call::STATUS_RINGING ? Call::STATUS_MISSED : Call::STATUS_ENDED,
                'ended_at' => now(),
                'ended_by' => $user->id,
            ]);
        }

        $call = $call->fresh(['caller', 'callee']);
        if ($wasOpen) {
            $this->logInChat($call);
        }
        $this->signal($call->otherSideId($user->id), 'ended', $call);

        return $call;
    }

    /** Calls still ringing for me: what a phone that just opened the app needs. */
    public function pendingFor(User $user): array
    {
        // A ring nobody answered for 45s is a missed call, whether or not the caller's phone said so.
        Call::where('callee_id', $user->id)
            ->where('status', Call::STATUS_RINGING)
            ->where('created_at', '<', now()->subSeconds(45))
            ->get()
            ->each(function (Call $old) {
                $old->update(['status' => Call::STATUS_MISSED, 'ended_at' => now()]);
                $this->logInChat($old->fresh());
            });

        return Call::with(['caller', 'callee'])
            ->where('callee_id', $user->id)
            ->where('status', Call::STATUS_RINGING)
            ->where('created_at', '>=', now()->subMinute())
            ->latest('id')
            ->get()
            ->map(fn (Call $call) => $call->toPayload())
            ->all();
    }

    /**
     * The other side's candidates the caller has not seen yet. The websocket is
     * the fast path; this is what makes a call work when the socket was asleep.
     *
     * @return array<int, array{id:int, candidate:array<string, mixed>}>
     */
    public function candidatesFor(Call $call, User $user, int $after = 0): array
    {
        $this->guard($call, $user);

        return CallCandidate::where('call_id', $call->id)
            ->where('from_user_id', '!=', $user->id)
            ->where('id', '>', $after)
            ->orderBy('id')
            ->limit(200)
            ->get()
            ->map(fn (CallCandidate $c) => ['id' => $c->id, 'candidate' => $c->candidate])
            ->all();
    }

    /**
     * Missed calls the person has not looked at yet: the number on the calls
     * tab. Anything from before their last visit to the calls page is old news.
     */
    public function unseenMissedFor(User $user): int
    {
        return Call::where('callee_id', $user->id)
            ->where('status', Call::STATUS_MISSED)
            // Never opened the calls page: everything missed counts.
            ->when($user->calls_seen_at, fn ($q, $since) => $q->where('created_at', '>', $since))
            ->count();
    }

    /** Opening the calls page (or the app's calls tab) clears the badge. */
    public function markSeen(User $user): void
    {
        $user->forceFill(['calls_seen_at' => now()])->save();
    }

    private function guard(Call $call, User $user): void
    {
        if (! $call->involves($user->id)) {
            abort(403, __('المكالمة دي مش ليك.'));
        }
    }

    private function signal(int $toUserId, string $type, Call $call): void
    {
        // Reverb drops events over 10 KB, and a video call carrying both SDPs
        // lands just over it, which made every video answer and end a 500. Send
        // only what the other side needs: the offer while ringing, the answer
        // once it is answered, and a bare status nudge for the end. Everything
        // else is read from the call itself.
        $payload = $call->toPayload();

        if ($type === 'answered') {
            unset($payload['offer']);
        } elseif (! in_array($type, ['incoming'], true)) {
            $payload = array_intersect_key($payload, array_flip(['id', 'status', 'kind', 'caller_id', 'callee_id', 'answered_at', 'ended_at', 'created_at']));
        }

        CallSignal::dispatch($toUserId, $type, ['call' => $payload]);
    }

    /** A line in the chat saying a call happened: missed, declined or how long it lasted. */
    public function logInChat(Call $call): void
    {
        // A call line is a message in the chat, so it follows the same door: a
        // blocked pair gets no line, no alert and no conversation resurfacing.
        $caller = $call->caller;
        $callee = $call->callee;

        if (! $caller || ! $callee || $caller->hasBlocked($callee) || $callee->hasBlocked($caller)) {
            return;
        }

        $label = $call->kind === Call::KIND_VIDEO ? 'مكالمة فيديو' : 'مكالمة صوتية';
        $body = match ($call->status) {
            Call::STATUS_MISSED => '📞 '.$label.' فايتة',
            Call::STATUS_DECLINED => '📞 '.$label.' اترفضت',
            Call::STATUS_ENDED => '📞 '.$label.($call->answered_at && $call->ended_at
                ? ' • '.gmdate('i:s', max(0, $call->answered_at->diffInSeconds($call->ended_at, true)))
                : ''),
            default => null,
        };

        if ($body === null) {
            return;
        }

        Message::create([
            'sender_id' => $call->caller_id,
            'receiver_id' => $call->callee_id,
            'body' => $body,
            'read_at' => $call->status === Call::STATUS_ENDED ? now() : null,
        ]);

        // A missed call also lands in the callee's alerts, so somebody who was
        // away from the screen still finds out. Declined and ended calls are
        // already visible to both sides while they happen.
        if ($call->status !== Call::STATUS_MISSED) {
            return;
        }

        $url = route('calls.index', ['filter' => 'missed'], false);
        $alreadyUnread = $callee->unreadNotifications()->get()
            ->contains(fn ($notification) => ($notification->data['url'] ?? null) === $url);

        if (! $alreadyUnread) {
            $callee->notify(new SocialActivity(
                message: __(':name اتصل بيك ومحدش رد 📞', ['name' => $caller->name ?: $caller->username]),
                url: $url,
            ));
        }
    }
}
