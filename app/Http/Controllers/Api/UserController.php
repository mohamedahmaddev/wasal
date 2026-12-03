<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\PostResource;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class UserController extends Controller
{
    public function show(Request $request, User $user): UserResource
    {
        abort_if($request->user()->hasBlocked($user) || $user->hasBlocked($request->user()), 403);

        $user->loadCount(['posts', 'followers']);

        return new UserResource($user);
    }

    public function posts(Request $request, User $user): AnonymousResourceCollection
    {
        abort_if($request->user()->hasBlocked($user) || $user->hasBlocked($request->user()), 403);

        $posts = $user->posts()->with(['user', 'comments.user'])->withCount(['likes', 'comments'])->latest()->paginate(10);

        return PostResource::collection($posts);
    }
}
