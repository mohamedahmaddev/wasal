<?php

namespace App\Services;

use App\Models\Comment;
use App\Models\Group;
use App\Models\MutedWord;
use App\Models\Post;
use App\Models\User;
use App\Support\Mentions;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;

/**
 * Everywhere someone wrote @my_name, in one list: posts and comments together,
 * newest first.
 *
 * The bell rings once and the mention scrolls away in a busy account. This is
 * the place where it stays. It reads the text itself rather than the
 * notifications, so it also finds the mentions from before the bell existed.
 */
class MentionInbox
{
    /** How far back one read looks. An inbox is recent news, not an archive. */
    private const WINDOW = 200;

    public function for(User $me, int $perPage = 20): LengthAwarePaginator
    {
        $rows = $this->posts($me)
            ->concat($this->comments($me))
            ->map(fn (array $row) => $row + ['snippet' => $this->snippet($row['body'], mb_strtolower($me->username))])
            ->sortByDesc(fn (array $row) => $row['at']->getTimestamp())
            ->values();

        $page = Paginator::resolveCurrentPage();
        $items = $rows->forPage($page, $perPage)->values();

        return new LengthAwarePaginator($items, $rows->count(), $perPage, $page, [
            'path' => Paginator::resolveCurrentPath(),
            'query' => request()->query(),
        ]);
    }

    /** The "like" that finds a candidate; the regex below decides if it is real. */
    private function like(User $me): string
    {
        return '%@'.mb_strtolower($me->username).'%';
    }

    /**
     * The line that brought the person here: a short window of the body around
     * the name, escaped, with the name itself marked so the eye lands on it.
     */
    private function snippet(string $body, string $username): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', $body) ?? $body);
        $pos = mb_stripos($text, '@'.$username);

        if (mb_strlen($text) > 160) {
            $start = $pos === false ? 0 : max(0, $pos - 50);
            $text = ($start > 0 ? '… ' : '').mb_substr($text, $start, 160).' …';
        }

        $safe = e($text);

        return preg_replace(
            '/@'.preg_quote($username, '/').'/iu',
            '<strong class="mention">@'.e($username).'</strong>',
            $safe,
        ) ?? $safe;
    }

    /** @return Collection<int, array<string, mixed>> */
    private function posts(User $me): Collection
    {
        $rows = Post::query()
            ->with('user')
            ->where('user_id', '!=', $me->id)
            ->whereNotIn('user_id', $me->blockedUserIds())
            ->whereNotNull('body')
            ->whereRaw('lower(posts.body) like ?', [$this->like($me)])
            ->latest()
            ->limit(self::WINDOW)
            ->get();

        return $this->keep($me, $rows->map(fn (Post $post) => [
            'kind' => 'post',
            'post_id' => $post->id,
            'comment_id' => null,
            'body' => (string) $post->body,
            'at' => $post->created_at,
            'author' => $post->user,
            'group_id' => $post->group_id,
        ]));
    }

    /** @return Collection<int, array<string, mixed>> */
    private function comments(User $me): Collection
    {
        $rows = Comment::query()
            ->with(['user', 'post'])
            ->where('user_id', '!=', $me->id)
            ->whereNotIn('user_id', $me->blockedUserIds())
            ->whereNotNull('body')
            ->whereRaw('lower(comments.body) like ?', [$this->like($me)])
            ->latest()
            ->limit(self::WINDOW)
            ->get();

        return $this->keep($me, $rows->map(fn (Comment $comment) => [
            'kind' => 'comment',
            'post_id' => $comment->post_id,
            'comment_id' => $comment->id,
            'body' => (string) $comment->body,
            'at' => $comment->created_at,
            'author' => $comment->user,
            // A comment on an archived or deleted post goes with the post: the
            // relation is null here, and the row is dropped below.
            'group_id' => $comment->post?->group_id,
            'post_missing' => $comment->post === null,
        ]));
    }

    /**
     * The rows that really do name me, in a place I am allowed to open.
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return Collection<int, array<string, mixed>>
     */
    private function keep(User $me, Collection $rows): Collection
    {
        $mine = mb_strtolower($me->username);
        $muted = app(MutedWords::class)->for($me);

        $rows = $rows->filter(function (array $row) use ($mine, $muted) {
            if (($row['post_missing'] ?? false) || ! $row['author']) {
                return false;
            }

            $named = array_map('mb_strtolower', Mentions::names($row['body']));

            if (! in_array($mine, $named, true)) {
                return false;
            }

            // The same rule the feed uses: a word someone muted never shows up.
            $folded = MutedWord::fold($row['body']);

            return ! $muted->contains(fn (string $word) => $word !== '' && str_contains($folded, $word));
        });

        // A mention must never hand someone a door they cannot open: a private
        // group stays private even when the name is written inside it.
        $groupIds = $rows->pluck('group_id')->filter()->unique()->values();
        $groups = $groupIds->isEmpty() ? collect() : Group::whereIn('id', $groupIds)->get()->keyBy('id');

        return $rows
            ->filter(function (array $row) use ($groups, $me) {
                $group = $row['group_id'] ? $groups->get($row['group_id']) : null;

                return ! $group || $group->canSee($me);
            })
            ->values();
    }
}
