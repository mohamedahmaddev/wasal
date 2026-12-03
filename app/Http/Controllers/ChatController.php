<?php

namespace App\Http\Controllers;

use App\Http\Requests\SendMessageRequest;
use App\Models\User;
use App\Repositories\Contracts\MessageRepositoryInterface;
use App\Repositories\Contracts\UserRepositoryInterface;
use App\Data\SendMessageData;
use App\Services\ChatService;
use Illuminate\Http\RedirectResponse;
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

        return view('chat.show', ['partner' => $user]);
    }

    public function messages(Request $request, User $user): View
    {
        $me = $request->user();

        $this->messages->markRead($user, $me);

        return view('partials.messages', [
            'messages' => $this->messages->conversation($me, $user),
            'me' => $me,
        ]);
    }

    public function store(SendMessageRequest $request, User $user, ChatService $chat): RedirectResponse
    {
        $me = $request->user();
        abort_if($me->id === $user->id, 404);

        abort_unless($me->canMessage($user), 403);

        $chat->send($me, $user, SendMessageData::fromRequest($request));

        return back();
    }
}
