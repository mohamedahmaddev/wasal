<?php

namespace App\Http\Controllers;

use App\Models\ApiToken;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SettingsController extends Controller
{
    /**
     * Changing the password while signed in. The admin hands out temporary
     * passwords, and until now there was nowhere to replace one.
     */
    /** Which kinds of activity should reach the bell. */
    public function updateNotifications(Request $request): RedirectResponse
    {
        $muted = collect(\App\Services\NotificationPrefs::GROUPS)
            ->keys()
            ->reject(fn (string $group) => $request->boolean("notify_{$group}"))
            ->values()
            ->all();

        \App\Services\NotificationPrefs::setMuted($request->user(), $muted);

        return back()->with('status', __('اتحفظت إعدادات الإشعارات.'));
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        if (! Hash::check($data['current_password'], $request->user()->password)) {
            throw ValidationException::withMessages([
                'current_password' => __('الباسورد الحالي مش مظبوط.'),
            ]);
        }

        $user = $request->user();
        $user->password = $data['password'];
        // A new password ends everything the old one was holding open: the other
        // browsers, the remembered devices, and every phone token.
        $user->remember_token = \Illuminate\Support\Str::random(60);
        $user->save();
        $user->revokeApiTokens();

        \Illuminate\Support\Facades\DB::table('sessions')
            ->where('user_id', $user->id)
            ->where('id', '!=', $request->session()->getId())
            ->delete();

        return back()->with('status', __('تم تغيير الباسورد.'));
    }

    /** Settings: blocked accounts, plus who sees your stories. */
    /**
     * A phone left in a taxi, or a laptop signed in at a friend's place: this
     * signs the account out of every app token and every browser session.
     */
    public function logoutEverywhere(Request $request): RedirectResponse
    {
        $me = $request->user();

        ApiToken::where('user_id', $me->id)->delete();

        if (config('session.driver') === 'database') {
            \App\Models\DatabaseSession::where('user_id', $me->id)->delete();
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', __('خرجت من كل الأجهزة.'));
    }

    public function index(Request $request): View
    {
        $me = $request->user();

        $blocked = $me->blockedUsers()->orderBy('name')->get();
        $mutedPeople = $me->mutedUsers()->orderBy('name')->get();
        $followers = $me->followers()->orderBy('name')->get();
        $closeIds = $me->closeFriends()->pluck('users.id')->all();
        $hiddenIds = $me->storyHidden()->pluck('users.id')->all();
        $mutedWords = $me->mutedWords()->orderBy('word')->get();
        $pendingCount = $me->followRequests()->whereNotIn('users.id', $me->blockedUserIds())->count();

        return view('settings.index', compact('blocked', 'mutedPeople', 'followers', 'closeIds', 'hiddenIds', 'mutedWords', 'pendingCount'));
    }

    /** Turning the private-account flag on or off. */
    public function updatePrivate(Request $request): RedirectResponse|JsonResponse
    {
        $data = $request->validate(['private' => ['required', 'boolean']]);
        $me = $request->user();

        $me->forceFill(['is_private' => (bool) $data['private']])->save();

        $message = $me->is_private
            ? __('حسابك بقى خاص، وأي حد جديد هيبعت طلب متابعة.')
            : __('حسابك بقى عام، وأي حد يقدر يتابعك على طول.');

        if ($request->wantsJson()) {
            return response()->json(['on' => (bool) $me->is_private, 'message' => $message]);
        }

        return back()->with('status', $message);
    }

    /** Everything we hold about me, as a file I can keep. */
    public function exportData(Request $request, \App\Services\AccountExport $export): \Symfony\Component\HttpFoundation\Response
    {
        $me = $request->user();
        $data = $export->for($me);

        return response()->json($data, 200, [
            'Content-Disposition' => 'attachment; filename="wasal-'.$me->username.'-'.now()->format('Y-m-d').'.json"',
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    }

    /**
     * Closing the account for good. The password is asked for again, and the
     * word has to be typed out, because nothing here can be undone.
     */
    public function destroyAccount(Request $request, \App\Services\AccountEraser $eraser): RedirectResponse
    {
        $request->validate([
            'password' => ['required', 'current_password'],
            'confirm' => ['required', 'in:حذف,delete,DELETE,Delete'],
        ], [
            'password.current_password' => __('الباسورد مش صح.'),
            'confirm.in' => __('اكتب كلمة «حذف» زي ما هي للتأكيد.'),
        ]);

        $eraser->erase($request->user());

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/')->with('status', __('حسابك اتقفل، وكل حاجة كانت باسمك اتمسحت.'));
    }

    /** Add or remove someone from the close-friends list. */
    /** Mute someone: their posts leave my feed and search, their profile still opens. */
    public function toggleMute(Request $request, User $user): JsonResponse|RedirectResponse
    {
        $me = $request->user();
        abort_if($me->id === $user->id, 422);

        $on = $me->hasMuted($user);
        $on ? $me->mutedUsers()->detach($user->id) : $me->mutedUsers()->attach($user->id);
        $me->forgetMutedUsers();

        if ($request->wantsJson()) {
            return response()->json(['muted' => ! $on]);
        }

        return back()->with('status', $on ? __('رجّعته تاني.') : __('بقى مكتوم: بوستاته مش هتظهر لك في الفيد ولا في البحث.'));
    }

    public function toggleCloseFriend(Request $request, User $user): JsonResponse
    {
        $me = $request->user();
        abort_if($me->id === $user->id, 422);

        $on = $me->closeFriends()->where('friend_id', $user->id)->exists();

        if ($on) {
            $me->closeFriends()->detach($user->id);
        } else {
            $me->closeFriends()->attach($user->id);
        }

        return response()->json(['on' => ! $on, 'message' => $on ? __('شيلته من المقربين.') : __('بقى في المقربين.')]);
    }

    /** Hide this account's stories from someone, or stop hiding them. */
    public function toggleStoryHidden(Request $request, User $user): JsonResponse
    {
        $me = $request->user();
        abort_if($me->id === $user->id, 422);

        $on = $me->storyHidden()->where('hidden_id', $user->id)->exists();

        if ($on) {
            $me->storyHidden()->detach($user->id);
        } else {
            $me->storyHidden()->attach($user->id);
        }

        return response()->json(['on' => ! $on, 'message' => $on ? __('بقى يشوف ستورياتك تاني.') : __('مش هيشوف ستورياتك.')]);
    }
}
