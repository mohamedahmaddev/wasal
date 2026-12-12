<?php

namespace App\Http\Controllers;

use App\Http\Requests\SendMessageRequest;
use App\Events\MessageSent;
use App\Models\Message;
use App\Notifications\SocialActivity;
use App\Models\MessageReaction;
use App\Models\User;
use App\Repositories\Contracts\MessageRepositoryInterface;
use App\Repositories\Contracts\UserRepositoryInterface;
use App\Data\SendMessageData;
use App\Services\ChatService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

class ChatController extends Controller
{
    public function __construct(
        private MessageRepositoryInterface $messages,
        private UserRepositoryInterface $users,
    ) {}

    public function index(Request $request): View
    {
        $me = $request->user();

        $q = trim((string) $request->query('q', ''));
        $pinned = \App\Models\ChatPin::idsFor($me);

        $partnerIds = $this->messages->partnerIds($me)->all();
        // Two queries for the whole inbox instead of two per conversation.
        $lasts = $this->messages->lastWithEach($me, $partnerIds);
        $unread = $this->messages->unreadCountsFrom($me, $partnerIds);

        $conversations = $this->users->byIds($partnerIds)
            ->map(fn (User $partner) => [
                'partner' => $partner,
                'last' => $lasts[$partner->id] ?? null,
                'unread' => $unread[$partner->id] ?? 0,
            ])
            ->sortByDesc(fn (array $c) => $c['last']?->created_at)
            // Pinned conversations sit on top; the newest still leads inside each group.
            ->sortBy(fn (array $c) => in_array($c['partner']->id, $pinned, true) ? 0 : 1)
            // A name box on top: typing narrows the list to the people it matches.
            ->when($q !== '', fn ($all) => $all->filter(fn (array $c) => mb_stripos($c['partner']->name, $q) !== false
                || mb_stripos((string) $c['partner']->username, $q) !== false))
            ->values();

        // An archived conversation stays out of the list until they restore it or
        // the other person writes something new.
        $archivedAt = \App\Models\ChatArchive::mapFor($me);
        $isArchived = fn (array $c) => isset($archivedAt[$c['partner']->id])
            && ($c['last'] === null || $c['last']->created_at->lte($archivedAt[$c['partner']->id]));

        $archivedConversations = $conversations->filter($isArchived)->values();
        $conversations = $conversations->reject($isArchived)->values();

        return view('chat.index', [
            'conversations' => $conversations,
            'archivedConversations' => $archivedConversations,
            'mutedIds' => \App\Models\ChatMute::idsFor($me),
            'pinnedIds' => $pinned,
            'q' => $q,
        ]);
    }

    /**
     * One box for the whole inbox: the words are looked for in the text of every
     * conversation, and the results are grouped by the person you said them to.
     */
    public function searchAll(Request $request): View
    {
        $me = $request->user();
        $q = trim((string) $request->query('q', ''));

        $groups = collect();

        if (mb_strlen($q) >= 2) {
            $rows = $this->messages->searchAll($me, $q);

            // A message is either mine or theirs; the other side is the conversation.
            $partnerOf = fn (Message $message) => $message->sender_id === $me->id ? $message->receiver_id : $message->sender_id;

            $partners = $this->users->byIds($rows->map($partnerOf)->unique()->values()->all())->keyBy('id');

            $groups = $rows
                ->groupBy($partnerOf)
                ->map(fn ($messages, $partnerId) => ['partner' => $partners->get($partnerId), 'messages' => $messages])
                ->filter(fn (array $group) => $group['partner'] !== null)
                ->values();
        }

        // Mark the words that were typed, so a long message shows why it matched.
        // The body is escaped first; only the marks are added as markup.
        $highlight = function (string $body) use ($q): string {
            $safe = e(\Illuminate\Support\Str::limit($body, 160));
            if ($q === '') {
                return $safe;
            }

            return preg_replace('/('.preg_quote(e($q), '/').')/iu', '<mark>$1</mark>', $safe) ?? $safe;
        };

        return view('chat.search', [
            'q' => $q,
            'groups' => $groups,
            'total' => $groups->sum(fn (array $group) => $group['messages']->count()),
            'highlight' => $highlight,
        ]);
    }

    /**
     * Everything photo or video that was sent in this conversation, newest
     * first, so a picture from weeks ago can be found without scrolling.
     */
    public function media(Request $request, User $user): View
    {
        $me = $request->user();
        abort_if($me->id === $user->id, 404);

        if (! $me->canMessage($user) && ! $this->messages->hasConversation($me, $user)) {
            abort(403);
        }

        $before = (int) $request->query('before', 0);
        $rows = $this->messages->mediaBetween($me, $user, 48, $before > 0 ? $before : null);

        return view('chat.media', [
            'partner' => $user,
            'rows' => $rows,
            'before' => $before,
            // A full page means there is probably more behind it.
            'more' => $rows->count() === 48,
        ]);
    }

