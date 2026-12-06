<?php

namespace App\Http\Controllers;

use App\Models\Story;
use App\Models\StoryHighlight;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Story highlights on the website: pick a few archived stories, give them a
 * name, and they stay on the profile after the 24 hour story ring is gone.
 */
class HighlightController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:40'],
            'stories' => ['required', 'array', 'min:1', 'max:'.StoryHighlight::MAX_ITEMS],
            'stories.*' => ['integer'],
        ], [
            'title.required' => __('اكتب اسم للهايلايت.'),
            'stories.required' => __('اختار ستوري واحدة على الأقل.'),
        ]);

        // Only the owner's own stories can go in, whatever the form posted.
        $ids = Story::where('user_id', $request->user()->id)
            ->whereIn('id', $data['stories'])
            ->pluck('id');

        abort_if($ids->isEmpty(), 422, __('مفيش ستوري من اللي اخترتهم.'));

        $highlight = $request->user()->highlights()->create(['title' => trim($data['title'])]);
        $highlight->stories()->sync($ids->all());

        return back()->with('status', __('الهايلايت اتضاف على البروفايل ✨'));
    }

    public function destroy(Request $request, StoryHighlight $highlight): RedirectResponse
    {
        abort_unless($highlight->user_id === $request->user()->id, 403);

        $highlight->delete();

        return back()->with('status', __('الهايلايت اتشال.'));
    }

    /** The owner picks which story of the highlight is its profile cover. */
    public function cover(Request $request, StoryHighlight $highlight): RedirectResponse
    {
        abort_unless($highlight->user_id === $request->user()->id, 403);

        $data = $request->validate(['story_id' => ['required', 'integer']]);

        abort_unless($highlight->stories()->where('stories.id', $data['story_id'])->exists(), 422);

        $highlight->update(['cover_story_id' => $data['story_id']]);

        return back()->with('status', __('الغلاف اتغيّر.'));
    }

    /** Anyone who may see the stories may open the highlight. */
    public function show(Request $request, StoryHighlight $highlight): View
    {
        $stories = $highlight->stories
            ->filter(fn (Story $story) => $request->user()->canViewStory($story))
            ->values();

        abort_if($stories->isEmpty(), 404);

        return view('stories.highlight', [
            'profileUser' => $highlight->user,
            'highlight' => $highlight,
            'stories' => $stories,
        ]);
    }
}
