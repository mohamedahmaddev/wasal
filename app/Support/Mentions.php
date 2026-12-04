<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * @username in a post, a comment or a caption.
 *
 * One regex decides what counts as a mention, so the name that turns into a
 * link is exactly the name that rings a bell. Usernames are alpha_dash and 3-30
 * characters long, which is why the pattern insists on those limits: "@a" is
 * text, "@sara_ahmed" is a person.
 */
class Mentions
{
    public const PATTERN = '/(?<![\p{L}\p{N}_@])@([A-Za-z0-9_][A-Za-z0-9_-]{1,28}[A-Za-z0-9_])/u';

    /** A wall of names must not turn into a wall of notifications. */
    public const MAX_PER_BODY = 10;

    /** @return string[] the usernames named in the text, in the order they appear */
    public static function names(?string $body): array
    {
        if (! $body) {
            return [];
        }

        preg_match_all(self::PATTERN, $body, $matches);

        return array_slice(array_values(array_unique($matches[1] ?? [])), 0, self::MAX_PER_BODY);
    }

    /**
     * The real accounts named in the text. The author is left out: nobody needs
     * a bell for naming themselves. Matching is case-insensitive because people
     * type @Sara as often as @sara.
     *
     * @return Collection<int, User>
     */
    public static function users(?string $body, ?User $author = null): Collection
    {
        $names = self::names($body);

        if ($names === []) {
            return collect();
        }

        return User::whereIn(DB::raw('lower(username)'), array_map('mb_strtolower', $names))
            ->when($author, fn ($query) => $query->whereKeyNot($author->getKey()))
            ->get();
    }

    /**
     * The body with clickable @names, already escaped, so it is safe inside
     * {!! !!}. A name that belongs to no account stays plain text: a dead link
     * to a profile that does not exist is worse than no link at all.
     */
    public static function linkify(?string $body): string
    {
        $safe = e($body ?? '');

        if (self::names($body) === []) {
            return $safe;
        }

        $accounts = self::users($body)->keyBy(fn (User $user) => mb_strtolower($user->username));

        return preg_replace_callback(self::PATTERN, function (array $match) use ($accounts) {
            $user = $accounts->get(mb_strtolower($match[1]));

            if (! $user) {
                return $match[0];
            }

            $url = route('profile.show', ['user' => $user->username]);

            return '<a href="'.e($url).'" class="mention">@'.e($user->username).'</a>';
        }, $safe);
    }
}
