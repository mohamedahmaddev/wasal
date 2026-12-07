<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\PostResource;
use App\Http\Resources\UserResource;
use App\Repositories\Contracts\UserRepositoryInterface;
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

    /** People the app can suggest to an account that follows nobody yet. */
    public function suggested(Request $request): AnonymousResourceCollection
    {
        return UserResource::collection(
            app(UserRepositoryInterface::class)->suggestionsFor($request->user(), 5)
        );
    }

    public function posts(Request $request, User $user): AnonymousResourceCollection
    {
        abort_if($request->user()->hasBlocked($user) || $user->hasBlocked($request->user()), 403);

        // The pinned post leads the profile, exactly like the website.
        $posts = $user->posts()->with(['user', 'comments.user'])->withCount(['likes', 'comments'])
            ->orderByRaw('case when pinned_at is null then 1 else 0 end')->orderByDesc('pinned_at')->latest()->paginate(10);

        return PostResource::collection($posts);
    }
}
