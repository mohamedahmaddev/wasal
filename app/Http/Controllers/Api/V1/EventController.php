<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\Event;
use App\Models\EventComment;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** What is coming up, and answering it, for the app. */
class EventController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $past = $request->boolean('past');
        $me = $request->user();

        $events = Event::query()
            ->where(function ($query) use ($me, $past) {
                $query->where('privacy', 'public');

                if ($me !== null) {
                    // Mine, and the private ones I was invited to: a phone that
                    // only listed public events hid both.
                    $query->orWhere(fn ($inner) => $inner
                        ->where(fn ($own) => $own
                            ->where('user_id', $me->id)
                            ->orWhereHas('invites', fn ($invite) => $invite->where('invited_id', $me->id))));
                }
            })
            ->when($past, fn ($query) => $query->past(), fn ($query) => $query->upcoming())
            ->with('host')
            ->withCount(['going as going_count', 'interested as interested_count', 'comments as comments_count'])
            ->limit(30)
            ->get();

        return response()->json([
            'data' => $events->map(fn (Event $event) => self::event($event, auth()->user()))->values(),
        ]);
    }

    public function show(Request $request, Event $event): JsonResponse
    {
        abort_unless($event->canSee($request->user()), 404);

        return response()->json(['data' => self::event(self::loaded($event), $request->user())]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'place' => ['nullable', 'string', 'max:120'],
            'starts_at' => ['required', 'date', 'after:now'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'privacy' => ['nullable', 'in:public,private'],
        ]);

        $event = Event::create([
            'user_id' => $request->user()->id,
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'place' => $data['place'] ?? null,
            'starts_at' => $data['starts_at'],
            'ends_at' => $data['ends_at'] ?? null,
            'privacy' => $data['privacy'] ?? 'public',
        ]);

        // Whoever made the event is coming to it.
        $event->attendees()->create(['user_id' => $request->user()->id, 'status' => 'going']);

        return response()->json(
            ['data' => self::event(self::loaded($event), $request->user())],
            201,
        );
    }

    public function update(Request $request, Event $event): JsonResponse
    {
        abort_unless($event->isHostedBy($request->user()), 403);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'place' => ['nullable', 'string', 'max:120'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'privacy' => ['nullable', 'in:public,private'],
        ]);

        $event->update([
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'place' => $data['place'] ?? null,
            'starts_at' => $data['starts_at'],
            'ends_at' => $data['ends_at'] ?? null,
            'privacy' => $data['privacy'] ?? 'public',
        ]);

        return response()->json(['data' => self::event(self::loaded($event), $request->user())]);
    }

    /** The host swaps the event's cover picture; the old one goes. */
    public function cover(Request $request, Event $event): JsonResponse
    {
        abort_unless($event->isHostedBy($request->user()), 403);

        $request->validate([
            'image' => ['required', 'image', 'mimes:jpg,jpeg,png,gif,webp', 'max:12288'],
        ], [], ['image' => __('صورة الغلاف')]);

        $media = app(\App\Services\MediaService::class);
        $old = $event->cover;
        $event->forceFill(['cover' => $media->store($request->file('image'), 'covers', \App\Services\MediaService::COVER_RATIO)])->save();
        $media->delete($old);

        return response()->json(['data' => self::event(self::loaded($event), $request->user())]);
    }

    public function destroy(Request $request, Event $event): JsonResponse
    {
        abort_unless($event->isHostedBy($request->user()), 403);

        $event->delete();

        return response()->json(['ok' => true]);
    }

    public function join(Request $request, Event $event): JsonResponse
    {
        // Answering needs the event's own door: without this a guessed id let
        // anyone join a private event and read it back in the response.
        abort_unless($event->canSee($request->user()), 404);

        $data = $request->validate(['status' => ['nullable', 'in:going,interested']]);

        $event->attendees()->updateOrCreate(
            ['user_id' => $request->user()->id],
            ['status' => $data['status'] ?? 'going'],
        );

        return response()->json(['data' => self::event(self::loaded($event), $request->user())]);
    }

    public function invite(Request $request, Event $event): JsonResponse
    {
        $me = $request->user();
        abort_unless($event->isHostedBy($me) || $event->statusFor($me) !== null, 403);

        $data = $request->validate(['user_id' => ['required', 'integer', 'exists:users,id']]);
        $invited = User::findOrFail($data['user_id']);

        abort_if($invited->id === $me->id, 422);
        abort_if($invited->hasBlocked($me) || $me->hasBlocked($invited), 404);
        abort_if($event->statusFor($invited) !== null, 422);

        $invite = $event->invites()->firstOrCreate(
            ['invited_id' => $invited->id],
            ['inviter_id' => $me->id],
        );

        if ($invite->wasRecentlyCreated) {
            $invited->notify(new \App\Notifications\SocialActivity(
                message: __(':name داعيك لمناسبة :title 🎉', ['name' => $me->name, 'title' => $event->title]),
                url: route('events.show', $event, false),
                kind: 'event',
                actorId: $me->id,
            ));
        }

        return response()->json(['ok' => true, 'invited' => $invite->wasRecentlyCreated]);
    }

    public function leave(Request $request, Event $event): JsonResponse
    {
        $event->attendees()->where('user_id', $request->user()->id)->delete();

        return response()->json(['data' => self::event(self::loaded($event), $request->user())]);
    }

    /** The conversation on an event page, for the app. */
    public function comments(Request $request, Event $event): JsonResponse
    {
        abort_unless($event->canSee($request->user()), 404);

        $rows = $event->comments()->whereNotIn('user_id', $request->user()?->blockedUserIds() ?? [])->with('user')->oldest()->limit(100)->get();

        return response()->json([
            'data' => $rows->map(fn (EventComment $c) => self::commentRow($c, $request->user()))->values(),
        ]);
    }

    public function comment(Request $request, Event $event): JsonResponse
    {
        $me = $request->user();
        abort_unless($event->canSee($me), 403);

        $data = $request->validate(['body' => ['required', 'string', 'max:1000']]);

        $comment = $event->comments()->create(['user_id' => $me->id, 'body' => $data['body']]);
        $comment->load('user');

        if (! $event->isHostedBy($me)) {
            $event->host?->notify(new \App\Notifications\SocialActivity(
                message: __(':name كتب على مناسبتك :title 💬', ['name' => $me->name, 'title' => $event->title]),
                url: route('events.show', $event, false),
                kind: 'event',
                actorId: $me->id,
            ));
        }

        return response()->json(['data' => self::commentRow($comment, $me)], 201);
    }

    public function deleteComment(Request $request, Event $event, EventComment $comment): JsonResponse
    {
        abort_unless($comment->event_id === $event->id, 404);

        $me = $request->user();
        abort_unless($comment->user_id === $me->id || $event->isHostedBy($me), 403);

        $comment->delete();

        return response()->json(['ok' => true]);
    }

    /** @return array<string, mixed> */
    private static function commentRow(EventComment $comment, ?User $me): array
    {
        return [
            'id' => $comment->id,
            'body' => $comment->body,
            'created_at' => $comment->created_at?->toIso8601String(),
            'mine' => $me !== null && $comment->user_id === $me->id,
            'user' => new UserResource($comment->user),
        ];
    }

    private static function loaded(Event $event): Event
    {
        return $event->fresh()->load(['host', 'attendees.user'])->loadCount([
            'going as going_count',
            'interested as interested_count',
            'comments as comments_count',
        ]);
    }

    /** @return array<string, mixed> */
    public static function event(Event $event, ?User $me): array
    {
        return [
            'id' => $event->id,
            'title' => $event->title,
            'description' => $event->description,
            'place' => $event->place,
            'privacy' => $event->privacy,
            'starts_at' => $event->starts_at?->toIso8601String(),
            'ends_at' => $event->ends_at?->toIso8601String(),
            'cover' => $event->coverUrl(),
            'host' => $event->host ? new UserResource($event->host) : null,
            'going' => $event->going_count ?? $event->going()->count(),
            'interested' => $event->interested_count ?? $event->interested()->count(),
            'comments' => $event->comments_count ?? $event->comments()->count(),
            'my_status' => $event->statusFor($me),
            'people' => $event->relationLoaded('attendees')
                ? $event->attendees
                    ->filter(fn ($a) => $a->user !== null)
                    // Someone I blocked does not sit in my guest list either.
                    ->reject(fn ($a) => $me !== null && $a->user->id !== $me->id && $me->hasBlocked($a->user))
                    ->take(40)
                    ->map(fn ($a) => [
                        'id' => $a->user->id,
                        'name' => $a->user->name,
                        'username' => $a->user->username,
                        'avatar' => \App\Services\MediaService::signedUrlFor($a->user->avatar),
                        'status' => $a->status,
                    ])
                    ->values()
                : null,
        ];
    }
}
