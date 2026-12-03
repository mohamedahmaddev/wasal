<?php

namespace App\Http\Controllers;

use App\Models\Hashtag;
use App\Models\Post;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SearchController extends Controller
{
    public function __invoke(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));

        $blockedIds = $request->user()->blockedUserIds();

        $users = collect();
        $posts = collect();
        $hashtags = collect();

        if ($q !== '') {
            $users = User::where(fn ($query) => $query->where('name', 'like', "%{$q}%")->orWhere('username', 'like', "%{$q}%"))
                ->whereNotIn('id', $blockedIds)
                ->paginate(20);

            // Search used to look at people only: a post or a hashtag he typed
            // came back empty even though the site had it.
            $posts = Post::query()
                ->where('body', 'like', "%{$q}%")
                ->whereNotIn('user_id', $blockedIds)
                ->with(['user', 'likes', 'comments.user', 'reposts', 'repostOf.user', 'repostOf.likes', 'repostOf.comments.user', 'repostOf.reposts'])
                ->latest()
                ->limit(10)
                ->get();

            $hashtags = Hashtag::query()
                ->where('name', 'like', "%{$q}%")
                ->withCount('posts')
                ->orderByDesc('posts_count')
                ->limit(10)
                ->get();
        }

        return view('feed.search', [
            'users' => $users,
            'posts' => $posts,
            'hashtags' => $hashtags,
            'q' => $q,
        ]);
    }
}
