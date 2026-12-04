<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreReportRequest;
use App\Models\Comment;
use App\Models\Post;
use App\Models\Report;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

class ReportController extends Controller
{
    public function store(StoreReportRequest $request, User $user): RedirectResponse|JsonResponse
    {
        return $this->file($request, $user, null, null);
    }

    public function storePost(StoreReportRequest $request, Post $post): RedirectResponse|JsonResponse
    {
        return $this->file($request, $post->user, $post, null);
    }

    public function storeComment(StoreReportRequest $request, Comment $comment): RedirectResponse|JsonResponse
    {
        return $this->file($request, $comment->user, $comment->post, $comment);
    }

    private function file(StoreReportRequest $request, User $reported, ?Post $post, ?Comment $comment): RedirectResponse|JsonResponse
    {
        $me = $request->user();
        abort_if($me->id === $reported->id, 422);

        // One report per person per thing: asking twice does not stack up the queue.
        $already = Report::where('reporter_id', $me->id)
            ->where('reported_id', $reported->id)
            ->where('post_id', $post?->id)
            ->where('comment_id', $comment?->id)
            ->exists();

        if ($already) {
            $message = __('انت بلّغت عن ده قبل كده، وهنراجعه.');

            return $request->wantsJson()
                ? response()->json(['message' => $message, 'duplicate' => true], 409)
                : back()->with('status', $message);
        }

        $validated = $request->validated();

        Report::create([
            'reporter_id' => $me->id,
            'reported_id' => $reported->id,
            'post_id' => $post?->id,
            'comment_id' => $comment?->id,
            'category' => $validated['category'] ?? null,
            'target_type' => $comment ? 'comment' : ($post ? 'post' : 'user'),
            'snapshot' => $comment ? \Illuminate\Support\Str::limit((string) $comment->body, 300) : ($post ? \Illuminate\Support\Str::limit((string) $post->body, 300) : null),
            'reason' => $validated['reason'] ?? null,
        ]);

        $message = __('وصل البلاغ، هنراجعه. ✅');

        return $request->wantsJson() ? response()->json(['message' => $message]) : back()->with('status', $message);
    }
}
