<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCommentRequest;
use App\Events\CommentPosted;
use App\Events\PostEngagement;
use App\Models\Comment;
use App\Models\Post;
use App\Http\Controllers\Concerns\GuardsPostInteraction;
use App\Services\InteractionService;
use App\Services\MediaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class CommentController extends Controller
{
    use GuardsPostInteraction;

    public function store(StoreCommentRequest $request, Post $post): RedirectResponse|JsonResponse
    {
        $this->guardPostInteraction($post, $request->user());

        $validated = $request->validated();

        $audio = $request->file('audio');

        $parent = null;
        $body = $audio ? null : ($validated['body'] ?? null);

        if (! empty($validated['parent_id'])) {
            $target = Comment::with('user')->findOrFail($validated['parent_id']);
            abort_unless($target->post_id === $post->id, 422);

            // Replies answer the comment they were written under, at any depth, so a
            // conversation can keep going instead of collapsing into one level.
            $parent = $target;

            if ($body && $target->user_id !== $request->user()->id
                && ! str_contains($body, '@'.$target->user->username)) {
                $body = '@'.$target->user->username.' '.$body;
            }
        }

        $comment = $post->comments()->create([
            'user_id' => $request->user()->id,
            'parent_id' => $parent?->id,
            'body' => $body,
            'audio' => app(MediaService::class)->store($audio, 'comments'),
        ]);

        CommentPosted::dispatch($comment, $request->user());
        PostEngagement::dispatch($post->id, $request->user()->id);

        // The comment box posts in the background and drops the new comment
        // into the list, so the page never reloads.
        if ($request->wantsJson()) {
            $depth = 0;
            for ($walk = $comment->parent, $guard = 0; $walk && $guard < 20; $walk = $walk->parent, $guard++) {
                $depth++;
            }

            return response()->json([
                'html' => view('partials.comment', ['comment' => $comment, 'post' => $post, 'isReply' => (bool) $parent, 'depth' => $depth])->render(),
                'id' => $comment->id,
                'count' => $post->comments()->count(),
            ]);
        }

        return back();
    }

    public function update(Request $request, Comment $comment): JsonResponse
    {
        Gate::authorize('update', $comment);
        abort_if($comment->audio, 422);

        $body = $request->validate(['body' => ['required', 'string', 'max:1000']])['body'];

        $comment->forceFill(['body' => $body, 'edited_at' => now()])->save();

        return response()->json([
            'html' => $comment->linkedBody(),
            'body' => $comment->body,
            'message' => __('اتحفظ التعديل ✅'),
        ]);
    }

    public function destroy(Request $request, Comment $comment): RedirectResponse|JsonResponse
    {
        Gate::authorize('delete', $comment);

        $post = $comment->post;

        // Replies go with their comment, one by one so a voice reply loses its file too.
        Comment::where('parent_id', $comment->id)->get()->each->delete();
        $comment->delete();

        if ($post) {
            PostEngagement::dispatch($post->id, $request->user()->id);
        }

        if ($request->wantsJson()) {
            return response()->json(['deleted' => true, 'count' => $post?->comments()->count() ?? 0]);
        }

        return back();
    }

    /** Tap a reaction on a comment from the web page; the app calls the API twin. */
    public function react(Request $request, Comment $comment, InteractionService $interactions): RedirectResponse|JsonResponse
    {
        // A reaction lands on the post's page, so it asks the same door the page does.
        $this->guardPostInteraction($comment->post, $request->user());
        $emoji = (string) $request->validate(['emoji' => ['required', 'string', 'max:8']])['emoji'];

        $summary = $interactions->toggleReaction($comment, $request->user(), $emoji);

        if ($request->wantsJson()) {
            return response()->json($summary);
        }

        return back();
    }

    /** The post's owner pins a comment to the top of the thread, or unpins it. */
    public function pin(Request $request, Comment $comment): RedirectResponse|JsonResponse
    {
        $post = $comment->post;
        abort_if($post === null, 404);
        abort_unless($post->user_id === $request->user()->id, 403);
        abort_if($comment->parent_id !== null, 422);

        $pinned = $comment->pinned_at === null;

        // One pinned comment per post: pinning another one takes the old badge off.
        if ($pinned) {
            $post->comments()->whereNotNull('pinned_at')->where('id', '!=', $comment->id)
                ->update(['pinned_at' => null]);
        }

        $comment->update(['pinned_at' => $pinned ? now() : null]);

        if ($pinned) {
            \App\Support\NotifyCommentPinned::send($post, $comment, $request->user());
        }

        if ($request->wantsJson()) {
            return response()->json(['pinned' => $pinned, 'id' => $comment->id]);
        }

        return back();
    }
}
