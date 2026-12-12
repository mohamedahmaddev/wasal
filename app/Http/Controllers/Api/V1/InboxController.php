<?php

namespace App\Http\Controllers\Api\V1;

use App\Data\SendMessageData;
use App\Events\MessageSent;
use App\Events\MessagesRead;
use App\Http\Controllers\Controller;
use App\Models\Message;
use App\Models\MessageReaction;
use App\Models\User;
use App\Notifications\SocialActivity;
use App\Repositories\Contracts\MessageRepositoryInterface;
use App\Repositories\Contracts\UserRepositoryInterface;
use App\Services\CallService;
use App\Services\ChatService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/** Notifications and direct messages for the mobile app. */
class InboxController extends Controller
{
    public function __construct(private MessageRepositoryInterface $messages, private UserRepositoryInterface $users, private CallService $calls) {}

    public static function message(Message $m, User $me): array
    {
        $deleted = (bool) $m->deleted_at;

        return [
            'id' => $m->id,
            'mine' => $m->sender_id === $me->id,
            'kind' => $m->kind,
            'body' => $deleted ? null : $m->body,
            'image' => $deleted ? null : \App\Services\MediaService::signedUrlFor($m->image),
            'video' => $deleted ? null : \App\Services\MediaService::signedUrlFor($m->video),
            'audio' => $deleted ? null : \App\Services\MediaService::signedUrlFor($m->audio),
            'deleted' => $deleted,
            'edited' => (bool) $m->edited_at && ! $deleted,
            'read' => (bool) $m->read_at,
            'reply_to_id' => $m->reply_to_id,
            'reply_to' => $m->reply_to_id && $m->relationLoaded('replyTo') && $m->replyTo
                ? ['id' => $m->replyTo->id, 'snippet' => $m->replyTo->snippet(), 'mine' => $m->replyTo->sender_id === $me->id]
                : null,
            'forwarded_from' => $m->forwarded_from_id && $m->relationLoaded('forwardedFrom') && $m->forwardedFrom
                ? [
                    'id' => $m->forwardedFrom->id,
                    'sender' => $m->forwardedFrom->sender?->name,
                ]
                : null,
            'client_id' => $m->client_id,
            'reactions' => $m->relationLoaded('reactions') ? $m->reactions->map(fn ($r) => ['user_id' => $r->user_id, 'emoji' => $r->emoji])->values() : [],
            'created_at' => $m->created_at?->toIso8601String(),
            'updated_at' => $m->updated_at?->toIso8601String(),
        ];
    }

    public function counts(Request $request): JsonResponse
    {
        $me = $request->user();

        return response()->json([
            'messages' => $this->messages->unreadCountFor($me),
            'notifications' => \App\Notifications\SocialActivity::exceptActors($me->unreadNotifications(), $me->blockedUserIds())->count(),
            'missed_calls' => $this->calls->unseenMissedFor($me),
        ]);
    }

    public function notifications(Request $request): JsonResponse
    {
        $kind = $request->query('type');
        $kind = is_string($kind) && in_array($kind, \App\Notifications\SocialActivity::KINDS, true) ? $kind : null;

        $query = \App\Notifications\SocialActivity::exceptActors($request->user()->notifications(), $request->user()->blockedUserIds());

        if ($kind !== null) {
            \App\Notifications\SocialActivity::whereKind($query, $kind);
        }

        if ($request->boolean('unread')) {
            $query->whereNull('read_at');
        }

        $p = $query->paginate(20);

        // The bell says who did it, so each row carries the person's face.
        $actors = \App\Models\User::whereIn('id', $p->getCollection()
            ->map(fn ($n) => $n->data['actor_id'] ?? null)
            ->filter()->unique()->values()->all())->get()->keyBy('id');

        // Ten people liking the same post is one piece of news, not ten rows.
        $rows = [];
        foreach ($p->getCollection() as $n) {
            $kindOf = (string) ($n->data['kind'] ?? '');
            $key = in_array($kindOf, ['like', 'reaction'], true)
                ? $kindOf.'|'.(string) ($n->data['url'] ?? '')
                : 'id|'.$n->id;

            if (isset($rows[$key])) {
                $rows[$key]['others']++;
                continue;
            }

            $rows[$key] = ['n' => $n, 'others' => 0];
        }

        return response()->json([
            'data' => collect($rows)->map(function ($row) use ($actors) {
                $n = $row['n'];
                $actor = $actors->get($n->data['actor_id'] ?? 0);

                return [
                'id' => $n->id,
                'message' => \App\Support\NotificationText::for($n->data),
                'url' => \App\Notifications\SocialActivity::urlFor((array) $n->data),
                'kind' => $n->data['kind'] ?? null,
                'read' => $n->read_at !== null,
                'created_at' => $n->created_at?->toIso8601String(),
                'others' => $row['others'],
                'actor' => $actor === null ? null : [
                    'id' => $actor->id,
                    'name' => $actor->name,
                    'username' => $actor->username,
                    'avatar' => \App\Services\MediaService::signedUrlFor($actor->avatar),
                ],
                ];
            })->values(),
            'page' => $p->currentPage(),
            'has_more' => $p->hasMorePages(),
        ]);
    }

