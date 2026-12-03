<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateProfileRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function show(Request $request, User $user): View
    {
        $me = $request->user();

        if ($me->id !== $user->id && ($me->hasBlocked($user) || $user->hasBlocked($me))) {
            return view('profile.blocked', ['profileUser' => $user, 'iBlocked' => $me->hasBlocked($user)]);
        }

        $posts = $user->posts()->with(['likes', 'comments.user', 'user', 'reposts', 'repostOf.user', 'repostOf.likes', 'repostOf.comments.user', 'repostOf.reposts'])->latest()->paginate(10);

        return view('profile.show', [
            'profileUser' => $user->loadCount(['posts', 'followers', 'following']),
            'posts' => $posts,
        ]);
    }

    public function followers(User $user): View
    {
        return view('profile.users', [
            'profileUser' => $user,
            'users' => $user->followers()->paginate(20),
            'title' => 'المتابِعون',
        ]);
    }

    public function following(User $user): View
    {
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

    public function update(UpdateProfileRequest $request): RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validated();

        if ($request->hasFile('avatar')) {
            if ($user->avatar) {
                Storage::disk('public')->delete($user->avatar);
            }
            $validated['avatar'] = $request->file('avatar')->store('avatars', 'public');
        } else {
            unset($validated['avatar']);
        }

        if (empty($validated['password'])) {
            unset($validated['password']);
        } else {
            $validated['password'] = Hash::make($validated['password']);
        }

        $user->update($validated);

        return redirect()->route('profile.show', $user)->with('status', __('البروفايل اتحدّث ✅'));
    }
}
