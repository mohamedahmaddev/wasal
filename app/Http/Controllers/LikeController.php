<?php

namespace App\Http\Controllers;

use App\Models\Post;
use App\Services\InteractionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class LikeController extends Controller
{
    public function toggle(Request $request, Post $post, InteractionService $interactions): RedirectResponse
    {
        $interactions->toggleLike($post, $request->user());

        return back();
    }
}
