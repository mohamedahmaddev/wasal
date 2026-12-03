<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\InteractionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class FollowController extends Controller
{
    public function toggle(Request $request, User $user, InteractionService $interactions): RedirectResponse
    {
        $me = $request->user();

        abort_if($me->id === $user->id, 422, __('مينفعش تعمل فولو لنفسك 😅'));

        if ($me->hasBlocked($user) || $user->hasBlocked($me)) {
            return back()->with('status', __('مش متاح.'));
        }

        $interactions->toggleFollow($me, $user);

        return back();
    }
}
