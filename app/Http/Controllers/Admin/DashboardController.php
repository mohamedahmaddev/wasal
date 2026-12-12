<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Post;
use App\Models\Report;
use App\Models\User;
use App\Queries\AdminQueries;
use App\Services\PostService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(private AdminQueries $queries) {}

    public function index(): View
    {
        return view('admin.dashboard', [
            'stats' => $this->queries->stats(),
            'latestUsers' => $this->queries->latestUsers(),
            'resetRequests' => \App\Models\PasswordResetRequest::open(),
        ]);
    }

    public function users(Request $request): View
    {
        $q = (string) $request->query('q', '');

        return view('admin.users', ['users' => $this->queries->users($q), 'q' => trim($q)]);
    }

    /**
     * Hand a locked-out person a new password. The site has no mailer, so the
     * admin reads it here once and passes it on; it is never stored in clear.
     */
    public function issuePassword(Request $request, User $user): RedirectResponse
    {
        $plain = \Illuminate\Support\Str::password(12, symbols: false);

        $user->forceFill(['password' => \Illuminate\Support\Facades\Hash::make($plain)])->save();

        // Somebody asking for a temporary password has already lost the way in.
        // If a second step is on, it is the thing standing in the way now, so
        // it comes off with the new password: the admin just proved who this
        // is through the reset request. They set it up again once inside.
        $hadTwoFactor = $user->hasTwoFactor();
        if ($hadTwoFactor) {
            app(\App\Services\TwoFactorService::class)->disable($user);
            $user->forceFill(['remember_token' => \Illuminate\Support\Str::random(60)])->save();
            $user->revokeApiTokens();

            // A door like this must leave a mark: who opened it, for whom, when.
            \Illuminate\Support\Facades\Log::warning('admin cleared two-step verification', [
                'admin_id' => $request->user()?->id,
                'admin' => $request->user()?->username,
                'user_id' => $user->id,
                'username' => $user->username,
                'at' => now()->toIso8601String(),
            ]);

            // And the owner hears about it: a quiet reset of the second step is
            // exactly the kind of thing an attacker with panel access would do.
            $user->notify(new \App\Notifications\SocialActivity(
                message: __('الإدارة عملتلك باسورد مؤقت، وقفلت التحقق بخطوتين عشان تقدر تدخل. فعّله تاني من الإعدادات.'),
                url: route('settings.two-factor.show', absolute: false),
                // No kind: a security notice is never filtered out of the bell.
            ));
        }

        \App\Models\PasswordResetRequest::where('user_id', $user->id)->whereNull('handled_at')->update(['handled_at' => now()]);

        return back()
            ->with('temp_password', $plain)
            ->with('temp_user', $user->username)
            ->with('temp_two_factor_off', $hadTwoFactor);
    }

    /**
     * The switch Mohamed asked for: do members decide whether their group or
     * page opens to anyone, or is that the admin's call alone?
     */
    public function saveSettings(Request $request): RedirectResponse
    {
        \App\Support\SiteSettings::put(
            \App\Support\SiteSettings::MEMBERS_CAN_OPEN_GROUPS,
            $request->boolean('members_can_open_groups'),
        );

        // The Turnstile keys: the site key is public, the secret is not, so an
        // empty secret box keeps the one already saved instead of wiping it.
        $siteKey = trim((string) $request->input('turnstile_site_key', ''));
        $secret = trim((string) $request->input('turnstile_secret_key', ''));

        \App\Support\SiteSettings::putText(\App\Support\SiteSettings::TURNSTILE_SITE_KEY, $siteKey);
        if ($secret !== '') {
            \App\Support\SiteSettings::putText(\App\Support\SiteSettings::TURNSTILE_SECRET_KEY, $secret);
        }

        return back()->with('status', __('الإعداد اتحفظ.'));
    }

    public function toggleAdmin(Request $request, User $user): RedirectResponse
    {
        abort_if($user->id === $request->user()->id, 422, __('مينفعش تشيل أدمن نفسك.'));

        $user->forceFill(['is_admin' => ! $user->is_admin])->save();

        return back()->with('status', __('صلاحيات الأدمن اتحدثت.'));
    }

    public function destroyUser(Request $request, User $user): RedirectResponse
    {
        abort_if($user->id === $request->user()->id, 422, __('مينفعش تمسح حسابك من هنا.'));

        $user->delete();

        return back()->with('status', __('المستخدم اتمسح.'));
    }

    public function posts(): View
    {
        return view('admin.posts', ['posts' => $this->queries->posts()]);
    }

    public function destroyPost(Post $post, PostService $posts): RedirectResponse
    {
        $posts->delete($post);

        return back()->with('status', __('البوست اتمسح.'));
    }

    public function reports(): View
    {
        return view('admin.reports', ['reports' => $this->queries->reports()]);
    }

    public function reviewReport(Request $request, Report $report): RedirectResponse|JsonResponse
    {
        // The button toggles: a report marked by mistake goes back in the queue
        // instead of staying closed forever.
        $reviewed = $report->reviewed_at === null;

        $report->forceFill(['reviewed_at' => $reviewed ? now() : null])->save();

        if ($request->wantsJson()) {
            return response()->json([
                'reviewed' => $reviewed,
                'open' => Report::whereNull('reviewed_at')->count(),
            ]);
        }

        return back()->with('status', $reviewed ? __('البلاغ اتعلّم كمراجَع.') : __('البلاغ رجع لقائمة الانتظار.'));
    }
}
