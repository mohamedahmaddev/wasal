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

    public function trending(int $limit = 6): Collection
    {
        return Hashtag::withCount('posts')->orderByDesc('posts_count')->limit($limit)->get();
    }

    public function trendingIds(int $limit = 6): array
    {
        return Hashtag::withCount('posts')->orderByDesc('posts_count')->limit($limit)->pluck('id')->all();
    }

    public function byIds(array $ids): Collection
    {
        return Hashtag::withCount('posts')->whereIn('id', $ids)->orderByDesc('posts_count')->get();
    }
}
