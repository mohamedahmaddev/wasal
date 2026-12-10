<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\PostResource;
use App\Models\Post;
use App\Repositories\Contracts\PostRepositoryInterface;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Request;

class PostController extends Controller
{
    public function __construct(private PostRepositoryInterface $posts) {}

    public function index(): AnonymousResourceCollection
    {
        return PostResource::collection($this->posts->forFeed(20));
    }

    public function show(Request $request, Post $post): PostResource
    {
        $post->load('user');
        abort_unless($post->visibleToViewer($request->user()), 403, __('حساب خاص: البوستات دي للمتابعين اللي وافق عليهم بس.'));

        $post->load(['hashtags', 'comments.user', 'repostOf.user']);

        return new PostResource($post);
    }
}
