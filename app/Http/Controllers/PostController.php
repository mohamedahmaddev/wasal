<?php

namespace App\Http\Controllers;

use App\Models\Post;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class PostController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
            'image' => ['nullable', 'image', 'max:5120'],
        ]);

        $path = $request->hasFile('image')
            ? $request->file('image')->store('posts', 'public')
            : null;

        $request->user()->posts()->create([
            'body' => $validated['body'],
            'image' => $path,
        ]);

        return back()->with('status', 'البوست اتنشر ✅');
    }

    public function show(Post $post): \Illuminate\View\View
    {
        $post->load(['user', 'likes', 'comments.user']);

        return view('posts.show', compact('post'));
    }

    public function destroy(Request $request, Post $post): RedirectResponse
    {
        abort_unless($post->user_id === $request->user()->id, 403);

        if ($post->image) {
            Storage::disk('public')->delete($post->image);
        }

        $post->delete();

        return back()->with('status', 'البوست اتمسح.');
    }
}
