<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Services\TwoFactorService;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

/**
 * Everything the website's settings page offers, for the app: privacy levels,
 * blocked accounts, close friends and the story hide list.
 */
class SettingsController extends Controller
{
    /** Same rule as the website: the old password has to be right first. */
    public function updatePassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        if (! Hash::check($data['current_password'], $request->user()->password)) {
            return response()->json(['message' => __('الباسورد الحالي مش مظبوط.')], 422);
        }

        $me = $request->user();
        $me->password = $data['password'];
        $me->save();

        // The phone that changed it stays signed in; every other token dies.
        $me->revokeApiTokens($request->attributes->get('api_token')?->id);

        return response()->json(['ok' => true]);
    }

    public function show(Request $request): JsonResponse
    {
        $me = $request->user();

        $closeIds = $me->closeFriends()->pluck('users.id')->all();
        $mutedIds = $me->mutedUserIds()->all();
        $hiddenIds = $me->storyHidden()->pluck('users.id')->all();

        $followers = $me->followers()->orderBy('name')->get()->map(
            fn (User $user) => (new UserResource($user))->resolve() + [
                'close' => in_array($user->id, $closeIds, true),
                'muted' => in_array($user->id, $mutedIds, true),
                'hidden' => in_array($user->id, $hiddenIds, true),
            ]
        )->values();

        $blocked = $me->blockedUsers()->orderBy('name')->get()
            ->map(fn (User $user) => (new UserResource($user))->resolve())->values();

        $muted = $me->mutedUsers()->orderBy('name')->get()
            ->map(fn (User $user) => (new UserResource($user))->resolve())->values();

        return response()->json(['data' => [
            'story_privacy' => $me->story_privacy ?: 'everyone',
            'is_private' => (bool) $me->is_private,
            'message_privacy' => $me->message_privacy ?: 'everyone',
            'presence_privacy' => $me->presence_privacy ?: 'everyone',
            'blocked' => $blocked,
            'muted' => $muted,
            'followers' => $followers,
            'two_factor' => $me->hasTwoFactor(),
        ]]);
    }

    public function update(Request $request): JsonResponse
    {
        $me = $request->user();

        $data = $request->validate([
            'story_privacy' => ['sometimes', Rule::in(['everyone', 'followers'])],
            'is_private' => ['sometimes', 'boolean'],
            'message_privacy' => ['sometimes', Rule::in(['everyone', 'followers', 'off'])],
            'presence_privacy' => ['sometimes', Rule::in(['everyone', 'followers', 'nobody'])],
        ]);

        $me->forceFill($data)->save();

        return response()->json(['data' => [
            'story_privacy' => $me->story_privacy,
            'message_privacy' => $me->message_privacy,
            'presence_privacy' => $me->presence_privacy,
            'is_private' => (bool) $me->is_private,
        ]]);
    }

    /** The people I muted, so the app can show them and let one back in. */
    public function muted(Request $request): JsonResponse
    {
        $rows = $request->user()->mutedUsers()->orderBy('name')->get()
            ->map(fn (User $user) => (new UserResource($user))->resolve())->values();

        return response()->json(['data' => $rows]);
    }

    /** Mute or unmute: posts leave the feed, the profile stays reachable. */
    public function toggleMute(Request $request, User $user): JsonResponse
    {
        $me = $request->user();
        abort_if($me->id === $user->id, 422);

        $on = $me->hasMuted($user);
        $on ? $me->mutedUsers()->detach($user->id) : $me->mutedUsers()->attach($user->id);
        $me->forgetMutedUsers();

        return response()->json([
            'muted' => ! $on,
            'message' => $on ? __('رجّعته تاني.') : __('بقى مكتوم.'),
        ]);
    }

    public function toggleClose(Request $request, User $user): JsonResponse
    {
        $me = $request->user();
        abort_if($me->id === $user->id, 422);

        $on = $me->closeFriends()->where('friend_id', $user->id)->exists();

        $on ? $me->closeFriends()->detach($user->id) : $me->closeFriends()->attach($user->id);

        return response()->json([
            'on' => ! $on,
            'message' => $on ? __('شيلته من المقربين.') : __('بقى في المقربين.'),
        ]);
    }

    public function toggleHidden(Request $request, User $user): JsonResponse
    {
        $me = $request->user();
        abort_if($me->id === $user->id, 422);

        $on = $me->storyHidden()->where('hidden_id', $user->id)->exists();

        $on ? $me->storyHidden()->detach($user->id) : $me->storyHidden()->attach($user->id);

        return response()->json([
            'on' => ! $on,
            'message' => $on ? __('بقى يشوف ستورياتك تاني.') : __('مش هيشوف ستورياتك.'),
        ]);
    }

    /** Block or unblock, with the same side effects as the website. */
    /** The people I blocked, so the app can show them and let one back in. */
    public function blocked(Request $request): JsonResponse
    {
        $rows = $request->user()->blockedUsers()->orderBy('name')->get();

        return response()->json(['data' => UserResource::collection($rows)]);
    }

    public function toggleBlock(Request $request, User $user): JsonResponse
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

        return response()->json(['blocked' => $blocked, 'message' => $message]);
    }

    /** The app's welcome screen finished, so the web one stays out of the way. */
    /**
     * The second step, from the phone: hand back the secret and the otpauth
     * link, the app draws its own QR. Nothing is enforced until a code proves
     * the app has the secret.
     */
    public function enableTwoFactor(Request $request, TwoFactorService $twoFactor): JsonResponse
    {
        $me = $request->user();

        if ($me->hasTwoFactor()) {
            return response()->json(['message' => __('التحقق بخطوتين شغال بالفعل.')], 422);
        }

        $secret = $twoFactor->begin($me);

        return response()->json(['data' => [
            'secret' => $secret,
            'otpauth' => $twoFactor->provisioningUri($me->fresh()),
        ]]);
    }

    public function confirmTwoFactor(Request $request, TwoFactorService $twoFactor): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:20']]);

        $codes = $twoFactor->confirm($request->user(), $data['code']);

        return response()->json(['data' => ['two_factor' => true, 'recovery_codes' => $codes]]);
    }

    /** Off needs the password: a borrowed phone must not strip the second step. */
    public function disableTwoFactor(Request $request, TwoFactorService $twoFactor): JsonResponse
    {
        $data = $request->validate(['password' => ['required', 'string']]);

        $me = $request->user();

        if (! Hash::check($data['password'], $me->password)) {
            return response()->json(['message' => __('الباسورد مش مظبوط.')], 422);
        }

        if (! $me->hasTwoFactor()) {
            return response()->json(['message' => __('التحقق بخطوتين مش شغال أصلاً.')], 422);
        }

        $twoFactor->disable($me);

        // Everything the second step was protecting ends with it, except the
        // phone that asked: that one is holding the password right now.
        $me->forceFill(['remember_token' => \Illuminate\Support\Str::random(60)])->save();
        $me->revokeApiTokens();
        [, $plain] = \App\Models\ApiToken::issue($me, 'mobile');

        return response()->json(['data' => ['two_factor' => false], 'token' => $plain, 'token_type' => 'Bearer']);
    }

    public function regenerateRecoveryCodes(Request $request, TwoFactorService $twoFactor): JsonResponse
    {
        $data = $request->validate(['password' => ['required', 'string']]);

        if (! Hash::check($data['password'], $request->user()->password)) {
            return response()->json(['message' => __('الباسورد مش مظبوط.')], 422);
        }

        $codes = $twoFactor->regenerateRecoveryCodes($request->user());

        return response()->json(['data' => ['recovery_codes' => $codes]]);
    }

    public function completeOnboarding(Request $request): JsonResponse
    {
        $me = $request->user();

        if ($me->onboarded_at === null) {
            $me->forceFill(['onboarded_at' => now()])->save();
        }

        return response()->json(['data' => ['onboarded' => true]]);
    }

}