    public function readAllNotifications(Request $request): JsonResponse
    {
        $request->user()->unreadNotifications->markAsRead();

        return response()->json(['ok' => true]);
    }

    public function conversations(Request $request): JsonResponse
    {
        $me = $request->user();

        $muted = \App\Models\ChatMute::idsFor($me);
        $pinned = \App\Models\ChatPin::idsFor($me);

        $partnerIds = $this->messages->partnerIds($me)->all();
        // Two queries for the whole list instead of two per conversation.
        $lasts = $this->messages->lastWithEach($me, $partnerIds);
        $unread = $this->messages->unreadCountsFrom($me, $partnerIds);

        $rows = $this->users->byIds($partnerIds)
            ->map(fn (User $u) => ['partner' => $u, 'last' => $lasts[$u->id] ?? null, 'unread' => $unread[$u->id] ?? 0])
            ->sortByDesc(fn ($c) => $c['last']?->created_at)
            // Pinned conversations sit on top; the newest still leads inside each group.
            ->sortBy(fn ($c) => in_array($c['partner']->id, $pinned, true) ? 0 : 1)
            ->values();

        // An archived conversation stays out of the way until the person brings
        // it back or the other one writes something new, exactly like the website.
        $archivedAt = \App\Models\ChatArchive::mapFor($me);
        $isArchived = fn (array $c) => isset($archivedAt[$c['partner']->id])
            && ($c['last'] === null || $c['last']->created_at->lte($archivedAt[$c['partner']->id]));

        return response()->json(['data' => $rows->map(fn ($c) => [
            'archived' => $isArchived($c),
            'partner' => ContentController::user($c['partner']) + [
                'online' => $c['partner']->sharesPresenceWith($me) && $c['partner']->isOnline(),
                'presence' => $c['partner']->presenceLabel($me),
            ],
            'last' => $c['last'] ? ['snippet' => $c['last']->snippet(), 'mine' => $c['last']->sender_id === $me->id, 'at' => $c['last']->created_at?->toIso8601String()] : null,
            'unread' => $c['unread'],
            'muted' => in_array($c['partner']->id, $muted, true),
            'pinned' => in_array($c['partner']->id, $pinned, true),
        ])->values()]);
    }

    /** Search inside one conversation: the same results the website shows. */
    /**
     * The inbox search: the same words, looked for in every conversation the
     * person is part of, grouped by the person they were talking to.
     */
    public function searchAll(Request $request): JsonResponse
    {
        $me = $request->user();
        $q = trim((string) $request->query('q', ''));

        if (mb_strlen($q) < 2) {
            return response()->json(['query' => $q, 'data' => []]);
        }

        $rows = $this->messages->searchAll($me, $q);

        $partnerOf = fn ($message) => $message->sender_id === $me->id ? $message->receiver_id : $message->sender_id;

        $partners = User::whereIn('id', $rows->map($partnerOf)->unique()->values()->all())->get()->keyBy('id');

        $groups = $rows
            ->groupBy($partnerOf)
            ->map(function ($messages, $partnerId) use ($partners, $me) {
                $partner = $partners->get($partnerId);
                if ($partner === null) {
                    return null;
                }

                return [
                    'partner' => [
                        'id' => $partner->id,
                        'username' => $partner->username,
                        'name' => $partner->name,
                        'avatar' => $partner->avatarUrl(),
                    ],
                    'count' => $messages->count(),
                    'messages' => $messages->map(fn ($message) => [
                        'id' => $message->id,
                        'body' => \Illuminate\Support\Str::limit((string) $message->body, 160),
                        'mine' => $message->sender_id === $me->id,
                        'at' => $message->created_at?->toIso8601String(),
                    ])->values(),
                ];
            })
            ->filter()
            ->values();

        return response()->json(['query' => $q, 'data' => $groups]);
    }

