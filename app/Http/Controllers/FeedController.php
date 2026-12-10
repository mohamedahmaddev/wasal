<?php

namespace App\Http\Controllers;

use App\Repositories\Contracts\PostRepositoryInterface;
use App\Repositories\Contracts\StoryRepositoryInterface;
use App\Repositories\Contracts\UserRepositoryInterface;
use App\Services\FirstStepsService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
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
    public function index(Request $request): Response
    {
        $user = $request->user();
        $authorIds = $user->following()->pluck('users.id')->push($user->id)->diff($user->hiddenAuthorIds())->all();

        // Opening the feed again keeps the order you last chose instead of
        // snapping back to the ranked list every visit.
        $asked = $request->query('sort');
        $sort = $asked === null
            ? ($request->cookie('feed_sort') === 'latest' ? 'latest' : 'top')
            : ($asked === 'latest' ? 'latest' : 'top');
        $posts = $sort === 'latest'
            ? $this->posts->timelineFor($user)->withQueryString()
            : $this->posts->rankedFor($user);
        $stories = $this->stories->activeForUsers($authorIds)
            ->filter(fn ($story) => $user->canViewStory($story))
            ->groupBy('user_id');

        // A brand new account sees an empty feed; the page offers people to follow
        // instead of a dead end. Everyone else gets the same list at the bottom of
        // the feed, next to what people are tagging, so the page always has a way
        // on instead of stopping at the last post.
        $suggest = $this->users->suggestionsFor($user, $posts->isEmpty() ? 5 : 4);

        $trending = \App\Models\Hashtag::query()
            ->whereHas('posts')
            ->withCount('posts')
            ->orderByDesc('posts_count')
            ->orderByDesc('id')
            ->limit(6)
            ->get();

        // One line about what is coming up. Events live on their own page, so
        // without this nobody who stays in the feed ever hears about one.
        $nextEvent = \App\Models\Event::query()
            ->where('privacy', 'public')
            ->upcoming()
            ->withCount(['going as going_count'])
            ->first();

        return response()->view('feed.index', [
            'posts' => $posts,
            'stories' => $stories,
            'sort' => $sort,
            'suggest' => $suggest,
            'firstSteps' => $this->firstSteps->for($user),
            'nextEvent' => $nextEvent,
            'trending' => $trending,
        ])->cookie('feed_sort', $sort, 60 * 24 * 365);
    }

    /** Explore: latest posts from everyone. */
    public function explore(Request $request): View
    {
        // Explore is where someone with nothing to read yet finds something:
        // the tags people are using most, then the posts themselves.
        $trending = \App\Models\Hashtag::query()
            ->whereHas('posts')
            ->withCount('posts')
            ->orderByDesc('posts_count')
            ->orderByDesc('id')
            ->limit(10)
            ->get();

        return view('feed.explore', [
            'posts' => $this->posts->exploreFor($request->user()),
            'trending' => $trending,
        ]);
    }
}
