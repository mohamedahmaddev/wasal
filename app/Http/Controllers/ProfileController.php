<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateProfileRequest;
use App\Models\ProfileView;
use App\Models\User;
use App\Data\UpdateProfileData;
use App\Services\ProfileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function show(Request $request, User $user): View
    {
        $me = $request->user();

        // A guest opens this page from a shared link. There is no one to block
        // and no mutual friends to count, so the read-only parts still render.
        if ($me && $me->id !== $user->id && ($me->hasBlocked($user) || $user->hasBlocked($me))) {
            return view('profile.blocked', ['profileUser' => $user, 'iBlocked' => $me->hasBlocked($user)]);
        }

        // Two views of the same person: what they wrote, and the pictures they
        // posted.
        $tab = (string) $request->query('tab', 'posts');
        $tab = in_array($tab, ['posts', 'media', 'events'], true) ? $tab : 'posts';

        // Two ways to read the same list: what they just said, and what got the
        // most back. Pinned stays on top either way - it is pinned on purpose.
        $sort = (string) $request->query('sort', 'latest');
        $sort = $sort === 'top' ? 'top' : 'latest';

        // A private account keeps its posts for the people it approved.
        $canSeePosts = $me === null ? ! $user->is_private : $user->visibleTo($me);

        $posts = $user->posts()
            // What someone wrote inside a group or on a page stays there.
            ->whereNull('group_id')
            ->whereNull('page_id')
            ->with(['likes', 'poll', 'comments' => fn ($q) => $q->notBlockedBy(auth()->user())->with(['user', 'reactions']), 'user', 'reposts', 'repostOf.user', 'repostOf.likes', 'repostOf.poll', 'repostOf.comments' => fn ($q) => $q->notBlockedBy(auth()->user())->with(['user', 'reactions']), 'repostOf.reposts'])
            ->when(! $canSeePosts, fn ($q) => $q->whereRaw('1 = 0'))
            ->when($tab === 'media', fn ($q) => $q->whereNotNull('image'))
            ->withCount(['likes', 'comments'])
            ->orderByRaw('pinned_at is null')->orderByDesc('pinned_at')
            ->when(
                $sort === 'top' && $tab !== 'media',
                fn ($q) => $q->orderByRaw('(likes_count + comments_count) desc')->orderByDesc('id'),
                fn ($q) => $q->latest(),
            )
            ->paginate($tab === 'media' ? 18 : 10);

        // Someone opened my profile: I get to see that they came by.
        if ($me && $me->id !== $user->id) {
            ProfileView::record($me, $user);
        }

        // A ring on the avatar when there is something to watch. Same rule as the
        // stories page: if it would not open for me, the profile does not advertise it.
        $hasStories = $me !== null && app(\App\Repositories\Contracts\StoryRepositoryInterface::class)
            ->activeFor($user)
            ->contains(fn ($story) => $me->canViewStory($story));

        // What they are hosting. A private one is theirs to see and nobody else's.
        $events = collect();
        if ($tab === 'events') {
            $now = now();
            $events = \App\Models\Event::query()
                ->where('user_id', $user->id)
                ->where(fn ($query) => $query->where('privacy', 'public')
                    ->when($me && $me->id === $user->id, fn ($q) => $q->orWhere('user_id', $user->id)))
                ->withCount(['going as going_count'])
                ->orderByRaw('case when starts_at >= ? then 0 else 1 end', [$now])
                ->orderByRaw('case when starts_at >= ? then starts_at end asc', [$now])
                ->orderByDesc('starts_at')
                ->limit(40)
                ->get();
        }

        return view('profile.show', [
            'profileUser' => $user->loadCount(['posts', 'followers', 'following']),
            'events' => $events,
            'hasStories' => $hasStories,
            'posts' => $posts,
            'tab' => $tab,
            'sort' => $sort,
            'canSeePosts' => $canSeePosts,
            'highlights' => $user->highlights()->with('stories')->get(),
            'mutual' => $me ? $user->mutualFollowersCount($me) : 0,
            'visitorCount' => $me && $me->id === $user->id ? ProfileView::countFor($user) : 0,
        ]);
    }

    /** Who came by my profile. Only I can see my own visitors. */
    public function visitors(Request $request, User $user): View
    {
        abort_unless($request->user()->id === $user->id, 403);

        return view('profile.visitors', [
            'profileUser' => $user,
            'visits' => ProfileView::recentFor($user),
        ]);
    }

    public function followers(User $user): View
    {
        // A private account's people are not a public list.
        abort_unless($user->visibleTo(auth()->user()), 403);

        return view('profile.users', [
            'profileUser' => $user,
            'users' => $user->followers()->paginate(20),
            'title' => 'المتابِعون',
        ]);
    }

    public function following(User $user): View
    {
        abort_unless($user->visibleTo(auth()->user()), 403);

        return view('profile.users', [
            'profileUser' => $user,
            'users' => $user->following()->paginate(20),
            'title' => 'بيتابع',
        ]);
    }

    public function edit(Request $request): View
    {
        return view('profile.edit', ['user' => $request->user()]);
    }

    /** Avatar only: the edit page uploads it as soon as it is picked. */
    public function avatar(Request $request, ProfileService $profiles): JsonResponse
    {
        $request->validate(['avatar' => ['required', 'image', 'mimes:jpg,jpeg,png,gif,webp', 'max:12288']]);

        $user = $profiles->updateAvatar($request->user(), $request->file('avatar'));

        return response()->json([
            'url' => $user->avatarUrl(),
            'thumb' => \App\Services\MediaService::thumbUrlFor($user->avatar),
            'message' => __('اتغيرت صورتك ✅'),
        ]);
    }

    /** Cover photo only, uploaded as soon as it is picked. */
    public function cover(Request $request, ProfileService $profiles): JsonResponse
    {
        $request->validate(['cover' => ['required', 'image', 'mimes:jpg,jpeg,png,gif,webp', 'max:12288']]);

        $user = $profiles->updateCover($request->user(), $request->file('cover'));

        return response()->json([
            'url' => $user->coverUrl(),
            'message' => __('اتغير الغلاف ✅'),
        ]);
    }

    public function removeAvatar(Request $request, ProfileService $profiles): JsonResponse
    {
        $user = $profiles->removeAvatar($request->user());

        return response()->json(['url' => $user->avatarUrl(), 'message' => __('اتشالت صورتك ✅')]);
    }

    public function removeCover(Request $request, ProfileService $profiles): JsonResponse
    {
        $profiles->removeCover($request->user());

        return response()->json(['url' => null, 'message' => __('اتشال الغلاف ✅')]);
    }

    public function update(UpdateProfileRequest $request, ProfileService $profiles): RedirectResponse
    {
        $user = $profiles->update($request->user(), UpdateProfileData::fromRequest($request));

        return redirect()->route('profile.show', $user)->with('status', __('البروفايل اتحدّث ✅'));
    }
}
