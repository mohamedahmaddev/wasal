<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\PostResource;
use App\Models\Post;
use App\Repositories\Contracts\PostRepositoryInterface;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PostController extends Controller
{
    public function __construct(private PostRepositoryInterface $posts) {}

    public function index(): AnonymousResourceCollection
    {
        return PostResource::collection($this->posts->forFeed(20));
    }

    public function show(Post $post): PostResource
    {
        $post->load(['user', 'hashtags', 'comments.user', 'repostOf.user']);

        return new PostResource($post);
    }
}
