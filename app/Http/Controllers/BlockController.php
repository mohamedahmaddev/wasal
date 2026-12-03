<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class BlockController extends Controller
{
    public function toggle(Request $request, User $user): RedirectResponse
    {
        $me = $request->user();
        abort_if($me->id === $user->id, 422);

        if ($me->hasBlocked($user)) {
            $me->blockedUsers()->detach($user->id);

            return back()->with('status', __('اتفك البلوك.'));
        }

        $me->blockedUsers()->attach($user->id);
        $me->following()->detach($user->id);
        $user->following()->detach($me->id);

        return back()->with('status', __('اتعمله بلوك.'));
    }
}
