<?php

namespace App\Http\Controllers;

use App\Http\Requests\SendMessageRequest;
use App\Models\Message;
use App\Services\ChatService;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ChatController extends Controller
{
    public function index(Request $request): View
    {
        $me = $request->user();

        $partnerIds = Message::where('sender_id', $me->id)->pluck('receiver_id')
            ->merge(Message::where('receiver_id', $me->id)->pluck('sender_id'))
            ->unique();

        $conversations = User::whereIn('id', $partnerIds)->get()->map(function (User $partner) use ($me) {
            $last = Message::where(fn ($q) => $q->where('sender_id', $me->id)->where('receiver_id', $partner->id))
                ->orWhere(fn ($q) => $q->where('sender_id', $partner->id)->where('receiver_id', $me->id))
                ->latest()->first();

            $unread = Message::where('sender_id', $partner->id)
                ->where('receiver_id', $me->id)
                ->whereNull('read_at')
                ->count();

            return ['partner' => $partner, 'last' => $last, 'unread' => $unread];
        })->sortByDesc(fn ($c) => $c['last']?->created_at);

        return view('chat.index', ['conversations' => $conversations]);
    }

    public function show(Request $request, User $user): View
    {
        $me = $request->user();
        abort_if($me->id === $user->id, 404);

        $hasConversation = Message::where(fn ($q) => $q->where('sender_id', $me->id)->where('receiver_id', $user->id))
            ->orWhere(fn ($q) => $q->where('sender_id', $user->id)->where('receiver_id', $me->id))
            ->exists();

        if (! $me->canMessage($user) && ! $hasConversation) {
            return redirect()->route('profile.show', $user)->with('status', __('المستخدم ده مش بيستقبل رسايل.'));
        }

        Message::where('sender_id', $user->id)
            ->where('receiver_id', $me->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return view('chat.show', ['partner' => $user]);
    }

    public function messages(Request $request, User $user): View
    {
        $me = $request->user();

        Message::where('sender_id', $user->id)
            ->where('receiver_id', $me->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        $messages = Message::with('sender')
            ->where(fn ($q) => $q->where('sender_id', $me->id)->where('receiver_id', $user->id))
            ->orWhere(fn ($q) => $q->where('sender_id', $user->id)->where('receiver_id', $me->id))
            ->oldest()->get();

        return view('partials.messages', ['messages' => $messages, 'me' => $me]);
    }

    public function store(SendMessageRequest $request, User $user, ChatService $chat): RedirectResponse
    {
        $me = $request->user();
        abort_if($me->id === $user->id, 404);

        abort_unless($me->canMessage($user), 403);

        $validated = $request->validated();

        $chat->send($me, $user, $validated, $request->file('image'));

        return back();
    }
}
