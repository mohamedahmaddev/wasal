<?php

namespace App\Http\Controllers;

use App\Models\Post;
use App\Models\Story;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

class FeedController extends Controller
{
    /** Timeline: posts by the user and the people they follow. */
    public function index(Request $request): View
    {
        $user = $request->user();

        $authorIds = $user->following()->pluck('users.id')->push($user->id);

        $posts = Post::with(['user', 'likes', 'comments.user'])
            ->whereIn('user_id', $authorIds)
            ->latest()
            ->paginate(10);

        $stories = Story::with('user')->active()
            ->whereIn('user_id', $authorIds)
            ->latest()
            ->get()
            ->groupBy('user_id');

        return view('feed.index', compact('posts', 'stories'));
    }

    /** Explore: latest posts from everyone. */
    public function explore(): View
    {
        $posts = Post::with(['user', 'likes', 'comments.user'])
            ->latest()
            ->paginate(10);

        return view('feed.explore', compact('posts'));
    }
}