    /** Who the forward sheet offers: the conversations this person already has. */
    public function forwardTargets(Request $request): JsonResponse
    {
        $me = $request->user();

        $targets = $this->users->byIds($this->messages->partnerIds($me)->all())
            ->map(fn (User $partner) => [
                'name' => $partner->name,
                'username' => $partner->username,
                'avatar' => $partner->avatarUrl(),
                'url' => route('chat.store', $partner, false),
            ])
            ->values();

        return response()->json(['targets' => $targets]);
    }

    public function show(Request $request, User $user): View
    {
        $me = $request->user();
        abort_if($me->id === $user->id, 404);

        if (! $me->canMessage($user) && ! $this->messages->hasConversation($me, $user)) {
            return redirect()->route('profile.show', $user)->with('status', __('المستخدم ده مش بيستقبل رسايل.'));
        }

        $this->markReadAndAnnounce($user, $me);

        // The conversation is rendered with the page: fetching it afterwards left
        // the chat box empty for as long as one extra round trip took.
        return view('chat.show', [
            'partner' => $user,
            'messages' => $this->messages->conversation($me, $user),
        ]);
    }

    public function messages(Request $request, User $user): View|Response
    {
        $me = $request->user();
        $after = (int) $request->query('after', 0);

        $this->markReadAndAnnounce($user, $me);

        $messages = $after > 0
            ? $this->messages->after($me, $user, $after)
            : $this->messages->conversation($me, $user);

        // Older messages that changed since the poller last looked: a reaction,
        // a delete, a read receipt. They come back as fresh markup and the page
        // swaps them in place.
        $since = (int) $request->query('since', 0);
        if ($after > 0 && $since > 0) {
            $changed = $this->messages->changedSince($me, $user, $after, \Illuminate\Support\Carbon::createFromTimestamp($since));
            $messages = $changed->concat($messages)->sortBy('id')->values();
        }

        // The phone browser already polls the thread, so carry typing state
        // on that response even when there are no new messages.
        $headers = [
            'X-Wasal-Typing' => $user->sharesPresenceWith($me)
                && Cache::has($this->typingKey($user, $me)) ? '1' : '0',
            'Cache-Control' => 'private, no-store',
        ];

        if ($after > 0 && $messages->isEmpty()) {
            return response()->noContent(204, $headers);
        }

        return response()->view('partials.messages', ['messages' => $messages, 'me' => $me], 200, $headers);
    }

    public function typing(Request $request, User $user): Response
    {
        $me = $request->user();
        abort_unless($me->sharesPresenceWith($user) && $me->canMessage($user), 403);

        $key = $this->typingKey($me, $user);
        if ($request->boolean('typing')) {
            Cache::put($key, true, 7);
        } else {
            Cache::forget($key);
        }

        return response()->noContent();
    }

    private function typingKey(User $sender, User $recipient): string
    {
        return 'web-typing:'.$sender->id.':'.$recipient->id;
    }

