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
}
