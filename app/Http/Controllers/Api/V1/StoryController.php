<?php

namespace App\Http\Controllers\Api\V1;

use App\Data\PostStoryData;
use App\Data\SendMessageData;
use App\Http\Controllers\Controller;
use App\Http\Resources\StoryResource;
use App\Http\Resources\UserResource;
use App\Models\Story;
use App\Models\User;
use App\Repositories\Contracts\StoryRepositoryInterface;
use App\Services\ChatService;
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
        // Blocked and muted accounts keep their stories out of the bar too.
        $ids = $me->following()->pluck('users.id')->push($me->id)->unique()->diff($me->hiddenAuthorIds())->all();

        $stories = $this->stories->activeForUsers($ids)
            ->filter(fn (Story $story) => $me->canViewStory($story))
            ->values();

        $groups = $stories->groupBy('user_id')->map(function ($items, $userId) use ($me) {
            $items = $items->sortBy('created_at')->values();
            if ((int) $userId === $me->id) {
                $items->loadCount('views');
            }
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

    /** A quick emoji on a story; the same emoji again takes it back. */
    public function react(Request $request, Story $story): JsonResponse
    {
        $me = $request->user();
        abort_unless($me->canViewStory($story), 403);

        $emoji = $request->validate(['emoji' => ['required', 'string', 'max:8']])['emoji'];

        $existing = $story->reactions()->where('user_id', $me->id)->first();
        if ($existing !== null && $existing->emoji === $emoji) {
            $existing->delete();

            return response()->json(['emoji' => null, 'count' => $story->reactions()->count()]);
        }

        $story->reactions()->updateOrCreate(['user_id' => $me->id], ['emoji' => $emoji]);
        \App\Events\StoryReacted::dispatch($story, $me, $emoji);

        return response()->json(['emoji' => $emoji, 'count' => $story->reactions()->count()]);
    }

    /** One person's active stories, opened from the bar. */
    public function byUser(Request $request, User $user): JsonResponse
    {
        $me = $request->user();

        $items = $this->stories->activeFor($user)
            ->filter(fn (Story $story) => $me->canViewStory($story))
            ->values();

        abort_if($items->isEmpty(), 404);

        if ($me->id === $user->id) {
            $items->loadCount('views');
        }

        return response()->json(['data' => [
            'author' => (new UserResource($user))->resolve(),
            'is_me' => $me->id === $user->id,
            'count' => $items->count(),
            'latest_at' => $items->last()->created_at?->toIso8601String(),
            'stories' => StoryResource::collection($items)->resolve(),
        ]]);
    }

    /** The owner's expired stories: the pool a highlight is built from. */
    public function archive(Request $request): JsonResponse
    {
        $items = $this->stories->archivedFor($request->user());

        return response()->json([
            'data' => StoryResource::collection($items)->resolve(),
            'count' => $items->count(),
        ]);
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

    /** The app calls this as each story is shown, so the owner sees who watched. */
    public function view(Request $request, Story $story, StoryService $stories): JsonResponse
    {
        $me = $request->user();
        abort_unless($me->canViewStory($story), 403);

        return response()->json(['views' => $stories->recordView($story, $me)]);
    }

    /** Only the owner sees who watched, newest first. */
    public function viewers(Request $request, Story $story, StoryService $stories): JsonResponse
    {
        abort_unless($request->user()->id === $story->user_id, 403);

        $rows = $stories->viewers($story);
        // A viewer who left an emoji shows it next to their name.
        $reactions = $story->reactions()->pluck('emoji', 'user_id');

        return response()->json([
            'count' => $rows->count(),
            'data' => $rows->map(fn ($view) => (new UserResource($view->user))->resolve() + [
                'viewed_at' => $view->created_at?->toIso8601String(),
                'reaction' => $reactions[$view->user_id] ?? null,
            ])->values(),
        ]);
    }

    /** A reply to a story lands in the author's chat as a normal message. */
    public function reply(Request $request, Story $story, ChatService $chat): JsonResponse
    {
        $me = $request->user();
        abort_unless($me->canViewStory($story), 403);

        $data = $request->validate([
            'body' => ['required', 'string', 'max:500'],
            'client_id' => ['nullable', 'string', 'max:64'],
        ]);

        $author = $story->user;
        abort_if($author === null, 404);
        abort_if($me->id === $author->id, 422);
        abort_unless($me->canMessage($author), 403);

        $message = $chat->send($me, $author, new SendMessageData(
            body: $data['body'],
            clientId: $data['client_id'] ?? null,
        ));

        return response()->json(['data' => [
            'id' => $message->id,
            'body' => $message->body,
            'created_at' => $message->created_at?->toIso8601String(),
        ]], 201);
    }

    public function destroy(Request $request, Story $story, StoryService $stories): JsonResponse
    {
        Gate::authorize('delete', $story);

        $stories->delete($story);

        return response()->json(['deleted' => true]);
    }
}
