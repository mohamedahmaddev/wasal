<?php

namespace App\Http\Controllers;

use App\Models\Hashtag;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HashtagController extends Controller
{
    public function show(Request $request, Hashtag $hashtag): View
    {
        $blockedIds = $request->user()->blockedUserIds();

        $posts = $hashtag->posts()
            ->with(['user', 'likes', 'comments.user', 'reposts', 'repostOf.user', 'repostOf.likes', 'repostOf.comments.user', 'repostOf.reposts'])
            ->whereNotIn('user_id', $blockedIds)
            ->latest()
            ->paginate(10);

        return view('hashtags.show', ['hashtag' => $hashtag, 'posts' => $posts]);
    }
}
