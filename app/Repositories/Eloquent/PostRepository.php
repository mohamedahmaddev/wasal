<?php

namespace App\Repositories\Eloquent;

use App\Models\Hashtag;
use App\Models\Post;
use App\Models\User;
use App\Repositories\Contracts\PostRepositoryInterface;
use App\Services\MutedWords;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class PostRepository implements PostRepositoryInterface
{
    /** @var array<int, string> */
    private const POOL = 300;

    /** @var array<int, string> */
    /**
     * What a feed card draws, with one rule: the words of people the reader
     * blocked never come along, on the post or on the post it reposts.
     */
    private function feedRelations(User $viewer): array
    {
        $blocked = $viewer->blockedUserIds();
        // A card draws each comment's reactions and any poll, so they come with
        // the card: one query each per page instead of one per card.
        $comments = fn ($q) => $q->whereNotIn('user_id', $blocked)->with(['user', 'reactions']);

        return [
            'user', 'likes', 'reposts', 'poll', 'repostOf.user', 'repostOf.likes', 'repostOf.reposts', 'repostOf.poll',
            'comments' => $comments,
            'repostOf.comments' => $comments,
        ];
    }

    public function __construct(private MutedWords $muted) {}

    public function create(User $author, array $attributes): Post
    {
        return $author->posts()->create($attributes);
    }

    public function delete(Post $post): void
    {
        $post->delete();
    }

    public function findRepost(User $user, Post $post): ?Post
    {
        return Post::where('user_id', $user->id)->where('repost_of_id', $post->id)->first();
    }

    public function createRepost(User $user, Post $post, array $attributes = []): Post
    {
        return Post::create($attributes + [
            'user_id' => $user->id,
            'body' => '',
            'repost_of_id' => $post->id,
        ]);
    }

    public function syncHashtags(Post $post, array $names): void
    {
        $ids = collect($names)->map(fn (string $name) => Hashtag::firstOrCreate(['name' => $name])->id);

        $post->hashtags()->sync($ids);
    }

    public function toggleLike(Post $post, User $user): bool
    {
        $like = $post->likes()->where('user_id', $user->id)->first();

        if ($like) {
            $like->delete();

            return false;
        }

        $post->likes()->create(['user_id' => $user->id]);

        return true;
    }

    public function timelineFor(User $user, int $perPage = 10): LengthAwarePaginator
    {
        $authorIds = $user->following()->pluck('users.id')->push($user->id)->diff($user->hiddenAuthorIds());
        $tagIds = $user->followedHashtags()->pluck('hashtags.id')->all();

        return $this->muted->hideFrom(Post::with($this->feedRelations($user))
            ->visibleTo($user)
            ->where(function ($query) use ($authorIds, $tagIds) {
                // A post written in a group or on a page stays there: it is not
                // the author's personal post, and a closed group's words must
                // not reach the followers' feed.
                $query->where(fn ($own) => $own
                    ->whereIn('user_id', $authorIds)
                    ->whereNull('group_id')
                    ->whereNull('page_id'));

                if ($tagIds !== []) {
                    // A topic I follow brings its posts here too, but never a
                    // post from a group or a page: those stay where they were.
                    $query->orWhere(fn ($tagged) => $tagged
                        ->whereNull('group_id')
                        ->whereNull('page_id')
                        ->whereHas('hashtags', fn ($tag) => $tag->whereIn('hashtags.id', $tagIds)));
                }
            })
            // "مش مهتم" takes a post out of the feed for the person who hid it.
            ->whereNotIn('id', $user->hiddenPostIds()), $user)
            ->latest()->paginate($perPage);
    }

    public function exploreFor(User $user, int $perPage = 10): LengthAwarePaginator
    {
        return $this->muted->hideFrom(Post::with($this->feedRelations($user))
            ->visibleTo($user)
            ->whereNotIn('user_id', $user->hiddenAuthorIds())
            ->whereNull('group_id')
            ->whereNull('page_id')
            ->whereNotIn('id', $user->hiddenPostIds()), $user)
            ->latest()->paginate($perPage);
    }

    public function rankedFor(User $user, int $perPage = 10): LengthAwarePaginator
    {
        $hidden = $user->hiddenAuthorIds();
        $followed = $user->following()->pluck('users.id')->all();

        // Candidate pool: recent posts from everyone you can see. Ranking inside
        // this window is what keeps an old viral post from sitting on top forever.
        $pool = $this->rankCandidates($user, $hidden, now()->subDays(14), self::POOL);
        if ($pool->count() < $perPage) {
            $pool = $this->rankCandidates($user, $hidden, null, self::POOL);
        }

        $now = now();
        $scored = $pool->map(function (Post $post) use ($user, $followed, $now) {
            $affinity = $post->user_id === $user->id ? 1.5 : (in_array($post->user_id, $followed, true) ? 1.0 : 0.35);
            $engagement = log1p($post->likes_count + 2 * $post->comments_count + 3 * $post->reposts_count);
            $hours = max(0, $post->created_at->diffInMinutes($now) / 60);

            $post->feed_score = round(($affinity + $engagement) * exp(-$hours / 36), 6);
            $post->suggested = $post->user_id !== $user->id && ! in_array($post->user_id, $followed, true);

            return $post;
        })->sortByDesc('feed_score')->values();

        // Author diversity: at most two posts in a row from the same account.
        $ordered = [];
        $pending = $scored->all();
        $lastAuthor = null;
        $run = 0;
        while ($pending !== []) {
            $pickedKey = null;
            foreach ($pending as $key => $candidate) {
                if ($candidate->user_id !== $lastAuthor || $run < 2) {
                    $pickedKey = $key;
                    break;
                }
            }
            if ($pickedKey === null) {
                $pickedKey = array_key_first($pending);
            }
            $candidate = $pending[$pickedKey];
            unset($pending[$pickedKey]);
            $ordered[] = $candidate;
            $run = $candidate->user_id === $lastAuthor ? $run + 1 : 1;
            $lastAuthor = $candidate->user_id;
        }

        $page = Paginator::resolveCurrentPage();
        // Only this page's posts get the relations the card needs; the rest of
        // the pool was scored from counts alone.
        $pageItems = (new \Illuminate\Database\Eloquent\Collection(array_slice($ordered, ($page - 1) * $perPage, $perPage)));
        if ($pageItems->isNotEmpty()) {
            $pageItems->load($this->feedRelations($user));
        }

        $paginator = new Paginator($pageItems, count($ordered), $perPage, $page, [
            'path' => Paginator::resolveCurrentPath(),
            'query' => request()->query(),
        ]);

        return $paginator;
    }

    /** @param Collection<int, int|string> $hidden */
    private function rankCandidates(User $user, Collection $hidden, ?\DateTimeInterface $since, int $limit): Collection
    {
        return $this->muted->hideFrom(Post::query()
            ->visibleTo($user)
            ->select('id', 'user_id', 'body', 'image', 'repost_of_id', 'created_at')
            ->withCount(['likes', 'comments', 'reposts'])
            ->whereNotIn('user_id', $hidden)
            ->whereNull('group_id')
            ->whereNull('page_id')
            ->whereNotIn('id', $user->hiddenPostIds()), $user)
            ->when($since, fn ($q) => $q->where('created_at', '>=', $since))
            ->latest()
            ->limit($limit)
            ->get();
    }

    public function forFeed(int $limit = 20): Collection
    {
        return Post::with(['user', 'likes', 'comments' => fn ($q) => $q->with('user'), 'reposts', 'repostOf.user'])
            ->latest()->limit($limit)->get();
    }
}
