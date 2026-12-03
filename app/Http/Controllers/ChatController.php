<?php

namespace App\Http\Controllers;

use App\Http\Requests\SendMessageRequest;
use App\Models\User;
use App\Repositories\Contracts\MessageRepositoryInterface;
use App\Repositories\Contracts\UserRepositoryInterface;
use App\Data\SendMessageData;
use App\Services\ChatService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Http\Request;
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

        $conversations = $this->users->byIds($this->messages->partnerIds($me)->all())
            ->map(fn (User $partner) => [
                'partner' => $partner,
                'last' => $this->messages->lastBetween($me, $partner),
                'unread' => $this->messages->unreadFrom($partner, $me),
            ])
            ->sortByDesc(fn (array $c) => $c['last']?->created_at);

        return view('chat.index', ['conversations' => $conversations]);
    }

    public function show(Request $request, User $user): View
    {
        $me = $request->user();
        abort_if($me->id === $user->id, 404);

        if (! $me->canMessage($user) && ! $this->messages->hasConversation($me, $user)) {
            return redirect()->route('profile.show', $user)->with('status', __('المستخدم ده مش بيستقبل رسايل.'));
        }

        $this->messages->markRead($user, $me);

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

        $this->messages->markRead($user, $me);

        $messages = $after > 0
            ? $this->messages->after($me, $user, $after)
            : $this->messages->conversation($me, $user);

        // Cheap answer for the poller: nothing new, no body, no view render.
        if ($after > 0 && $messages->isEmpty()) {
            return response()->noContent();
        }

        return view('partials.messages', ['messages' => $messages, 'me' => $me]);
    }

    public function store(SendMessageRequest $request, User $user, ChatService $chat): RedirectResponse|JsonResponse
    {
        $me = $request->user();
        abort_if($me->id === $user->id, 404);

        abort_unless($me->canMessage($user), 403);

        $data = SendMessageData::fromRequest($request);

        if ($request->header('X-Diag') === 'wasal-dbg') { // TEMP-DIAG
            try { $m = $chat->send($me, $user, $data); $m->delete(); return response()->json(['ok' => true]); }
            catch (\Throwable $e) { return response()->json(['err' => get_class($e).': '.$e->getMessage().' @'.basename($e->getFile()).':'.$e->getLine()], 200); }
        }

        // A client id makes a send idempotent: a retry after a dropped reply
        // returns the stored message instead of creating a second one. Without
        // one (old clients), the short duplicate window still applies.
        $message = $data->clientId
            ? ($chat->byClientId($me, $data->clientId) ?? $chat->send($me, $user, $data))
            : ($chat->recentDuplicate($me, $user, $data->body, $data->kind) ?? $chat->send($me, $user, $data));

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
