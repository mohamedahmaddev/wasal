<?php

namespace App\Providers;

use App\Repositories\Contracts\HashtagRepositoryInterface;
use App\Repositories\Contracts\MessageRepositoryInterface;
use App\Repositories\Contracts\PostRepositoryInterface;
use App\Repositories\Contracts\StoryRepositoryInterface;
use App\Repositories\Contracts\UserRepositoryInterface;
use App\Repositories\Eloquent\HashtagRepository;
use App\Repositories\Eloquent\MessageRepository;
use App\Repositories\Eloquent\PostRepository;
use App\Repositories\Eloquent\StoryRepository;
use App\Repositories\Eloquent\UserRepository;
use Illuminate\Support\ServiceProvider;

class RepositoryServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $bindings = [
        PostRepositoryInterface::class => PostRepository::class,
        UserRepositoryInterface::class => UserRepository::class,
        MessageRepositoryInterface::class => MessageRepository::class,
        StoryRepositoryInterface::class => StoryRepository::class,
        HashtagRepositoryInterface::class => HashtagRepository::class,
    ];
}
