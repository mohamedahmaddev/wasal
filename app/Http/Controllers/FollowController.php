<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Notifications\SocialActivity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class FollowController extends Controller
{
    public function toggle(Request $request, User $user): RedirectResponse
    {
        $me = $request->user();

        abort_if($me->id === $user->id, 422, __('مينفعش تعمل فولو لنفسك 😅'));

        if ($me->hasBlocked($user) || $user->hasBlocked($me)) {
            return back()->with('status', __('مش متاح.'));
        }

        if ($me->isFollowing($user)) {
            $me->following()->detach($user->id);
        } else {
            $me->following()->attach($user->id);

            $user->notify(new SocialActivity(
                message: __(':name بدأ يتابعك ✨', ['name' => $me->name]),
                url: route('profile.show', $me),
            ));
        }

        return back();
    }
}
