<?php

namespace App\View\Composers;

use App\Repositories\Contracts\HashtagRepositoryInterface;
use App\Repositories\Contracts\MessageRepositoryInterface;
use App\Repositories\Contracts\UserRepositoryInterface;
use App\Services\CallService;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

/**
 * Supplies the data every authenticated page needs in its layout:
 * nav items with unread badges, trending hashtags and follow suggestions.
 */
class LayoutComposer
{
    public function __construct(
        private MessageRepositoryInterface $messages,
        private HashtagRepositoryInterface $hashtags,
        private UserRepositoryInterface $users,
        private CallService $calls,
    ) {}

    public function compose(View $view): void
    {
        $user = auth()->user();

        if (! $user) {
            $view->with(['nav' => [], 'trending' => collect(), 'suggest' => collect()]);

            return;
        }

        $cur = request()->route()?->getName() ?? '';
        $unreadMessages = $this->messages->unreadCountFor($user);
        $unreadNotes = \App\Notifications\SocialActivity::exceptActors($user->unreadNotifications(), $user->blockedUserIds())->count();
        $missedCalls = $this->calls->unseenMissedFor($user);

        $view->with([
            'cur' => $cur,
            'unreadMessages' => $unreadMessages,
            'unreadNotes' => $unreadNotes,
            'missedCalls' => $missedCalls,
            'nav' => [
                ['feed', 'home', $cur === 'feed', 0],
                ['explore', 'compass', $cur === 'explore' || $cur === 'search' || str_starts_with($cur, 'hashtags'), 0],
                ['chat.index', 'chat', str_starts_with($cur, 'chat'), $unreadMessages],
                ['calls.index', 'phone', str_starts_with($cur, 'calls'), $missedCalls > 9 ? '9+' : $missedCalls],
                ['groups.index', 'users', str_starts_with($cur, 'groups'), 0],
                ['pages.index', 'flag', str_starts_with($cur, 'pages'), 0],
                ['events.index', 'clock', str_starts_with($cur, 'events'), 0],
                ['notifications', 'bell', $cur === 'notifications', $unreadNotes],
                [null, 'user', str_starts_with($cur, 'profile') || str_starts_with($cur, 'stories'), 0],
            ],
            // Only ids are cached: Eloquent models do not survive serialisation
            // across cache stores, and the rows are cheap to fetch by key.
            'trending' => $this->hashtags->byIds(Cache::remember('trending_ids', now()->addMinutes(5), fn () => $this->hashtags->trendingIds(6))),
            'suggest' => $this->users->byIds(Cache::remember("suggest_ids:{$user->id}", now()->addMinutes(2), fn () => $this->users->suggestionIdsFor($user, 4))),
        ]);
    }
}