    /** The photos and videos of one conversation, for the app's media grid. */
    public function media(Request $request, User $user): JsonResponse
    {
        $me = $request->user();
        abort_if($me->id === $user->id, 404);
        abort_if(! $me->canMessage($user) && ! $this->messages->hasConversation($me, $user), 403);

        $before = (int) $request->query('before', 0);
        $rows = $this->messages->mediaBetween($me, $user, 48, $before > 0 ? $before : null);

        return response()->json([
            'data' => $rows->map(fn ($message) => [
                'id' => $message->id,
                'kind' => $message->video ? 'video' : 'image',
                'url' => \App\Services\MediaService::signedUrlFor($message->video ?: $message->image),
                'thumb' => \App\Services\MediaService::signedUrlFor($message->image),
                'at' => $message->created_at?->toIso8601String(),
                'mine' => $message->sender_id === $me->id,
            ])->values(),
            // A full page means there is probably more behind it.
            'more' => $rows->count() === 48,
        ]);
    }

    public function search(Request $request, User $user): JsonResponse
    {
        $me = $request->user();
        abort_if($me->id === $user->id, 404);
        abort_if(! $me->canMessage($user) && ! $this->messages->hasConversation($me, $user), 403);

        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json(['query' => $q, 'data' => []]);
        }

        $rows = $this->messages->search($me, $user, $q);

