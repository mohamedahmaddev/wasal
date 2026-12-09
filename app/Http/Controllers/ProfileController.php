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
        $tab = in_array($tab, ['posts', 'media'], true) ? $tab : 'posts';

        // A private account keeps its posts for the people it approved.
        $canSeePosts = $me === null ? ! $user->is_private : $user->visibleTo($me);

        $posts = $user->posts()->with(['likes', 'comments.user', 'user', 'reposts', 'repostOf.user', 'repostOf.likes', 'repostOf.comments.user', 'repostOf.reposts'])
            ->when(! $canSeePosts, fn ($q) => $q->whereRaw('1 = 0'))
            ->when($tab === 'media', fn ($q) => $q->whereNotNull('image'))
            ->orderByRaw('pinned_at is null')->orderByDesc('pinned_at')->latest()->paginate($tab === 'media' ? 18 : 10);

        // Someone opened my profile: I get to see that they came by.
        if ($me && $me->id !== $user->id) {
            ProfileView::record($me, $user);
        }

        // A ring on the avatar when there is something to watch. Same rule as the
        // stories page: if it would not open for me, the profile does not advertise it.
        $hasStories = $me !== null && app(\App\Repositories\Contracts\StoryRepositoryInterface::class)
            ->activeFor($user)
            ->contains(fn ($story) => $me->canViewStory($story));

        return view('profile.show', [
            'profileUser' => $user->loadCount(['posts', 'followers', 'following']),
            'hasStories' => $hasStories,
            'posts' => $posts,
            'tab' => $tab,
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
