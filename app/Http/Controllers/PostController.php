<?php

namespace App\Http\Controllers;

use App\Models\Hashtag;
use App\Models\Post;
use App\Notifications\SocialActivity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class PostController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,gif,webp', 'max:5120'],
        ]);

        $path = $request->hasFile('image')
            ? $request->file('image')->store('posts', 'public')
            : null;

        $post = $request->user()->posts()->create([
            'body' => $validated['body'],
            'image' => $path,
        ]);

        $tagIds = collect(Post::extractHashtags($validated['body']))
            ->map(fn (string $tag) => Hashtag::firstOrCreate(['name' => $tag])->id);
        $post->hashtags()->sync($tagIds);

        return back()->with('status', __('البوست اتنشر ✅'));
    }

    public function show(Post $post): \Illuminate\View\View
    {
        $post->load(['user', 'likes', 'comments.user', 'reposts', 'repostOf.user', 'repostOf.likes', 'repostOf.comments.user', 'repostOf.reposts']);

        return view('posts.show', compact('post'));
    }

    public function repost(Request $request, Post $post): RedirectResponse
    {
        // Reposts always point at the original post.
        if ($post->repost_of_id) {
            $post = $post->repostOf;
        }

        $existing = Post::where('user_id', $request->user()->id)->where('repost_of_id', $post->id)->first();

        if ($existing) {
            $existing->delete();

            return back()->with('status', __('شيلت الريبوست.'));
        }

        abort_if($post->user_id === $request->user()->id, 422, __('مينفعش تعمل ريبوست لبوستك.'));

        Post::create([
            'user_id' => $request->user()->id,
            'body' => '',
            'repost_of_id' => $post->id,
        ]);

        $post->user->notify(new SocialActivity(
            message: __(':name عمل ريبوست للبوست بتاعك 🔁', ['name' => $request->user()->name]),
            url: route('posts.show', $post),
        ));

        return back()->with('status', __('عملت ريبوست 🔁'));
    }

    public function destroy(Request $request, Post $post): RedirectResponse
    {
        abort_unless($post->user_id === $request->user()->id, 403);

        if ($post->image) {
            Storage::disk('public')->delete($post->image);
        }

        $post->delete();

        return back()->with('status', __('البوست اتمسح.'));
    }
}