        return response()->json([
            'query' => $q,
            'data' => $rows->map(fn ($message) => [
                'id' => $message->id,
                'body' => \Illuminate\Support\Str::limit($message->snippet(), 160),
                'mine' => $message->sender_id === $me->id,
                'at' => $message->created_at?->toIso8601String(),
            ])->values(),
        ]);
    }

    public function messages(Request $request, User $user): JsonResponse
    {
        $me = $request->user();
        abort_if($me->id === $user->id, 404);
        abort_if(! $me->canMessage($user) && ! $this->messages->hasConversation($me, $user), 403);

        $after = (int) $request->query('after', 0);
        $before = (int) $request->query('before', 0);

        // Opening the chat or polling for new messages clears the unread flag.
        // Scrolling back for older pages is just reading history, so it must
        // not run an UPDATE on every scroll on a slow free database.
        if ($before === 0 && $this->messages->markRead($user, $me) > 0) {
            try {
                MessagesRead::dispatch($user->id, $me->id);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        $limit = min(60, max(10, (int) $request->query('limit', 30)));

        $hasMore = false;
        if ($after > 0) {
            $rows = $this->messages->after($me, $user, $after);
        } else {
            [$rows, $hasMore] = $this->messages->conversationPage($me, $user, $limit, $before > 0 ? $before : null);
        }
        $rows->loadMissing(['reactions', 'replyTo', 'forwardedFrom.sender']);

        return response()->json([
            'data' => $rows->map(fn ($m) => self::message($m, $me))->values(),
            'has_more' => $hasMore,
        ]);
    }

    public function send(Request $request, User $user, ChatService $chat): JsonResponse
    {
        $me = $request->user();
        abort_if($me->id === $user->id, 404);
        abort_unless($me->canMessage($user), 403);

        $v = $request->validate([
            'body' => ['nullable', 'string', 'max:2000'],
            'client_id' => ['nullable', 'string', 'max:40'],
            'reply_to_id' => ['nullable', 'integer'],
            'forward_of' => ['nullable', 'integer'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,gif,webp', 'max:5120'],
            'audio' => ['nullable', 'file', 'mimes:mp3,m4a,aac,ogg,wav,webm,3gp,mp4', 'max:15360'],
            'video' => ['nullable', 'file', 'mimes:mp4,webm,mov,m4v', 'max:20480'],
        ]);

        $audio = $request->file('audio');
        $image = $request->file('image');
        $video = $request->file('video');

        // Passing a message on: the text comes from the original, and only from
        // a conversation I am part of.
        $source = empty($v['forward_of']) ? null : Message::forwardableFor($me, (int) $v['forward_of']);

        abort_if(
            ! $audio && ! $image && ! $video && blank($v['body'] ?? null) && $source === null,
            422,
            __('اكتب رسالة أو ابعت صورة أو صوت أو فيديو.'),
        );

        $kind = $video ? 'video' : ($audio ? 'voice' : 'text');
        $data = new SendMessageData(
            $kind === 'text' ? ($v['body'] ?? $source?->body) : null,
            $image,
            $audio,
            $video,
            $kind,
            $v['client_id'] ?? null,
            isset($v['reply_to_id']) ? (int) $v['reply_to_id'] : null,
            $source?->id,
        );
        $message = $data->clientId
            ? ($chat->byClientId($me, $data->clientId) ?? $chat->send($me, $user, $data))
            : $chat->send($me, $user, $data);

        if ($source && filled($source->image) && blank($message->image)) {
            $message->forceFill(['image' => $source->image])->save();
        }

        if ($message->wasRecentlyCreated && ! \App\Models\ChatMute::has($user, $me)) {
            $url = route('chat.show', $me, false);
            $already = $user->unreadNotifications()->get()->contains(fn ($n) => ($n->data['url'] ?? null) === $url);
            if (! $already) {
                $user->notify(new SocialActivity(message: __(':name بعتلك رسالة 💬', ['name' => $me->name]), url: $url));
            }
        }

        return response()->json(['data' => self::message($message->load(['reactions', 'replyTo', 'forwardedFrom.sender']), $me)], 201);
    }

    public function edit(Request $request, User $user, Message $message): JsonResponse
    {
        $me = $request->user();
        abort_unless($message->sender_id === $me->id && $message->receiver_id === $user->id, 404);
        abort_if($message->deleted_at !== null || $message->kind !== 'text' || $message->audio, 422);

        $body = trim($request->validate(['body' => ['required', 'string', 'max:2000']])['body']);
        abort_if($body === '', 422);

        if ($body !== (string) $message->body) {
            $message->forceFill(['body' => $body, 'edited_at' => now()])->save();
            $message->touch();
        }

        try {
            MessageSent::dispatch($message);
        } catch (\Throwable $e) {
            report($e);
        }

        return response()->json(['data' => self::message($message->load(['reactions', 'replyTo', 'forwardedFrom.sender']), $me)]);
    }

    public function destroyMessage(Request $request, User $user, Message $message): JsonResponse
    {
        $me = $request->user();
        abort_unless($message->sender_id === $me->id && $message->receiver_id === $user->id, 404);

        if (! $message->deleted_at) {
            // Same shape as the website: the text and files go, the bubble stays.
            $message->forceFill(['deleted_at' => now(), 'body' => null, 'image' => null, 'video' => null, 'audio' => null, 'kind' => 'text', 'reply_to_id' => null])->save();
            $message->reactions()->delete();

            try {
                MessageSent::dispatch($message);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return response()->json(['data' => self::message($message->load(['reactions', 'replyTo', 'forwardedFrom.sender']), $me)]);
    }

    public function react(Request $request, User $user, Message $message): JsonResponse
    {
        $me = $request->user();
        abort_unless(
            ($message->sender_id === $me->id && $message->receiver_id === $user->id)
            || ($message->sender_id === $user->id && $message->receiver_id === $me->id),
            404
        );
        abort_if($message->deleted_at !== null, 422);

        $emoji = (string) $request->input('emoji', '');
        $valid = $emoji !== '' && mb_strlen($emoji) <= 16
            && preg_match('/^[\p{Extended_Pictographic}\p{Emoji_Modifier}\x{200D}\x{FE0F}\x{20E3}\x{1F1E6}-\x{1F1FF}#*0-9]+$/u', $emoji);
        abort_unless($valid, 422);

        $mine = MessageReaction::where('message_id', $message->id)->where('user_id', $me->id)->first();

        if ($mine && $mine->emoji === $emoji) {
            $mine->delete();
        } elseif ($mine) {
            $mine->update(['emoji' => $emoji]);
        } else {
            MessageReaction::create(['message_id' => $message->id, 'user_id' => $me->id, 'emoji' => $emoji]);
        }

        return response()->json(['data' => self::message($message->load(['reactions', 'replyTo', 'forwardedFrom.sender']), $me)]);
    }

    /** The app polls, so "typing" is a short-lived cache flag instead of a socket event. */
    public function typing(Request $request, User $user): JsonResponse
    {
        // The same door as the flag itself: a blocked person cannot fill the
        // cache with "يكتب..." keys for somebody who will never see them.
        abort_unless($user->sharesPresenceWith($request->user()), 403);

        Cache::put('api-typing:'.$request->user()->id.':'.$user->id, 1, 12);

        return response()->json(['ok' => true]);
    }

    public function typingState(Request $request, User $user): JsonResponse
    {
        // Typing is presence too: someone who keeps presence to themselves does
        // not leak "يكتب..." to a stranger or a blocked person.
        $allowed = $user->sharesPresenceWith($request->user());

        return response()->json([
            'typing' => $allowed && (bool) Cache::get('api-typing:'.$user->id.':'.$request->user()->id),
        ]);
    }
}
