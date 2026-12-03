<?php

namespace App\Repositories\Contracts;

use App\Models\Post;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

interface PostRepositoryInterface
{
    /** @param array<string, mixed> $attributes */
    public function create(User $author, array $attributes): Post;

    public function delete(Post $post): void;

    public function findRepost(User $user, Post $post): ?Post;

    /** @param array<string, mixed> $attributes */
    public function createRepost(User $user, Post $post, array $attributes = []): Post;

    /** @param array<int, string> $names */
    public function syncHashtags(Post $post, array $names): void;

    public function toggleLike(Post $post, User $user): bool;

    public function forFeed(int $limit = 20): Collection;

    public function timelineFor(User $user, int $perPage = 10): LengthAwarePaginator;

    public function exploreFor(User $user, int $perPage = 10): LengthAwarePaginator;
}