    private function markReadAndAnnounce(User $from, User $me): void
    {
        if ($this->messages->markRead($from, $me) > 0) {
            try {
                \App\Events\MessagesRead::dispatch($from->id, $me->id);
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    private function inConversation(Request $request, User $user, Message $message): void
    {
        $me = $request->user();
        $ok = ($message->sender_id === $me->id && $message->receiver_id === $user->id && ! $message->hidden_for_sender)
            || ($message->sender_id === $user->id && $message->receiver_id === $me->id && ! $message->hidden_for_receiver);

        abort_unless($ok, 404);
    }

    private function announce(Message $message): void
    {
        // Both people's open chats react to this and fetch the change.
        try {
            MessageSent::dispatch($message);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** Edit the text of one of my own messages. The other side gets the change live and sees "edited". */
    /** Search inside this one conversation, for the little search box on top. */
    public function search(Request $request, User $user): JsonResponse
    {
        $me = $request->user();
        abort_if($me->id === $user->id, 404);

        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json(['query' => $q, 'results' => []]);
        }

        $rows = $this->messages->search($me, $user, $q);

        return response()->json([
            'query' => $q,
            'results' => $rows->map(fn (Message $message) => [
                'id' => $message->id,
                'body' => \Illuminate\Support\Str::limit($message->snippet(), 160),
                'mine' => $message->sender_id === $me->id,
                'at' => $message->created_at?->diffForHumans(),
            ])->values(),
        ]);
    }

    public function update(Request $request, User $user, Message $message): JsonResponse
    {
        $me = $request->user();
        $this->inConversation($request, $user, $message);
        abort_unless($message->sender_id === $me->id, 403);
        abort_if($message->deleted_at !== null || $message->kind !== 'text' || $message->audio, 422);

        $body = trim((string) $request->validate(['body' => ['required', 'string', 'max:2000']])['body']);
        abort_if($body === '', 422);

        if ($body !== (string) $message->body) {
            $message->forceFill(['body' => $body, 'edited_at' => now()])->save();
            $message->touch();
        }

        $message->load(['sender', 'reactions', 'replyTo']);
        $this->announce($message);

        return response()->json([
            'id' => $message->id,
            'html' => view('partials.message', ['message' => $message, 'me' => $me])->render(),
        ]);
    }

    /** Add, change or remove my reaction on one message. */
    public function react(Request $request, User $user, Message $message): JsonResponse
    {
        $me = $request->user();
        $this->inConversation($request, $user, $message);
        abort_if($message->deleted_at !== null, 422);

        $emoji = (string) $request->input('emoji', '');
        $valid = $emoji !== ''
            && mb_strlen($emoji) <= 16
            && preg_match('/^[\p{Extended_Pictographic}\p{Emoji_Modifier}\x{200D}\x{FE0F}\x{20E3}\x{1F1E6}-\x{1F1FF}#*0-9]+$/u', $emoji);
        abort_unless($valid, 422);

        $mine = MessageReaction::where('message_id', $message->id)->where('user_id', $me->id)->first();

        if ($mine && $mine->emoji === $emoji) {
            $mine->delete();                       // same emoji again takes it back
        } elseif ($mine) {
            $mine->update(['emoji' => $emoji]);
        } else {
            MessageReaction::create(['message_id' => $message->id, 'user_id' => $me->id, 'emoji' => $emoji]);
        }

        $message->touch();
        $message->load(['sender', 'reactions', 'replyTo']);
        $this->announce($message);

        return response()->json([
            'id' => $message->id,
            'html' => view('partials.message', ['message' => $message, 'me' => $me])->render(),
        ]);
    }

    /**
     * Delete several messages: "me" hides them only for the person asking,
     * "all" turns the sender's own messages into a "deleted" placeholder for
     * both sides. Nobody can delete for everyone what the other person sent.
     */
    public function destroyMany(Request $request, User $user): JsonResponse
    {
        $me = $request->user();
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:100'],
            'ids.*' => ['integer'],
            'scope' => ['required', 'in:me,all'],
        ]);

        $messages = Message::query()->whereIn('id', $data['ids'])->get()
            ->filter(fn (Message $m) => ($m->sender_id === $me->id && $m->receiver_id === $user->id)
                || ($m->sender_id === $user->id && $m->receiver_id === $me->id));

        $done = [];
        $html = [];

        foreach ($messages as $m) {
            if ($data['scope'] === 'all') {
                if ($m->sender_id !== $me->id || $m->deleted_at) {
                    continue;
                }
                $m->forceFill(['deleted_at' => now(), 'body' => null, 'image' => null, 'audio' => null, 'kind' => 'text', 'reply_to_id' => null])->save();
                MessageReaction::where('message_id', $m->id)->delete();
                $m->load(['sender', 'reactions', 'replyTo']);
                $html[$m->id] = view('partials.message', ['message' => $m, 'me' => $me])->render();
                $this->announce($m);
            } else {
                $m->forceFill([$m->sender_id === $me->id ? 'hidden_for_sender' : 'hidden_for_receiver' => true])->save();
            }
            $done[] = $m->id;
        }

        return response()->json(['ids' => $done, 'scope' => $data['scope'], 'html' => (object) $html]);
    }

    public function store(SendMessageRequest $request, User $user, ChatService $chat): RedirectResponse|JsonResponse
    {
        $me = $request->user();
        abort_if($me->id === $user->id, 404);

        abort_unless($me->canMessage($user), 403);

        // Passing a message on: the body comes from the original, and only a
        // text message from a conversation I am part of can be forwarded.
        $source = $request->filled('forward_of')
            ? Message::forwardableFor($me, (int) $request->input('forward_of'))
            : null;

        $data = SendMessageData::fromRequest($request, $source);

        // A client id makes a send idempotent: a retry after a dropped reply
        // returns the stored message instead of creating a second one. Without
        // one (old clients), the short duplicate window still applies.
        $message = $data->clientId
            ? ($chat->byClientId($me, $data->clientId) ?? $chat->send($me, $user, $data))
            : ($chat->recentDuplicate($me, $user, $data->body, $data->kind) ?? $chat->send($me, $user, $data));

        // A forwarded photo points at the same stored file, so the person
        // getting it sees the picture instead of an empty bubble.
        if ($source && filled($source->image) && blank($message->image)) {
            $message->forceFill(['image' => $source->image])->save();
        }

        // A message nobody hears about is a message nobody answers. One bell
        // entry per conversation while the earlier one is still unread, so a
        // burst of messages does not bury everything else.
        if ($message->wasRecentlyCreated && ! \App\Models\ChatMute::has($user, $me)) {
            $url = route('chat.show', $me, false);
            $alreadyUnread = $user->unreadNotifications()->get()
                ->contains(fn ($notification) => ($notification->data['url'] ?? null) === $url);

            if (! $alreadyUnread) {
                $user->notify(new SocialActivity(
                    message: __(':name بعتلك رسالة 💬', ['name' => $me->name]),
                    url: $url,
                ));
            }
        }

        // Sending used to redirect, which reloaded the whole chat page. The page
        // now posts in the background and gets back just this message's markup.
        if ($request->wantsJson()) {
            return response()->json([
                'html' => view('partials.message', ['message' => $message, 'me' => $me])->render(),
                'id' => $message->id,
                'client_id' => $message->client_id,
            ]);
        }

        return back();
    }
}
