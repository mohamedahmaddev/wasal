<?php

namespace App\Http\Controllers;

use App\Models\Post;
use App\Notifications\SocialActivity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class LikeController extends Controller
{
    public function toggle(Request $request, Post $post): RedirectResponse
    {
        $user = $request->user();

        $like = $post->likes()->where('user_id', $user->id)->first();

        if ($like) {
            $like->delete();
        } else {
            $post->likes()->create(['user_id' => $user->id]);

            if ($post->user_id !== $user->id) {
                $post->user->notify(new SocialActivity(
                    message: $user->name.' عمل لايك للبوست بتاعك ❤️',
                    url: route('profile.show', $post->user),
                ));
            }
        }

        return back();
    }
}
