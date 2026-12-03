<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCommentRequest;
use App\Events\CommentPosted;
use App\Events\PostEngagement;
use App\Models\Comment;
use App\Models\Post;
use App\Services\MediaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class CommentController extends Controller
{
    public function store(StoreCommentRequest $request, Post $post): RedirectResponse|JsonResponse
    {
        $validated = $request->validated();

        $audio = $request->file('audio');

        $comment = $post->comments()->create([
            'user_id' => $request->user()->id,
            'body' => $audio ? null : ($validated['body'] ?? null),
            'audio' => app(MediaService::class)->store($audio, 'comments'),
        ]);

        CommentPosted::dispatch($comment, $request->user());
        PostEngagement::dispatch($post->id, $request->user()->id);

        // The comment box posts in the background and drops the new comment
        // into the list, so the page never reloads.
        if ($request->wantsJson()) {
            return response()->json([
                'html' => view('partials.comment', ['comment' => $comment, 'post' => $post])->render(),
                'id' => $comment->id,
                'count' => $post->comments()->count(),
            ]);
        }

        return back();
    }

    public function destroy(Request $request, Comment $comment): RedirectResponse|JsonResponse
    {
        Gate::authorize('delete', $comment);

        $post = $comment->post;

        $comment->delete();

        if ($post) {
            PostEngagement::dispatch($post->id, $request->user()->id);
        }

        if ($request->wantsJson()) {
            return response()->json(['deleted' => true, 'count' => $post?->comments()->count() ?? 0]);
        }

        return back();
    }
}
