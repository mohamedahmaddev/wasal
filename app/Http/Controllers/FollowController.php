<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\InteractionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class FollowController extends Controller
{
    public function toggle(Request $request, User $user, InteractionService $interactions): RedirectResponse|JsonResponse
    {
        $me = $request->user();

        abort_if($me->id === $user->id, 422, __('مينفعش تعمل فولو لنفسك 😅'));

        if ($me->hasBlocked($user) || $user->hasBlocked($me)) {
            return back()->with('status', __('مش متاح.'));
        }

        $state = $interactions->toggleFollow($me, $user);

        if ($request->wantsJson()) {
            return response()->json([
                'following' => $state === 'following',
                'requested' => $state === 'requested',
                'state' => $state,
                'followers' => $user->followers()->count(),
            ]);
        }

        return back()->with('status', match ($state) {
            'requested' => __('طلب المتابعة اتبعت، مستني الموافقة.'),
            'following' => __('بقيت متابع.'),
            default => __('لغيت المتابعة.'),
        });
    }
}
