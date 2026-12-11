<?php

namespace App\Http\Controllers;

use App\Models\Post;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The posts I took off my profile: still mine, one tap from coming back. */
class ArchiveController extends Controller
{
    public function __invoke(Request $request): View
    {
        $posts = Post::withArchived()
            ->where('user_id', $request->user()->id)
            ->whereNotNull('archived_at')
            ->with(['user', 'likes', 'comments' => fn ($q) => $q->notBlockedBy($request->user())->with('user')])
            ->latest('archived_at')
            ->paginate(12);

        return view('posts.archive', ['posts' => $posts]);
    }
}
