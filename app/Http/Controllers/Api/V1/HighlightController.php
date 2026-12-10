<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\StoryResource;
use App\Http\Resources\UserResource;
use App\Models\Story;
use App\Models\StoryHighlight;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Story highlights for the phone: the same pins the website shows on a profile. */
class HighlightController extends Controller
{
    public function byUser(Request $request, User $user): JsonResponse
    {
        $me = $request->user();

        // A highlight is a shelf of stories, so the shelf follows the rule the
        // profile follows: a blocked pair gets nothing, and a private account's
        // shelf is for the people it accepted.
        abort_if($me->hasBlocked($user) || $user->hasBlocked($me), 404);
        abort_unless($user->visibleTo($me), 403, __('حساب خاص: الستوريهات دي للمتابعين اللي وافق عليهم بس.'));

        $highlights = $user->highlights()->with('stories')->get()
            // One story the viewer may not open leaves the whole shelf out, so a
            // cover picture never shows what the story itself hides.
            ->filter(fn (StoryHighlight $highlight) => $highlight->stories->every(fn (Story $story) => $me->canViewStory($story)))
            ->map(fn (StoryHighlight $highlight) => $highlight->toPayload())
            ->values();

        return response()->json(['data' => $highlights]);
    }

    public function show(Request $request, StoryHighlight $highlight): JsonResponse
    {
        $me = $request->user();

        $stories = $highlight->stories
            ->filter(fn (Story $story) => $me->canViewStory($story))
            ->values();

        abort_if($stories->isEmpty(), 404);

        return response()->json([
            'highlight' => $highlight->toPayload(),
            'author' => (new UserResource($highlight->user))->resolve(),
            'stories' => StoryResource::collection($stories)->resolve(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:40'],
            'story_ids' => ['required', 'array', 'min:1', 'max:'.StoryHighlight::MAX_ITEMS],
            'story_ids.*' => ['integer'],
        ]);

        $ids = Story::where('user_id', $request->user()->id)
            ->whereIn('id', $data['story_ids'])
            ->pluck('id');

        abort_if($ids->isEmpty(), 422, __('مفيش ستوري من اللي اخترتهم.'));

        $highlight = $request->user()->highlights()->create(['title' => trim($data['title'])]);
        $highlight->stories()->sync($ids->all());
        $highlight->load('stories');

        return response()->json(['highlight' => $highlight->toPayload()], 201);
    }

    public function cover(Request $request, StoryHighlight $highlight): JsonResponse
    {
        abort_unless($highlight->user_id === $request->user()->id, 403);

        $data = $request->validate(['story_id' => ['required', 'integer']]);

        abort_unless($highlight->stories()->where('stories.id', $data['story_id'])->exists(), 422);

        $highlight->update(['cover_story_id' => $data['story_id']]);
        $highlight->load('stories');

        return response()->json(['highlight' => $highlight->toPayload()]);
    }

    public function destroy(Request $request, StoryHighlight $highlight): JsonResponse
    {
        abort_unless($highlight->user_id === $request->user()->id, 403);

        $highlight->delete();

        return response()->json(['ok' => true]);
    }
}
