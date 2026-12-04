<?php

namespace App\Http\Controllers\Api\V1;

use App\Data\CreatePostData;
use App\Data\UpdateProfileData;
use App\Events\CommentPosted;
use App\Events\PostEngagement;
use App\Http\Controllers\Controller;
use App\Models\Comment;
use App\Models\Post;
use App\Models\Hashtag;
use App\Models\User;
use App\Repositories\Contracts\PostRepositoryInterface;
use App\Services\InteractionService;
use App\Services\MediaService;
use App\Services\ProfileService;
use App\Services\PostService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;

/** Feed, posts, likes, comments and profiles for the mobile app. The website's own services do the work. */
class ContentController extends Controller
{
    public function __construct(private PostRepositoryInterface $posts) {}

    public static function user(User $u): array
    {
        return ['id' => $u->id, 'name' => $u->name, 'username' => $u->username, 'avatar' => \App\Services\MediaService::signedUrlFor($u->avatar), 'bio' => $u->bio];
    }

    public static function post(Post $p, ?User $me): array
    {
        return [
            'id' => $p->id,
            'body' => $p->body,
            'image' => \App\Services\MediaService::signedUrlFor($p->image),
            'author' => $p->user ? self::user($p->user) : null,
            'likes' => $p->likes_count ?? $p->likes()->count(),
            'comments' => $p->comments_count ?? $p->comments()->count(),
            'liked_by_me' => $p->isLikedBy($me),
            'repost_of_id' => $p->repost_of_id,
            'pinned' => (bool) $p->pinned_at,
            'edited' => (bool) $p->edited_at,
            'created_at' => $p->created_at?->toIso8601String(),
        ];
    }

    public static function comment(Comment $c): array
    {
        return [
            'id' => $c->id,
            'post_id' => $c->post_id,
            'parent_id' => $c->parent_id,
            'reply_to' => $c->parent?->user?->username,
            'body' => $c->body,
            'audio' => \App\Services\MediaService::signedUrlFor($c->audio),
            'author' => $c->user ? self::user($c->user) : null,
            'edited' => (bool) $c->edited_at,
            'created_at' => $c->created_at?->toIso8601String(),
        ];
    }

    private function page(LengthAwarePaginator $p, Request $r): JsonResponse
    {
        $items = $p->getCollection()->loadMissing('user')->loadCount(['likes', 'comments']);

        return response()->json([
            'data' => $items->map(fn (Post $post) => self::post($post, $r->user()))->values(),
            'page' => $p->currentPage(),
            'has_more' => $p->hasMorePages(),
        ]);
    }

    public function feed(Request $request): JsonResponse
    {
        $user = $request->user();
        $p = $request->query('sort') === 'latest' ? $this->posts->timelineFor($user) : $this->posts->rankedFor($user);

        return $this->page($p, $request);
    }

    public function explore(Request $request): JsonResponse
    {
        return $this->page($this->posts->exploreFor($request->user()), $request);
    }

    public function show(Request $request, Post $post): JsonResponse
    {
        abort_if($post->user && ($request->user()->hasBlocked($post->user) || $post->user->hasBlocked($request->user())), 404);
        $post->load('user')->loadCount(['likes', 'comments']);

        return response()->json(['data' => self::post($post, $request->user())]);
    }

