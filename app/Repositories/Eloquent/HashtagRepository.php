<?php

namespace App\Repositories\Eloquent;

use App\Models\Hashtag;
use App\Repositories\Contracts\HashtagRepositoryInterface;
use Illuminate\Support\Collection;

class HashtagRepository implements HashtagRepositoryInterface
{
    public function firstOrCreate(string $name): Hashtag
    {
        return Hashtag::firstOrCreate(['name' => $name]);
    }

    /**
     * The public list is shared by everyone and cached once, so it counts only
     * posts by public accounts: a private account's post must not push a tag up
     * the trending row or leave a tag visible that only it used.
     */
    private function publicPosts(): \Closure
    {
        return fn ($query) => $query->whereHas('user', fn ($user) => $user->where('is_private', false));
    }

    public function trending(int $limit = 6): Collection
    {
        return Hashtag::whereHas('posts', $this->publicPosts())
            ->withCount(['posts as posts_count' => $this->publicPosts()])
            ->orderByDesc('posts_count')
            ->limit($limit)
            ->get();
    }

    public function trendingIds(int $limit = 6): array
    {
        return Hashtag::whereHas('posts', $this->publicPosts())
            ->withCount(['posts as posts_count' => $this->publicPosts()])
            ->orderByDesc('posts_count')
            ->limit($limit)
            ->pluck('id')
            ->all();
    }

    public function byIds(array $ids): Collection
    {
        return Hashtag::withCount(['posts as posts_count' => $this->publicPosts()])
            ->whereIn('id', $ids)
            ->orderByDesc('posts_count')
            ->get();
    }
}
