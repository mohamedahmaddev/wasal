<?php

namespace App\Http\Controllers\Api\V1;

use App\Data\PostStoryData;
use App\Http\Controllers\Controller;
use App\Http\Resources\StoryResource;
use App\Http\Resources\UserResource;
use App\Models\Story;
use App\Models\User;
use App\Repositories\Contracts\StoryRepositoryInterface;
use App\Services\StoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The mobile story bar: the same stories, audience rules and blocks the
 * website uses, grouped by author so the app can draw one ring per person.
 */
class StoryController extends Controller
{
    public function __construct(private StoryRepositoryInterface $stories) {}

    /** My own stories first, then everyone I follow, each newest first. */
    public function index(Request $request): JsonResponse
    {
        $me = $request->user();
        $ids = $me->following()->pluck('users.id')->push($me->id)->unique()->all();

        $stories = $this->stories->activeForUsers($ids)
            ->filter(fn (Story $story) => $me->canViewStory($story))
            ->values();

        $groups = $stories->groupBy('user_id')->map(function ($items, $userId) use ($me) {
            $items = $items->sortBy('created_at')->values();
            $first = $items->first();

            return [
                'author' => (new UserResource($first->user))->resolve(),
                'is_me' => (int) $userId === $me->id,
                'count' => $items->count(),
                'latest_at' => $items->last()->created_at?->toIso8601String(),
                'stories' => StoryResource::collection($items)->resolve(),
            ];
        })->values();

        // Own ring first so "add story" sits where the thumb expects it.
        $groups = $groups->sortBy([
            ['is_me', 'desc'],
            ['latest_at', 'desc'],
        ])->values();

        return response()->json(['data' => $groups]);
    }

    /** One person's active stories, opened from the bar. */
    public function byUser(Request $request, User $user): JsonResponse
    {
        $me = $request->user();

        $items = $this->stories->activeFor($user)
            ->filter(fn (Story $story) => $me->canViewStory($story))
            ->values();

        abort_if($items->isEmpty(), 404);

        return response()->json(['data' => [
            'author' => (new UserResource($user))->resolve(),
            'is_me' => $me->id === $user->id,
            'count' => $items->count(),
            'latest_at' => $items->last()->created_at?->toIso8601String(),
            'stories' => StoryResource::collection($items)->resolve(),
        ]]);
    }

    public function store(Request $request, StoryService $stories): JsonResponse
    {
        $data = $request->validate([
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,gif,webp', 'max:5120'],
            'video' => ['nullable', 'file', 'mimes:mp4,webm,mov,m4v', 'max:20480'],
            'body' => ['nullable', 'string', 'max:500'],
            'audience' => ['nullable', Rule::in(['everyone', 'followers', 'close'])],
        ]);

        if (! $request->file('image') && ! $request->file('video') && blank($data['body'] ?? null)) {
            throw ValidationException::withMessages([
                'image' => __('ارفع صورة أو فيديو، أو اكتب حاجة على الأقل.'),
            ]);
        }

        $story = $stories->create($request->user(), new PostStoryData(
            $data['body'] ?? null,
            $request->file('image'),
            $data['audience'] ?? null,
            $request->file('video'),
        ));

        return response()->json(['data' => (new StoryResource($story->load('user')))->resolve()], 201);
    }

    public function destroy(Request $request, Story $story, StoryService $stories): JsonResponse
    {
        Gate::authorize('delete', $story);

        $stories->delete($story);

        return response()->json(['deleted' => true]);
    }
}
