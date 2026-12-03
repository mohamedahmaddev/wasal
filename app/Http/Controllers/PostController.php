<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePostRequest;
use App\Data\CreatePostData;
use App\Services\PostService;
use App\Models\Post;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class PostController extends Controller
{
    public function store(StorePostRequest $request, PostService $posts): RedirectResponse
    {
        $posts->create($request->user(), CreatePostData::fromRequest($request));

        return back()->with('status', __('البوست اتنشر ✅'));
    }

    public function show(Post $post): \Illuminate\View\View
    {
        $post->load(['user', 'likes', 'comments.user', 'reposts', 'repostOf.user', 'repostOf.likes', 'repostOf.comments.user', 'repostOf.reposts']);

        return view('posts.show', compact('post'));
    }

    public function repost(Request $request, Post $post, PostService $posts): RedirectResponse|JsonResponse
    {
        $validated = $request->validate(['body' => ['nullable', 'string', 'max:500']]);

        $result = $posts->toggleRepost($request->user(), $post, $validated['body'] ?? null);

        if ($request->wantsJson()) {
            $target = $post->repost_of_id ? $post->repostOf : $post;

            return response()->json([
                'reposted' => $result !== 'removed',
                'count' => $target->reposts()->count(),
                'message' => $result === 'removed' ? __('شيلت الريبوست.') : __('تمت إعادة النشر 🔁'),
            ]);
        }

        return back()->with('status', $result === 'removed' ? __('شيلت الريبوست.') : __('عملت ريبوست 🔁'));
    }

    public function destroy(Request $request, Post $post, PostService $posts): RedirectResponse
    {
        Gate::authorize('delete', $post);

        $posts->delete($post);

        return back()->with('status', __('البوست اتمسح.'));
    }
}
