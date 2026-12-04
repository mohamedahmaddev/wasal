<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreStoryRequest;
use App\Models\Story;
use App\Repositories\Contracts\StoryRepositoryInterface;
use App\Data\PostStoryData;
use App\Services\StoryService;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class StoryController extends Controller
{
    public function __construct(private StoryRepositoryInterface $stories) {}

    public function show(Request $request, User $user): View
    {
        $stories = $this->stories->activeFor($user)
            ->filter(fn ($story) => $request->user()->canViewStory($story))
            ->values();

        abort_if($stories->isEmpty(), 403);

        return view('stories.show', ['profileUser' => $user, 'stories' => $stories]);
    }

    /** The owner's expired stories, Instagram-style archive. */
    public function archive(Request $request): View
    {
        return view('stories.archive', ['stories' => $this->stories->archivedFor($request->user())]);
    }

    public function store(StoreStoryRequest $request, StoryService $stories): RedirectResponse
    {
        $stories->create($request->user(), PostStoryData::fromRequest($request));

        return back()->with('status', __('الستوري اتنشرت ✨'));
    }

    public function destroy(Request $request, Story $story, StoryService $stories): RedirectResponse
    {
        Gate::authorize('delete', $story);

        $stories->delete($story);

        return redirect()->route('feed')->with('status', __('الستوري اتمسحت.'));
    }
}
