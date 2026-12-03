<?php

namespace App\View\Composers;

use App\Models\Hashtag;
use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

/**
 * Supplies the data every authenticated page needs in its layout:
 * nav items with unread badges, trending hashtags and follow suggestions.
 */
class LayoutComposer
{
    public function compose(View $view): void
    {
        $user = auth()->user();

        if (! $user) {
            $view->with(['nav' => [], 'trending' => collect(), 'suggest' => collect()]);

            return;
        }

        $cur = request()->route()?->getName() ?? '';
        $unreadMessages = Message::where('receiver_id', $user->id)->whereNull('read_at')->count();
        $unreadNotes = $user->unreadNotifications()->count();

        $view->with([
            'cur' => $cur,
            'unreadMessages' => $unreadMessages,
            'unreadNotes' => $unreadNotes,
            'nav' => [
                ['feed', 'home', $cur === 'feed', 0],
                ['explore', 'compass', $cur === 'explore' || $cur === 'search' || str_starts_with($cur, 'hashtags'), 0],
                ['chat.index', 'chat', str_starts_with($cur, 'chat'), $unreadMessages],
                ['notifications', 'bell', $cur === 'notifications', $unreadNotes],
                [null, 'user', str_starts_with($cur, 'profile') || str_starts_with($cur, 'stories'), 0],
            ],
            'trending' => Cache::remember('trending', now()->addMinutes(5), fn () => Hashtag::withCount('posts')
                ->orderByDesc('posts_count')->limit(6)->get()),
            'suggest' => Cache::remember("suggest:{$user->id}", now()->addMinutes(2), fn () => User::where('id', '!=', $user->id)
                ->whereNotIn('id', $user->following()->pluck('users.id'))
                ->inRandomOrder()->limit(4)->get()),
        ]);
    }
}