    public function store(Request $request, PostService $service): JsonResponse
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,gif,webp', 'max:5120'],
        ]);

        $post = $service->create($request->user(), new CreatePostData($data['body'], $request->file('image')));

        return response()->json(['data' => self::post($post->load('user'), $request->user())], 201);
    }

    public function like(Request $request, Post $post, InteractionService $interactions): JsonResponse
    {
        $liked = $interactions->toggleLike($post, $request->user());

        return response()->json(['liked' => $liked, 'count' => $post->likes()->count()]);
    }

    public function comments(Request $request, Post $post): JsonResponse
    {
        $rows = $post->comments()->with(['user', 'parent.user'])->orderBy('id')->limit(500)->get();

        return response()->json(['data' => $rows->map(fn ($c) => self::comment($c))->values()]);
    }

    public function storeComment(Request $request, Post $post): JsonResponse
    {
        $data = $request->validate([
            'body' => ['nullable', 'string', 'max:1000'],
            'parent_id' => ['nullable', 'integer', 'exists:comments,id'],
            'audio' => ['nullable', 'file', 'mimes:mp3,m4a,aac,ogg,wav,webm,3gp,mp4', 'max:15360'],
        ]);

        $audio = $request->file('audio');
        abort_if(! $audio && blank($data['body'] ?? null), 422, __('اكتب تعليق أو سجّل صوت.'));

        $parentId = null;
        if (! empty($data['parent_id'])) {
            $target = Comment::findOrFail($data['parent_id']);
            abort_unless($target->post_id === $post->id, 422);
            $parentId = $target->id;                            // replies nest at any depth
        }

        $comment = $post->comments()->create([
            'user_id' => $request->user()->id,
            'parent_id' => $parentId,
            'body' => $audio ? null : ($data['body'] ?? null),
            'audio' => app(MediaService::class)->store($audio, 'comments'),
        ]);
        CommentPosted::dispatch($comment, $request->user());
        PostEngagement::dispatch($post->id, $request->user()->id);

        return response()->json(['data' => self::comment($comment->load(['user', 'parent.user'])), 'count' => $post->comments()->count()], 201);
    }

    public function profile(Request $request, User $user): JsonResponse
    {
        $me = $request->user();
        abort_if($me->hasBlocked($user) || $user->hasBlocked($me), 404);

        return response()->json(['data' => self::user($user) + [
            'posts' => $user->posts()->count(),
            'followers' => $user->followers()->count(),
            'following' => $user->following()->count(),
            'is_me' => $me->id === $user->id,
            'followed_by_me' => $me->id !== $user->id && $me->following()->where('users.id', $user->id)->exists(),
        ]]);
    }

    public function profilePosts(Request $request, User $user): JsonResponse
    {
        $me = $request->user();
        abort_if($me->hasBlocked($user) || $user->hasBlocked($me), 404);

        return $this->page($user->posts()->with('user')->latest('id')->paginate(15), $request);
    }

    public function follow(Request $request, User $user, InteractionService $interactions): JsonResponse
    {
        abort_if($request->user()->id === $user->id, 422);
        abort_if($request->user()->hasBlocked($user) || $user->hasBlocked($request->user()), 404);

        return response()->json(['following' => $interactions->toggleFollow($request->user(), $user)]);
    }

    public function destroy(Request $request, Post $post, PostService $posts): JsonResponse
    {
        Gate::authorize('delete', $post);
        $posts->delete($post);

        return response()->json(['deleted' => true]);
    }

    public function destroyComment(Request $request, Post $post, Comment $comment): JsonResponse
    {
        abort_unless($comment->post_id === $post->id, 404);
        Gate::authorize('delete', $comment);

        // Replies go with their comment, so a voice reply loses its file too.
        Comment::where('parent_id', $comment->id)->get()->each->delete();
        $comment->delete();
        PostEngagement::dispatch($post->id, $request->user()->id);

        return response()->json(['deleted' => true, 'count' => $post->comments()->count()]);
    }

    public function search(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $me = $request->user();

        if (mb_strlen($q) < 2) {
            return response()->json(['users' => [], 'posts' => [], 'hashtags' => []]);
        }

        $blocked = $me->blockedUserIds();

        $users = User::query()
            ->where(fn ($x) => $x->where('name', 'like', "%{$q}%")->orWhere('username', 'like', "%{$q}%"))
            ->whereNotIn('id', $blocked)
            ->limit(20)
            ->get()
            ->map(fn (User $u) => self::user($u));

        $posts = Post::query()
            ->where('body', 'like', "%{$q}%")
            ->whereNotIn('user_id', $blocked)
            ->with('user')
            ->latest()
            ->limit(20)
            ->get()
            ->loadCount(['likes', 'comments'])
            ->map(fn (Post $p) => self::post($p, $me));

        $hashtags = Hashtag::query()
            ->where('name', 'like', "%{$q}%")
            ->withCount('posts')
            ->orderByDesc('posts_count')
            ->limit(10)
            ->get()
            ->map(fn ($h) => ['name' => $h->name, 'posts' => $h->posts_count]);

        return response()->json(['users' => $users->values(), 'posts' => $posts->values(), 'hashtags' => $hashtags->values()]);
    }

    public function saved(Request $request): JsonResponse
    {
        $rows = $request->user()->savedPosts()
            ->with('user')
            ->orderByDesc('saved_posts.created_at')
            ->paginate(15);

        return $this->page($rows, $request);
    }

    public function toggleSave(Request $request, Post $post): JsonResponse
    {
        $me = $request->user();
        $on = $me->savedPosts()->where('post_id', $post->id)->exists();

        $on ? $me->savedPosts()->detach($post->id) : $me->savedPosts()->attach($post->id);

        return response()->json(['saved' => ! $on]);
    }

    /** Name, bio, avatar and cover from the app. The website's service keeps its rules. */
    public function updateMe(Request $request): JsonResponse
    {
        $me = $request->user();
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'bio' => ['nullable', 'string', 'max:500'],
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,gif,webp', 'max:5120'],
            'cover' => ['nullable', 'image', 'mimes:jpg,jpeg,png,gif,webp', 'max:10240'],
        ]);

        $profiles = app(ProfileService::class);

        if ($request->file('cover')) {
            $profiles->updateCover($me, $request->file('cover'));
        }

        $user = $profiles->update($me, new UpdateProfileData([
            'name' => $data['name'] ?? $me->name,
            'username' => $me->username,
            'bio' => array_key_exists('bio', $data) ? $data['bio'] : $me->bio,
            'story_privacy' => $me->story_privacy ?: 'everyone',
            'message_privacy' => $me->message_privacy ?: 'everyone',
        ], $request->file('avatar')));

        return response()->json(['data' => self::user($user->fresh()) + ['cover' => $user->coverUrl()]]);
    }
}
