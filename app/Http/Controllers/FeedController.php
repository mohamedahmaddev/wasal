<?php

namespace App\Http\Controllers;

use App\Repositories\Contracts\PostRepositoryInterface;
use App\Repositories\Contracts\StoryRepositoryInterface;
use App\Repositories\Contracts\UserRepositoryInterface;
use App\Services\FirstStepsService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class FeedController extends Controller
{
    public function __construct(
        private PostRepositoryInterface $posts,
        private StoryRepositoryInterface $stories,
        private UserRepositoryInterface $users,
        private FirstStepsService $firstSteps,
    ) {}

    /**
     * Home feed. Default is the ranked feed; ?sort=latest switches to a plain
     * chronological timeline of the people you follow.
     */
    public function index(Request $request): View
    {
        $user = $request->user();
        $authorIds = $user->following()->pluck('users.id')->push($user->id)->diff($user->blockedUserIds())->all();

        $sort = $request->query('sort') === 'latest' ? 'latest' : 'top';
        $posts = $sort === 'latest'
            ? $this->posts->timelineFor($user)->withQueryString()
            : $this->posts->rankedFor($user);
        $stories = $this->stories->activeForUsers($authorIds)
            ->filter(fn ($story) => $user->canViewStory($story))
            ->groupBy('user_id');

        // A brand new account sees an empty feed; the page offers people to follow
        // instead of a dead end.
        $suggest = $posts->isEmpty() ? $this->users->suggestionsFor($user, 5) : collect();

        return view('feed.index', [
            'posts' => $posts,
            'stories' => $stories,
            'sort' => $sort,
            'suggest' => $suggest,
            'firstSteps' => $this->firstSteps->for($user),
        ]);
    }

    /** Explore: latest posts from everyone. */
    public function explore(Request $request): View
    {
        return view('feed.explore', ['posts' => $this->posts->exploreFor($request->user())]);
    }
}
