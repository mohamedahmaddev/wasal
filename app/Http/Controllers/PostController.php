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
        \App\Models\PostDraft::where('user_id', $request->user()->id)->delete();

        return back()->with('status', __('البوست اتنشر ✅'));
    }

    public function show(Post $post): \Illuminate\View\View
    {
        $post->load(['user', 'likes', 'comments.user', 'reposts', 'repostOf.user', 'repostOf.likes', 'repostOf.comments.user', 'repostOf.reposts']);

        // A few faces under the post, newest first, so the page shows who liked it.
        $likers = $post->original()->likes()->with('user')->latest()->limit(24)->get();

        return view('posts.show', ['post' => $post, 'likers' => $likers]);
    }

    public function edit(Request $request, Post $post): \Illuminate\View\View
    {
        Gate::authorize('update', $post);

        return view('posts.edit', compact('post'));
    }

    public function update(StorePostRequest $request, Post $post, PostService $posts): RedirectResponse
    {
        Gate::authorize('update', $post);

        $posts->update($post, (string) $request->validated('body'));

        return redirect()->route('posts.show', $post)->with('status', __('اتحفظ التعديل ✅'));
    }

    /** Pin to the top of the author's profile; one pin at a time, pressing again unpins. */
    public function pin(Request $request, Post $post): JsonResponse
    {
        Gate::authorize('pin', $post);

        if ($post->pinned_at) {
            $post->forceFill(['pinned_at' => null])->save();
            $pinned = false;
        } else {
            Post::where('user_id', $post->user_id)->whereNotNull('pinned_at')->update(['pinned_at' => null]);
            $post->forceFill(['pinned_at' => now()])->save();
            $pinned = true;
        }

        return response()->json([
            'pinned' => $pinned,
            'message' => $pinned ? __('اتثبّت في أول بروفايلك 📌') : __('اتشال التثبيت.'),
        ]);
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

    /** Save or unsave a post for the person asking. */
    public function save(Request $request, Post $post): JsonResponse
    {
        $me = $request->user();
        $target = $post->repost_of_id ? $post->repostOf : $post;

        $on = $me->savedPosts()->where('post_id', $target->id)->exists();

        if ($on) {
            $me->savedPosts()->detach($target->id);
        } else {
            $me->savedPosts()->attach($target->id);
        }

        return response()->json([
            'saved' => ! $on,
            'message' => $on ? __('شيلته من المحفوظات.') : __('اتحفظ في المحفوظات.'),
        ]);
    }

    /** Everything this person saved, newest save first. */
    public function saved(Request $request): \Illuminate\View\View
    {
        $q = trim((string) $request->query('q', ''));

        $posts = $request->user()->savedPosts()
            ->with(['user', 'likes', 'comments.user', 'reposts', 'repostOf.user', 'repostOf.likes', 'repostOf.comments.user', 'repostOf.reposts'])
            // lower() on both sides so the search behaves the same on Postgres and SQLite.
            ->when($q !== '', fn ($query) => $query->whereRaw('lower(posts.body) like ?', ['%'.mb_strtolower($q).'%']))
            ->orderByDesc('saved_posts.created_at')
            ->paginate(15)
            ->appends(['q' => $q]);

        return view('posts.saved', ['posts' => $posts, 'q' => $q]);
    }

    public function destroy(Request $request, Post $post, PostService $posts): RedirectResponse
    {
        Gate::authorize('delete', $post);

        $posts->delete($post);

        return back()->with('status', __('البوست اتمسح.'));
    }
}
