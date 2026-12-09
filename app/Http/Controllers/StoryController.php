<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreStoryRequest;
use App\Models\Story;
use App\Repositories\Contracts\StoryRepositoryInterface;
use App\Data\PostStoryData;
use App\Services\ChatService;
use App\Services\StoryService;
use App\Events\StoryReacted;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use App\Data\SendMessageData;
use Illuminate\Http\JsonResponse;

class StoryController extends Controller
{
    public function __construct(private StoryRepositoryInterface $stories) {}

    public function show(Request $request, User $user): View
    {
        $stories = $this->stories->activeFor($user)
            ->filter(fn ($story) => $request->user()->canViewStory($story))
            ->values();

        abort_if($stories->isEmpty(), 403);

        if ($request->user()->id === $user->id) {
            $stories->loadCount('views');
        }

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

    /** Called by the story player as each story becomes the active one. */
    public function view(Request $request, Story $story, StoryService $stories): JsonResponse
    {
        abort_unless($request->user()->canViewStory($story), 403);

        return response()->json(['views' => $stories->recordView($story, $request->user())]);
    }

    /** Only the owner sees who watched. */
    public function viewers(Request $request, Story $story, StoryService $stories): JsonResponse
    {
        abort_unless($request->user()->id === $story->user_id, 403);

        $rows = $stories->viewers($story);
        // A viewer who left an emoji shows it next to their name.
        $reactions = $story->reactions()->pluck('emoji', 'user_id');

        return response()->json([
            'count' => $rows->count(),
            'data' => $rows->map(fn ($view) => [
                'name' => $view->user?->name,
                'username' => $view->user?->username,
                'avatar' => $view->user?->avatarUrl(),
                'at' => $view->created_at?->diffForHumans(),
                'reaction' => $reactions[$view->user_id] ?? null,
            ])->values(),
        ]);
    }

    /** A reply to a story is delivered to the author as a chat message. */
    public function reply(Request $request, Story $story, ChatService $chat): RedirectResponse
    {
        $me = $request->user();
        abort_unless($me->canViewStory($story), 403);

        $data = $request->validate(['body' => ['required', 'string', 'max:500']]);
        $author = $story->user;
        abort_if($author === null, 404);
        abort_if($me->id === $author->id, 422);
        abort_unless($me->canMessage($author), 403);

        $chat->send($me, $author, new SendMessageData(body: $data['body']));

        return back()->with('status', __('الرد وصل لصاحب الستوري ✨'));
    }

    /** A quick emoji on a story. Tapping the same one again takes it back. */
    public function react(Request $request, Story $story): RedirectResponse
    {
        $me = $request->user();
        abort_unless($me->canViewStory($story), 403);

        $emoji = $request->validate(['emoji' => ['required', 'string', 'max:8']])['emoji'];

        $existing = $story->reactions()->where('user_id', $me->id)->first();
        if ($existing !== null && $existing->emoji === $emoji) {
            $existing->delete();

            return back()->with('status', __('شيلنا التفاعل.'));
        }

        $story->reactions()->updateOrCreate(['user_id' => $me->id], ['emoji' => $emoji]);
        StoryReacted::dispatch($story, $me, $emoji);

        return back()->with('status', __('تفاعلك وصل لصاحب الستوري ✨'));
    }

    public function destroy(Request $request, Story $story, StoryService $stories): RedirectResponse
    {
        Gate::authorize('delete', $story);

        $stories->delete($story);

        return redirect()->route('feed')->with('status', __('الستوري اتمسحت.'));
    }
}
