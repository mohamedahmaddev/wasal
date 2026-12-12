<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class BlockController extends Controller
{
    /** Block or unblock. Answers JSON for the in-place buttons, a redirect otherwise. */
    public function toggle(Request $request, User $user): RedirectResponse|JsonResponse
    {
        $me = $request->user();
        abort_if($me->id === $user->id, 422);

        if ($me->hasBlocked($user)) {
            $me->blockedUsers()->detach($user->id);
            $me->forgetBlockedUsers();
            // The other side's "who blocked me" list was read earlier in this
            // request on some screens, and it is wrong now.
            $user->forgetBlockedMe();
            $blocked = false;
            $message = __('اتفك البلوك.');
        } else {
            $me->blockedUsers()->attach($user->id);
            $me->forgetBlockedUsers();
            $user->forgetBlockedMe();
            $me->following()->detach($user->id);
            $user->following()->detach($me->id);
            $blocked = true;
            $message = __('اتعمله بلوك.');
        }

        if ($request->expectsJson()) {
            return response()->json(['blocked' => $blocked, 'message' => $message]);
        }

        return back()->with('status', $message);
    }
}
