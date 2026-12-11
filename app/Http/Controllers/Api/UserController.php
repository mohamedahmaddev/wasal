<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\PostResource;
use App\Http\Resources\UserResource;
use App\Repositories\Contracts\UserRepositoryInterface;
use App\Models\User;
use Illuminate\Http\JsonResponse;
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

    /** Who came by my profile, newest visit first. */
    public function visitors(Request $request): JsonResponse
    {
        return response()->json([
            'data' => \App\Models\ProfileView::recentFor($request->user())
                ->map(fn (\App\Models\ProfileView $visit) => [
                    'user' => new UserResource($visit->viewer),
                    'seen_at' => $visit->updated_at?->toIso8601String(),
                ])
                ->values(),
            'count' => \App\Models\ProfileView::countFor($request->user()),
        ]);
    }

    /** People the app can suggest to an account that follows nobody yet. */
    public function suggested(Request $request): AnonymousResourceCollection
    {
        return UserResource::collection(
            app(UserRepositoryInterface::class)->suggestionsFor($request->user(), 5)
        );
    }

    /** Everyone else on the platform, most followed first, with an optional search. */
    public function directory(Request $request): JsonResponse
    {
        $me = $request->user();
        $q = trim((string) $request->query('q', ''));
        $blocked = $me->blockedUserIds();

        $people = User::query()
            ->realAccounts()
            ->where('id', '!=', $me->id)
            ->whereNotIn('id', $blocked)
            ->when($q !== '', fn ($query) => $query->where(function ($inner) use ($q) {
                $like = '%'.$q.'%';
                $inner->where('name', 'like', $like)->orWhere('username', 'like', $like)->orWhere('bio', 'like', $like);
            }))
            ->withCount('followers')
            ->orderByDesc('followers_count')
            ->orderByDesc('id')
            ->limit(30)
            ->get()
            ->map(fn (User $u) => (new UserResource($u))->resolve() + ['followers' => (int) $u->followers_count]);

        return response()->json(['users' => $people->values()]);
    }

    public function posts(Request $request, User $user): AnonymousResourceCollection
    {
        abort_if($request->user()->hasBlocked($user) || $user->hasBlocked($request->user()), 403);

        // The pinned post leads the profile, exactly like the website. The
        // profile's media tab asks for the pictures only.
        $posts = $user->posts()->with(['user', 'comments' => fn ($q) => $q->notBlockedBy($request->user())->with('user')])->withCount(['likes', 'comments'])
            ->when($request->boolean('media'), fn ($q) => $q->whereNotNull('image'))
            ->orderByRaw('case when pinned_at is null then 1 else 0 end')->orderByDesc('pinned_at')
            ->when(
                $request->query('sort') === 'top' && ! $request->boolean('media'),
                fn ($q) => $q->orderByRaw('(likes_count + comments_count) desc')->orderByDesc('id'),
                fn ($q) => $q->latest(),
            )
            ->paginate(10);

        return PostResource::collection($posts);
    }
}
