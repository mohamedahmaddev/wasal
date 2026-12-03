<?php

namespace App\Repositories\Contracts;

use App\Models\Hashtag;
use Illuminate\Support\Collection;

interface HashtagRepositoryInterface
{
    public function firstOrCreate(string $name): Hashtag;

    public function trending(int $limit = 6): Collection;
}
