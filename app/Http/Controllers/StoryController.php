<?php

namespace App\Http\Controllers;

use App\Models\Story;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class StoryController extends Controller
{
    public function show(Request $request, User $user): View
    {
        abort_unless($request->user()->canViewStoriesOf($user), 403);

        $stories = $user->stories()->active()->oldest()->get();

        return view('stories.show', ['profileUser' => $user, 'stories' => $stories]);
    }

    /** The owner's expired stories, Instagram-style archive. */
    public function archive(Request $request): View
    {
        $stories = $request->user()->stories()->archived()->latest()->get();

        return view('stories.archive', ['stories' => $stories]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,gif,webp', 'max:5120', 'required_without:body'],
            'body' => ['nullable', 'string', 'max:500', 'required_without:image'],
        ]);

        $path = $request->hasFile('image')
            ? $request->file('image')->store('stories', 'public')
            : null;

        $request->user()->stories()->create([
            'image' => $path,
            'body' => $validated['body'] ?? null,
        ]);

        return back()->with('status', __('الستوري اتنشرت ✨'));
    }

    public function destroy(Request $request, Story $story): RedirectResponse
    {
        abort_unless($story->user_id === $request->user()->id, 403);

        if ($story->image) {
            Storage::disk('public')->delete($story->image);
        }

        $story->delete();

        return redirect()->route('feed')->with('status', __('الستوري اتمسحت.'));
    }
}
