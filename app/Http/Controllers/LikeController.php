<?php

namespace App\Http\Controllers;

use App\Models\Post;
use App\Http\Controllers\Concerns\GuardsPostInteraction;
use App\Services\InteractionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class LikeController extends Controller
{
    use GuardsPostInteraction;

    public function toggle(Request $request, Post $post, InteractionService $interactions): RedirectResponse|JsonResponse
    {
        $this->guardPostInteraction($post, $request->user());

        $liked = $interactions->toggleLike($post, $request->user());

        // The button updates itself, so the background call only needs the
        // result: no page render, no reload.
        if ($request->wantsJson()) {
            return response()->json(['liked' => $liked, 'count' => $post->likes()->count()]);
        }

        return back();
    }
}
