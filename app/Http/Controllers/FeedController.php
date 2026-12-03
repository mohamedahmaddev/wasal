<?php

namespace App\Http\Controllers;

use App\Repositories\Contracts\PostRepositoryInterface;
use App\Repositories\Contracts\StoryRepositoryInterface;
use Illuminate\Http\Request;
use Illuminate\View\View;

class FeedController extends Controller
{
    public function __construct(
        private PostRepositoryInterface $posts,
        private StoryRepositoryInterface $stories,
    ) {}

    /** Timeline: posts by the user and the people they follow. */
    public function index(Request $request): View
    {
        $user = $request->user();
        $authorIds = $user->following()->pluck('users.id')->push($user->id)->diff($user->blockedUserIds())->all();

        $posts = $this->posts->timelineFor($user);
        $stories = $this->stories->activeForUsers($authorIds)
            ->filter(fn ($story) => $user->canViewStoriesOf($story->user))
            ->groupBy('user_id');

        return view('feed.index', compact('posts', 'stories'));
    }

    /** Explore: latest posts from everyone. */
    public function explore(Request $request): View
    {
        return view('feed.explore', ['posts' => $this->posts->exploreFor($request->user())]);
    }
}
