<?php

namespace App\Services;

use App\Models\MutedWord;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The words a person does not want to run into. They are applied inside the
 * post queries, so the website and the app hide exactly the same posts, and a
 * page of ten still holds ten posts.
 */
class MutedWords
{
    /** @return Collection<int, string> */
    public function for(User $user): Collection
    {
        return MutedWord::where('user_id', $user->id)->pluck('word');
    }

    /**
     * Takes out every post whose text carries one of the words. A repost has
     * no text of its own, so it is judged by the post it carries.
     */
    public function hideFrom(Builder|\Illuminate\Database\Eloquent\Relations\Relation $query, User $user): Builder
    {
        // A relation (a hashtag's posts, a page's wall) carries its own join, so
        // the filter goes onto the builder underneath it.
        if ($query instanceof \Illuminate\Database\Eloquent\Relations\Relation) {
            $query = $query->getQuery();
        }

        foreach ($this->for($user) as $word) {
            $query->whereRaw(
                "LOWER(COALESCE(NULLIF(posts.body, ''), (SELECT p2.body FROM posts p2 WHERE p2.id = posts.repost_of_id), '')) NOT LIKE ?",
                ['%'.$word.'%'],
            );
        }

        return $query;
    }

    /** Adds a word. A word already muted is left as it was, so a double tap is harmless. */
    public function add(User $user, string $raw): MutedWord
    {
        return MutedWord::firstOrCreate([
            'user_id' => $user->id,
            'word' => MutedWord::fold($raw),
        ]);
    }

    public function remove(User $user, int $id): bool
    {
        return MutedWord::where('user_id', $user->id)->whereKey($id)->delete() > 0;
    }

    public function count(User $user): int
    {
        return MutedWord::where('user_id', $user->id)->count();
    }

    public function full(User $user): bool
    {
        return $this->count($user) >= MutedWord::MAX_WORDS;
    }
}
