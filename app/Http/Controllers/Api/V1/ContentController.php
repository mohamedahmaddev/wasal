<?php

namespace App\Http\Controllers\Api\V1;

use App\Data\CreatePostData;
use App\Data\UpdateProfileData;
use App\Events\CommentPosted;
use App\Events\PostEngagement;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\GuardsPostInteraction;
use App\Models\Comment;
use App\Models\Post;
use App\Support\ArabicSearch;
use App\Models\Report;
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
    use GuardsPostInteraction;

    public function __construct(private PostRepositoryInterface $posts) {}

    public static function user(User $u): array
    {
        return [
            'id' => $u->id,
            'name' => $u->name,
            'username' => $u->username,
            'avatar' => \App\Services\MediaService::signedUrlFor($u->avatar),
            'bio' => $u->bio,
            // Blocked either way: the app draws the name ashen, like the site.
            'gone' => auth()->id() !== null && auth()->id() !== $u->id
                && self::blockedIds(auth()->user())->contains($u->id),
        ];
    }

    /** The viewer's block list, read once per request so a list stays cheap. */
    private static function blockedIds(?\App\Models\User $me): \Illuminate\Support\Collection
    {
        if ($me === null) {
            return collect();
        }

        $request = app(\Illuminate\Http\Request::class);
        $key = 'gone.'.$me->id;

        if (! $request->attributes->has($key)) {
            $request->attributes->set($key, $me->blockedUserIds());
        }

        return $request->attributes->get($key);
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
            'reposts' => $p->reposts_count ?? $p->reposts()->count(),
            // Whether the person asking has reposted the post this row carries.
            'reposted_by_me' => (bool) ($p->reposted_by_me ?? false),
            'repost_of_id' => $p->repost_of_id,
            // A repost carries the post it quotes, so the phone can draw it.
            'repost_of' => $p->repost_of_id && $p->relationLoaded('repostOf') && $p->repostOf
                ? self::post($p->repostOf, $me)
                : null,
            'pinned' => (bool) $p->pinned_at,
            'edited' => (bool) $p->edited_at,
            // The author, or the admin of the group it was written in: the
            // phone hides its delete button unless this says yes.
            'can_delete' => $me !== null && ($me->id === $p->user_id || $p->moderatedBy($me)),
            'reactions' => \App\Support\ReactionSummary::for($p, $me),
            'poll' => self::pollFor($p, $me),
            'views' => (int) ($p->views ?? 0),
            'created_at' => $p->created_at?->toIso8601String(),
        ];
    }

    /** The question under a post, with the counts the app needs to draw it. */
    public static function pollFor(Post $p, ?User $me): ?array
    {
        $poll = $p->poll;

        if ($poll === null) {
            return null;
        }

        $total = $poll->totalVotes();

        return [
            'id' => $poll->id,
            'closed' => $poll->isClosed(),
            'ends_at' => $poll->ends_at?->toIso8601String(),
            'total_votes' => $total,
            'my_option' => $poll->optionOf($me),
            'options' => $poll->options->map(fn ($option) => [
                'id' => $option->id,
                'label' => $option->label,
                'votes' => $poll->votesFor($option->id),
                'percent' => $total > 0 ? (int) round($poll->votesFor($option->id) * 100 / $total) : 0,
            ])->values(),
        ];
    }

    /** Pick an answer, or move my vote to another one while the poll is open. */
    public function votePoll(Request $request, Post $post): JsonResponse
    {
        $this->guardPostInteraction($post, $request->user());

        $poll = $post->original()->poll()->with('options')->first();
        abort_if($poll === null, 404);
        abort_if($poll->isClosed(), 403, __('الاستطلاع قفل.'));

        $data = $request->validate(['option' => ['required', 'integer']]);
        $option = $poll->options->firstWhere('id', (int) $data['option']);
        abort_if($option === null, 404);

        $poll->votes()->updateOrCreate(
            ['user_id' => $request->user()->id],
            ['post_poll_option_id' => $option->id],
        );

        $original = $post->original();
        $original->load('poll');

        return response()->json(['data' => self::pollFor($original, $request->user())]);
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
            'pinned' => (bool) $c->pinned_at,
            'reactions' => \App\Support\ReactionSummary::for($c, auth()->user()),
            'created_at' => $c->created_at?->toIso8601String(),
        ];
    }

    /**
     * Everything a card draws, loaded once for the whole page: the likes decide
     * "liked by me", the reactions and the poll's votes are counted in memory
     * instead of a query per card and per option.
     *
     * @param  \Illuminate\Support\Collection<int, Post>  $items
     * @return \Illuminate\Support\Collection<int, Post>
     */
    private function cards(\Illuminate\Support\Collection $items, ?User $me): \Illuminate\Support\Collection
    {
        return $items
            ->loadMissing(['user', 'repostOf.user', 'likes', 'reactions', 'poll.options', 'poll.votes', 'repostOf.likes', 'repostOf.reactions', 'repostOf.poll.options', 'repostOf.poll.votes'])
            ->loadCount(['likes', 'comments', 'reposts']);
    }

    private function page(LengthAwarePaginator $p, Request $r): JsonResponse
    {
        $items = $this->cards($p->getCollection(), $r->user());
        $this->markReposted($items, $r->user());

        return response()->json([
            'data' => $items->map(fn (Post $post) => self::post($post, $r->user()))->values(),
            'page' => $p->currentPage(),
            'has_more' => $p->hasMorePages(),
        ]);
    }

    /** One query per page: which of these posts the person asking already reposted. */
    private function markReposted(\Illuminate\Support\Collection $items, ?User $me): void
    {
        if ($me === null || $items->isEmpty()) {
            return;
        }

        $targets = $items->map(fn (Post $p) => $p->repost_of_id ?: $p->id)->unique()->values()->all();
        $mine = Post::where('user_id', $me->id)->whereIn('repost_of_id', $targets)->pluck('repost_of_id')->all();

        foreach ($items as $item) {
            $item->reposted_by_me = in_array($item->repost_of_id ?: $item->id, $mine, true);
        }
    }

    /** Which notification kinds this person muted, for the app's settings page. */
    public function notificationPrefs(Request $request): JsonResponse
    {
        return response()->json(['muted' => \App\Services\NotificationPrefs::muted($request->user())]);
    }

    public function setNotificationPrefs(Request $request): JsonResponse
    {
        $muted = collect((array) $request->input('muted', []))->map(fn ($kind) => (string) $kind)->all();
        \App\Services\NotificationPrefs::setMuted($request->user(), $muted);

        return response()->json(['muted' => \App\Services\NotificationPrefs::muted($request->user())]);
    }

    /** The first-steps checklist the app shows on the home feed. */
    public function firstSteps(Request $request, \App\Services\FirstStepsService $steps): JsonResponse
    {
        return response()->json(['data' => $steps->for($request->user())]);
    }

    /** Hide or bring back that checklist from the app. */
    public function setFirstStepsHidden(Request $request, \App\Services\FirstStepsService $steps): JsonResponse
    {
        $hidden = $request->boolean('hidden', true);
        $hidden ? $steps->hide($request->user()) : $steps->restore($request->user());

        return response()->json(['hidden' => $hidden]);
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
        $post->load('user');
        abort_unless($post->visibleToViewer($request->user()), 403, __('حساب خاص: البوستات دي للمتابعين اللي وافق عليهم بس.'));

        abort_unless($post->containerAllows($request->user()), 403, __('البوست ده جوه جروب أو صفحة مش مفتوحة.'));
        \App\Services\PostViews::record($post, $request->user());
        $post->load('repostOf.user')->loadCount(['likes', 'comments', 'reposts']);
        $this->markReposted(collect([$post]), $request->user());

        return response()->json(['data' => self::post($post, $request->user())]);
    }

    /** Repost a post, or take my repost back. A caption turns it into a quote. */
    public function repost(Request $request, Post $post, PostService $posts): JsonResponse
    {
        $this->guardPostInteraction($post, $request->user());

        $data = $request->validate(['body' => ['nullable', 'string', 'max:500']]);

        $result = $posts->toggleRepost($request->user(), $post, $data['body'] ?? null);
        $target = $post->repost_of_id ? $post->repostOf : $post;

        return response()->json([
            'reposted' => $result !== 'removed',
            'count' => $target ? $target->reposts()->count() : 0,
        ]);
    }

    /** Pin or unpin my own post at the top of my profile. One pin at a time, like the website. */
    public function pinPost(Request $request, Post $post): JsonResponse
    {
        $me = $request->user();
        abort_unless($post->user_id === $me->id && ! $post->repost_of_id && ! $post->group_id && ! $post->page_id, 403);

        if ($post->pinned_at) {
            $post->forceFill(['pinned_at' => null])->save();

            return response()->json(['pinned' => false]);
        }

        Post::where('user_id', $me->id)->whereNotNull('pinned_at')->update(['pinned_at' => null]);
        $post->forceFill(['pinned_at' => now()])->save();

        return response()->json(['pinned' => true]);
    }

    /** Everyone who liked this post, newest first. The app shows them in a sheet. */
    public function likers(Request $request, Post $post): JsonResponse
    {
        abort_if($post->user && ($request->user()->hasBlocked($post->user) || $post->user->hasBlocked($request->user())), 404);

        abort_unless($post->visibleToViewer($request->user()), 403);
        abort_unless($post->containerAllows($request->user()), 403);

        $blocked = $request->user()->blockedUserIds();
        $rows = $post->likes()->whereNotIn('user_id', $blocked)->with('user')->latest()->limit(100)->get();

        return response()->json([
            'count' => $post->likes()->whereNotIn('user_id', $blocked)->count(),
            'data' => $rows->map(fn ($like) => $like->user ? self::user($like->user) : null)->filter()->values(),
        ]);
    }

    /** Everyone who reposted this post, newest first. The app shows them in a sheet. */
    public function reposters(Request $request, Post $post): JsonResponse
    {
        abort_if($post->user && ($request->user()->hasBlocked($post->user) || $post->user->hasBlocked($request->user())), 404);

        abort_unless($post->visibleToViewer($request->user()), 403);
        abort_unless($post->containerAllows($request->user()), 403);

        $blocked = $request->user()->blockedUserIds();
        $rows = $post->reposts()->whereNotIn('user_id', $blocked)->with('user')->latest()->limit(100)->get();

        return response()->json([
            'count' => $post->reposts()->whereNotIn('user_id', $blocked)->count(),
            'data' => $rows->map(fn (Post $r) => $r->user ? self::user($r->user) : null)->filter()->values(),
        ]);
    }

    public function store(Request $request, PostService $service): JsonResponse
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,gif,webp', 'max:5120'],
            'poll_options' => ['nullable', 'array', 'max:4'],
            'poll_options.*' => ['nullable', 'string', 'max:80'],
            'poll_ends_at' => ['nullable', 'date', 'after:now'],
        ]);

        $options = collect($data['poll_options'] ?? [])
            ->map(fn ($label) => trim((string) $label))
            ->filter(fn (string $label) => $label !== '')
            ->take(4)
            ->values()
            ->all();

        $post = $service->create($request->user(), new CreatePostData(
            $data['body'],
            $request->file('image'),
            $options,
            $data['poll_ends_at'] ?? null,
        ));
        \App\Models\PostDraft::where('user_id', $request->user()->id)->delete();

        return response()->json(['data' => self::post($post->load('user'), $request->user())], 201);
    }

    public function like(Request $request, Post $post, InteractionService $interactions): JsonResponse
    {
        $this->guardPostInteraction($post, $request->user());

        $liked = $interactions->toggleLike($post, $request->user());

        return response()->json(['liked' => $liked, 'count' => $post->likes()->count()]);
    }

    public function comments(Request $request, Post $post): JsonResponse
    {
        $sort = (string) $request->query('sort', 'oldest');

        // The comments belong to the post, so they need the post's own door:
        // a closed group's words must not be readable off this list.
        $this->guardPostInteraction($post, $request->user());

        $q = $post->comments()
            ->whereNotIn('comments.user_id', $request->user()->blockedUserIds())
            ->with(['user', 'parent.user', 'reactions.user'])
            ->withCount(['replies', 'reactions'])
            // A pinned comment always leads, whatever sort the app asked for.
            ->orderByRaw('case when pinned_at is null then 1 else 0 end');

        // Relevance and engagement read the real reaction counts now that
        // comments carry reactions, with replies as the tie-breaker.
        match ($sort) {
            'newest' => $q->orderByDesc('id'),
            'relevant' => $q->orderByDesc('reactions_count')->orderByDesc('replies_count')->orderByDesc('id'),
            'most_engagement' => $q->orderByRaw('(reactions_count + replies_count) DESC')->orderByDesc('id'),
            'least_engagement' => $q->orderByRaw('(reactions_count + replies_count) ASC')->orderBy('id'),
            default => $q->orderBy('id'),
        };

        $rows = $q->limit(500)->get();

        return response()->json([
            'data' => $rows->map(fn ($c) => self::comment($c))->values(),
            'sort' => $sort,
        ]);
    }

    public function react(Request $request, Post $post, InteractionService $interactions): JsonResponse
    {
        $this->guardPostInteraction($post, $request->user());

        $emoji = (string) $request->validate(['emoji' => ['required', 'string', 'max:8']])['emoji'];

        return response()->json($interactions->toggleReaction($post, $request->user(), $emoji));
    }

    /** The post's owner pins a comment to the top of the thread, or unpins it. */
    public function pinComment(Request $request, Comment $comment): JsonResponse
    {
        $post = $comment->post;
        abort_if($post === null, 404);
        abort_unless($post->user_id === $request->user()->id, 403);
        abort_if($comment->parent_id !== null, 422);

        $pinned = $comment->pinned_at === null;

        if ($pinned) {
            $post->comments()->whereNotNull('pinned_at')->where('id', '!=', $comment->id)
                ->update(['pinned_at' => null]);
        }

        $comment->update(['pinned_at' => $pinned ? now() : null]);

        if ($pinned) {
            \App\Support\NotifyCommentPinned::send($post, $comment, $request->user());
        }

        return response()->json([
            'data' => self::comment($comment->load(['user', 'parent.user', 'reactions.user'])),
            'pinned' => $pinned,
        ]);
    }

    public function reactComment(Request $request, Post $post, Comment $comment, InteractionService $interactions): JsonResponse
    {
        abort_unless($comment->post_id === $post->id, 404);
        $this->guardPostInteraction($post, $request->user());
        $emoji = (string) $request->validate(['emoji' => ['required', 'string', 'max:8']])['emoji'];

        return response()->json($interactions->toggleReaction($comment, $request->user(), $emoji));
    }

    public function update(Request $request, Post $post): JsonResponse
    {
        abort_unless($post->user_id === $request->user()->id, 403);
        $body = (string) $request->validate(['body' => ['required', 'string', 'max:2000']])['body'];

        if ((string) $post->body !== $body) {
            $post->recordRevision();
        }

        $post->update(['body' => $body, 'edited_at' => now()]);

        return response()->json(['data' => self::post($post->load('user'), $request->user())]);
    }

    /** What the post said before each edit, newest first. */
    public function revisions(Request $request, Post $post): JsonResponse
    {
        // The edit history is the post's own words, so it needs the post's own
        // door: a closed group's old text must not be readable off this list.
        $this->guardPostInteraction($post, $request->user());

        return response()->json([
            'data' => $post->revisions()->limit(20)->get()->map(fn (\App\Models\PostRevision $r) => [
                'body' => $r->body,
                'at' => $r->created_at?->toIso8601String(),
            ])->values(),
        ]);
    }

    public function updateComment(Request $request, Post $post, Comment $comment): JsonResponse
    {
        abort_unless($comment->post_id === $post->id, 404);
        abort_unless($comment->user_id === $request->user()->id, 403);
        $body = (string) $request->validate(['body' => ['required', 'string', 'max:1000']])['body'];

        $comment->update(['body' => $body, 'edited_at' => now()]);

        return response()->json(['data' => self::comment($comment->load(['user', 'parent.user', 'reactions.user']))]);
    }

    public function hide(Request $request, Post $post): JsonResponse
    {
        $me = $request->user();
        $row = \App\Models\HiddenPost::where('user_id', $me->id)->where('post_id', $post->id)->first();
        if ($row !== null) {
            $row->delete();

            return response()->json(['hidden' => false]);
        }
        \App\Models\HiddenPost::create(['user_id' => $me->id, 'post_id' => $post->id]);

        return response()->json(['hidden' => true]);
    }

    public function report(Request $request, Post $post): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
            'category' => ['nullable', 'string', 'max:30'],
        ]);

        \App\Models\Report::create([
            'reporter_id' => $request->user()->id,
            'reported_id' => $post->user_id,
            'post_id' => $post->id,
            'category' => $data['category'] ?? 'other',
            'target_type' => 'post',
            'reason' => $data['reason'] ?? null,
            'snapshot' => mb_substr((string) $post->body, 0, 500),
        ]);

        return response()->json(['reported' => true]);
    }

    /** Report a comment from the app; same rules as the website. */
    public function reportComment(Request $request, Comment $comment): JsonResponse
    {
        return $this->fileReport($request, (int) $comment->user_id, $comment->post_id, (int) $comment->id, 'comment', (string) $comment->body);
    }

    /** Report an account from the app. */
    public function reportUser(Request $request, User $user): JsonResponse
    {
        return $this->fileReport($request, (int) $user->id, null, null, 'user', null);
    }

    /** One report per person per thing, and never about yourself. */
    private function fileReport(Request $request, int $reportedId, ?int $postId, ?int $commentId, string $type, ?string $snapshot): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
            'category' => ['nullable', 'string', 'max:30'],
        ]);

        $me = $request->user();

        if ($me->id === $reportedId) {
            return response()->json(['message' => 'مش هينفع تبلّغ عن نفسك.'], 422);
        }

        $already = Report::query()
            ->where('reporter_id', $me->id)
            ->where('reported_id', $reportedId)
            ->where('post_id', $postId)
            ->where('comment_id', $commentId)
            ->exists();

        if ($already) {
            return response()->json([
                'reported' => true,
                'duplicate' => true,
                'message' => 'انت بلّغت عن ده قبل كده، وهنراجعه.',
            ]);
        }

        Report::create([
            'reporter_id' => $me->id,
            'reported_id' => $reportedId,
            'post_id' => $postId,
            'comment_id' => $commentId,
            'category' => $data['category'] ?? 'other',
            'target_type' => $type,
            'reason' => $data['reason'] ?? null,
            'snapshot' => $snapshot !== null ? mb_substr($snapshot, 0, 500) : null,
        ]);

        return response()->json(['reported' => true]);
    }

    /** People to suggest after the user types @. */
    /** Everywhere someone wrote @my_name: the app's side of /mentions. */
    public function mentionInbox(Request $request, \App\Services\MentionInbox $inbox): JsonResponse
    {
        $page = $inbox->for($request->user(), 20);

        return response()->json([
            'data' => collect($page->items())->map(fn (array $row) => [
                'kind' => $row['kind'],
                'post_id' => $row['post_id'],
                'comment_id' => $row['comment_id'],
                'body' => $row['body'],
                'created_at' => $row['at']->toIso8601String(),
                'author' => [
                    'id' => $row['author']->id,
                    'username' => $row['author']->username,
                    'name' => $row['author']->name,
                    'avatar' => $row['author']->avatarUrl(),
                ],
            ])->values(),
            'page' => $page->currentPage(),
            'has_more' => $page->hasMorePages(),
        ]);
    }

    public function mentions(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $me = $request->user();

        $rows = User::query()
            ->realAccounts()
            ->where('id', '!=', $me->id)
            // A blocked person, or one who blocked me, is never suggested: the
            // website's own @ dropdown already leaves them out.
            ->whereNotIn('id', $me->blockedUserIds())
            ->when($q !== '', function ($query) use ($q) {
                // "ilike" only exists on Postgres, so this endpoint answered 500
                // on MySQL and SQLite. The Arabic shapes are folded instead, so
                // «احمد» suggests «أحمد» the way search already does.
                $like = ArabicSearch::like($q);
                $query->where(fn ($w) => $w
                    ->whereRaw(ArabicSearch::column('username').' like ?', [$like])
                    ->orWhereRaw(ArabicSearch::column('name').' like ?', [$like]));
            })
            ->orderBy('name')
            ->limit(8)
            ->get();

        return response()->json(['data' => $rows->map(fn (User $u) => self::user($u))->values()]);
    }

    public function storeComment(Request $request, Post $post): JsonResponse
    {
        $this->guardPostInteraction($post, $request->user());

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

    /**
     * The follower/following counts on the web profile open a list. The app showed
     * the numbers but had nothing to tap, so who follows whom was invisible there.
     */
    public function followers(Request $request, User $user): JsonResponse
    {
        return $this->connections($request, $user, 'followers');
    }

    public function following(Request $request, User $user): JsonResponse
    {
        return $this->connections($request, $user, 'following');
    }

    private function connections(Request $request, User $user, string $relation): JsonResponse
    {
        $me = $request->user();
        abort_if($me->hasBlocked($user) || $user->hasBlocked($me), 404);
        abort_unless($user->visibleTo($me), 403, __('حساب خاص: قايمة المتابعين للمتابعين اللي وافق عليهم بس.'));

        $blocked = $me->blockedUserIds();

        $users = $user->{$relation}()
            ->whereNotIn('users.id', $blocked)
            ->orderByDesc('follows.created_at')
            ->limit(50)
            ->get()
            ->map(fn (User $u) => self::user($u));

        return response()->json(['users' => $users->values(), 'total' => $user->{$relation}()->count()]);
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
            'is_private' => (bool) $user->is_private,
            'followed_by_me' => $me->id !== $user->id && $me->following()->where('users.id', $user->id)->exists(),
            'requested_by_me' => $me->id !== $user->id && $me->sentFollowRequests()->where('users.id', $user->id)->exists(),
            'can_view_posts' => $me->id === $user->id || ! $user->is_private || $me->following()->where('users.id', $user->id)->exists(),
            // The app hides its message button instead of opening a chat the
            // person has closed to this reader.
            'can_message' => $me->id !== $user->id && $me->canMessage($user),
            'blocked_by_me' => $me->hasBlocked($user),
            'mutual' => $user->mutualFollowersCount($me),
        ]]);
    }

    public function profilePosts(Request $request, User $user): JsonResponse
    {
        $me = $request->user();
        abort_if($me->hasBlocked($user) || $user->hasBlocked($me), 404);

        abort_if(
            $me->id !== $user->id && $user->is_private && ! $me->isFollowing($user),
            403,
            __('حساب خاص: البوستات دي للمتابعين اللي وافق عليهم بس.')
        );

        // The pinned post leads the profile, exactly like the website. The
        // profile's media tab asks for the pictures only.
        $posts = $user->posts()->with('user')
            // What someone wrote inside a group or on a page stays there: the
            // website's profile leaves it out, and a closed group's post must
            // not resurface on the author's profile in the app.
            ->whereNull('group_id')
            ->whereNull('page_id')
            ->when($request->boolean('media'), fn ($q) => $q->whereNotNull('image'))
            ->withCount(['likes', 'comments'])
            ->orderByRaw('case when pinned_at is null then 1 else 0 end')->orderByDesc('pinned_at')
            ->when(
                $request->query('sort') === 'top' && ! $request->boolean('media'),
                fn ($q) => $q->orderByRaw('(likes_count + comments_count) desc')->orderByDesc('id'),
                fn ($q) => $q->latest('id'),
            )
            ->paginate(15);

        return $this->page($posts, $request);
    }

    /** The events one person is hosting: the profile's third tab in the app. */
    public function profileEvents(Request $request, User $user): JsonResponse
    {
        $me = $request->user();
        abort_if($me->hasBlocked($user) || $user->hasBlocked($me), 404);

        $now = now();
        $events = \App\Models\Event::query()
            ->where('user_id', $user->id)
            ->where(fn ($query) => $query->where('privacy', 'public')
                ->when($me->id === $user->id, fn ($q) => $q->orWhere('user_id', $user->id)))
            ->with('host')
            ->withCount(['going as going_count', 'interested as interested_count', 'comments as comments_count'])
            ->orderByRaw('case when starts_at >= ? then 0 else 1 end', [$now])
            ->orderByRaw('case when starts_at >= ? then starts_at end asc', [$now])
            ->orderByDesc('starts_at')
            ->limit(40)
            ->get();

        return response()->json([
            'data' => $events->map(fn ($event) => \App\Http\Controllers\Api\V1\EventController::event($event, $me))->values(),
        ]);
    }

    public function follow(Request $request, User $user, InteractionService $interactions): JsonResponse
    {
        abort_if($request->user()->id === $user->id, 422);
        abort_if($request->user()->hasBlocked($user) || $user->hasBlocked($request->user()), 404);

        $state = $interactions->toggleFollow($request->user(), $user);

        return response()->json([
            'following' => $state === 'following',
            'requested' => $state === 'requested',
            'state' => $state,
        ]);
    }

    /** The asks sitting on a private account, waiting for the owner. */
    public function followRequests(Request $request): JsonResponse
    {
        $me = $request->user();

        $visible = fn () => $me->followRequests()->whereNotIn('users.id', $me->blockedUserIds());

        return response()->json([
            'users' => $visible()->orderByDesc('follow_requests.created_at')->get()
                ->map(fn (User $u) => self::user($u))->values(),
            'total' => $visible()->count(),
        ]);
    }

    public function acceptFollowRequest(Request $request, User $user, InteractionService $interactions): JsonResponse
    {
        abort_if($request->user()->id === $user->id, 422);
        abort_if($request->user()->hasBlocked($user) || $user->hasBlocked($request->user()), 404);

        $accepted = $interactions->acceptFollowRequest($request->user(), $user);

        return response()->json([
            'accepted' => $accepted,
            'total' => $request->user()->followRequests()
                ->whereNotIn('users.id', $request->user()->blockedUserIds())->count(),
        ]);
    }

    public function rejectFollowRequest(Request $request, User $user, InteractionService $interactions): JsonResponse
    {
        abort_if($request->user()->id === $user->id, 422);

        $rejected = $interactions->rejectFollowRequest($request->user(), $user);

        return response()->json([
            'rejected' => $rejected,
            'total' => $request->user()->followRequests()->count(),
        ]);
    }

    public function destroy(Request $request, Post $post, PostService $posts): JsonResponse
    {
        Gate::authorize('delete', $post);
        $posts->delete($post);

        return response()->json(['deleted' => true]);
    }

    /** Takes my post off my profile, or puts it back. Nothing is deleted. */
    public function archive(Request $request, int $post): JsonResponse
    {
        $row = Post::withArchived()->findOrFail($post);
        abort_unless($row->user_id === $request->user()->id && ! $row->repost_of_id && ! $row->group_id && ! $row->page_id, 403);

        $row->forceFill(['archived_at' => $row->archived_at ? null : now()])->save();

        return response()->json(['archived' => (bool) $row->archived_at]);
    }

    /** The posts I took off my profile, newest archive first. */
    public function archiveList(Request $request): JsonResponse
    {
        $rows = Post::withArchived()
            ->where('user_id', $request->user()->id)
            ->whereNotNull('archived_at')
            ->with('user')
            ->latest('archived_at')
            ->limit(100)
            ->get();

        return response()->json(['data' => $rows->map(fn (Post $p) => self::post($p, $request->user()) + [
            'archived_at' => $p->archived_at?->toIso8601String(),
        ])->values()]);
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
            return response()->json(['users' => [], 'posts' => [], 'hashtags' => [], 'groups' => [], 'pages' => [], 'events' => []]);
        }

        $blocked = $me->blockedUserIds();
        // The same normalisation the website uses: «احمد» finds «أحمد».
        $like = ArabicSearch::like($q);

        $users = User::query()
            ->realAccounts()
            ->where(fn ($x) => $x
                ->whereRaw(ArabicSearch::column('name').' like ?', [$like])
                ->orWhereRaw(ArabicSearch::column('username').' like ?', [$like]))
            ->whereNotIn('id', $blocked)
            ->limit(20)
            ->get()
            ->map(fn (User $u) => self::user($u));

        $posts = app(\App\Services\MutedWords::class)->hideFrom(Post::query()
            ->whereRaw(ArabicSearch::column('body').' like ?', [$like])
            ->whereNotIn('user_id', $blocked)
            ->whereNotIn('id', $me->hiddenPostIds())
            // Same rule as the website: a post written in a group or on a page
            // stays there, so search cannot carry a closed group's words out.
            ->whereNull('group_id')
            ->whereNull('page_id')
            // Same rule as the website: a private account's posts are not searchable.
            ->visibleTo($me), $me)
            ->with('user')
            ->latest()
            ->limit(20)
            ->get();
        $this->markReposted($posts, $me);
        $posts = $this->cards($posts, $me)->map(fn (Post $p) => self::post($p, $me));

        $openPosts = fn ($query) => $query->whereNull('group_id')->whereNull('page_id');

        $hashtags = Hashtag::query()
            ->whereRaw(ArabicSearch::column('name').' like ?', [$like])
            ->whereHas('posts', $openPosts)
            ->withCount(['posts as posts_count' => $openPosts])
            ->orderByDesc('posts_count')
            ->limit(10)
            ->get()
            ->map(fn ($h) => ['name' => $h->name, 'posts' => $h->posts_count]);

        // Groups and pages were searchable on the web but invisible in the app,
        // so something he just created could not be found again from the phone.
        $groups = \App\Models\Group::query()
            ->where(fn ($x) => $x->whereRaw(\App\Support\ArabicSearch::column('name').' like ?', [\App\Support\ArabicSearch::like($q)])
                ->orWhereRaw(\App\Support\ArabicSearch::column('description').' like ?', [\App\Support\ArabicSearch::like($q)]))
            ->withCount('members')
            ->orderByDesc('members_count')
            ->limit(10)
            ->get()
            ->map(fn ($g) => [
                'slug' => $g->slug,
                'name' => $g->name,
                'members' => (int) $g->members_count,
                'privacy' => $g->privacy,
            ]);

        $pages = \App\Models\Page::query()
            ->where(fn ($x) => $x->whereRaw(\App\Support\ArabicSearch::column('name').' like ?', [\App\Support\ArabicSearch::like($q)])
                ->orWhereRaw(\App\Support\ArabicSearch::column('about').' like ?', [\App\Support\ArabicSearch::like($q)]))
            ->withCount('followers')
            ->orderByDesc('followers_count')
            ->limit(10)
            ->get()
            ->map(fn ($p) => [
                'slug' => $p->slug,
                'name' => $p->name,
                'category' => $p->category,
                'followers' => (int) $p->followers_count,
            ]);

        // Events too: a public one still ahead is something people look for.
        $events = \App\Models\Event::query()
            ->where('privacy', 'public')
            ->where('starts_at', '>=', now())
            ->where(fn ($x) => $x->where('title', 'like', "%{$q}%")->orWhere('description', 'like', "%{$q}%"))
            ->orderBy('starts_at')
            ->limit(10)
            ->get()
            ->map(fn ($e) => [
                'id' => $e->id,
                'title' => $e->title,
                'starts_at' => $e->starts_at?->toIso8601String(),
                'place' => $e->place,
            ]);

        return response()->json([
            'users' => $users->values(),
            'posts' => $posts->values(),
            'hashtags' => $hashtags->values(),
            'groups' => $groups->values(),
            'pages' => $pages->values(),
            'events' => $events->values(),
        ]);
    }

    /** One hashtag's posts, the same list the website shows at /hashtags/{name}. */
    public function hashtag(Request $request, string $name): JsonResponse
    {
        $me = $request->user();
        $tag = Hashtag::where('name', ltrim(mb_strtolower($name), '#'))->firstOrFail();

        $sort = $request->query('sort') === 'top' ? 'top' : 'latest';

        $query = app(\App\Services\MutedWords::class)->hideFrom($tag->posts()
            ->with('user')
            ->whereNotIn('user_id', $me->hiddenAuthorIds())
            // A post written in a group or on a page stays there, exactly like
            // the website's hashtag page: no closed group's words on a hashtag.
            ->whereNull('group_id')
            ->whereNull('page_id')
            ->visibleTo($me), $me);

        $posts = ($sort === 'top'
                ? $query->withCount('likes')->orderByDesc('likes_count')->orderByDesc('id')
                : $query->orderByDesc('created_at')->orderByDesc('id'))
            ->paginate(15);

        $page = $this->page($posts, $request)->getData(true);
        $page['tag'] = [
            'name' => $tag->name,
            'following' => $tag->isFollowedBy($me),
            'followers' => $tag->followers()->count(),
        ];

        return response()->json($page);
    }

    /** Follow a topic, or stop following it. Its posts reach the latest feed. */
    public function followHashtag(Request $request, string $name): JsonResponse
    {
        $me = $request->user();
        $tag = Hashtag::where('name', ltrim(mb_strtolower($name), '#'))->firstOrFail();
        $on = $tag->isFollowedBy($me);

        $on ? $tag->followers()->detach($me->id) : $tag->followers()->attach($me->id);

        return response()->json(['following' => ! $on, 'followers' => $tag->followers()->count()]);
    }

    /** The tags people are using most, for the app's Explore row. */
    public function hashtags(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $limit = min(50, max(1, (int) $request->query('limit', 20)));

        $visible = fn ($query) => $query->visibleTo($request->user())->whereNull('group_id')->whereNull('page_id');

        $rows = Hashtag::query()
            ->whereHas('posts', $visible)
            ->when($q !== '', fn ($query) => $query->whereRaw(ArabicSearch::column('name').' like ?', [ArabicSearch::like($q)]))
            ->withCount(['posts as posts_count' => $visible])
            ->orderByDesc('posts_count')
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->map(fn ($h) => ['name' => $h->name, 'posts' => $h->posts_count])
            ->values();

        $following = $request->user()->followedHashtags()
            ->withCount(['posts as posts_count' => $visible])
            ->orderByDesc('posts_count')
            ->limit(50)
            ->get()
            ->map(fn ($h) => ['name' => $h->name, 'posts' => $h->posts_count])
            ->values();

        return response()->json(['hashtags' => $rows, 'following' => $following]);
    }

    public function saved(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));

        $rows = $request->user()->savedPosts()
            ->visibleTo($request->user())
            ->whereNotIn('posts.user_id', $request->user()->blockedUserIds())
            ->with('user')
            // lower() on both sides so the search behaves the same on Postgres and SQLite.
            ->when($q !== '', fn ($query) => $query->whereRaw('lower(posts.body) like ?', ['%'.mb_strtolower($q).'%']))
            ->orderByDesc('saved_posts.created_at')
            ->paginate(15);

        return $this->page($rows, $request);
    }

    public function toggleSave(Request $request, Post $post): JsonResponse
    {
        $this->guardPostInteraction($post, $request->user());

        $me = $request->user();
        $on = $me->savedPosts()->where('post_id', $post->id)->exists();

        $on ? $me->savedPosts()->detach($post->id) : $me->savedPosts()->attach($post->id);
        $me->forgetSavedPosts();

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
