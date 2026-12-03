<?php

namespace App\Http\Controllers;

use App\Models\Comment;
use App\Models\Post;
use App\Notifications\SocialActivity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CommentController extends Controller
{
    public function store(Request $request, Post $post): RedirectResponse
    {
        $validated = $request->validate([
            'body' => ['required', 'string', 'max:1000'],
        ]);

        $post->comments()->create([
            'user_id' => $request->user()->id,
            'body' => $validated['body'],
        ]);

        if ($post->user_id !== $request->user()->id) {
            $post->user->notify(new SocialActivity(
                message: __(':name علّق على البوست بتاعك 💬', ['name' => $request->user()->name]),
                url: route('posts.show', $post),
            ));
        }

        return back();
    }

    public function destroy(Request $request, Comment $comment): RedirectResponse
    {
        abort_unless(
            $comment->user_id === $request->user()->id || $comment->post->user_id === $request->user()->id,
            403
        );

        $comment->delete();

        return back();
    }
}
