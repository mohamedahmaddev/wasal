<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\HumanCheck;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    public function create(Request $request): View
    {
        return view('auth.login', HumanCheck::issue($request));
    }

    public function store(Request $request): RedirectResponse
    {
        HumanCheck::verify($request);

        $credentials = $request->validate([
            'login' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        $field = filter_var($credentials['login'], FILTER_VALIDATE_EMAIL) ? 'email' : 'username';

        // Counting the account, not the address: a guesser who changes address
        // for every try still gets only five tries at one account.
        $key = 'login:'.mb_strtolower($credentials['login']);

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                'login' => __('محاولات دخول كتير على الحساب ده. جرّب تاني بعد ربع ساعة.'),
            ]);
        }

        if (! Auth::validate([$field => $credentials['login'], 'password' => $credentials['password']])) {
            RateLimiter::hit($key, 900);

            throw ValidationException::withMessages([
                'login' => __('بيانات الدخول مش صحيحة.'),
            ]);
        }

        RateLimiter::clear($key);

        $user = \App\Models\User::where($field, $credentials['login'])->firstOrFail();

        // The same housekeeping Auth::attempt used to do for us: a hash made
        // with an older cost is quietly refreshed on a good sign-in.
        if (\Illuminate\Support\Facades\Hash::needsRehash($user->password)) {
            $user->forceFill(['password' => \Illuminate\Support\Facades\Hash::make($credentials['password'])])->save();
        }

        // The password was right, but a second step is on: nobody is signed in
        // yet. The session only remembers who is waiting, and the code decides.
        if ($user->hasTwoFactor()) {
            $request->session()->put([
                'two_factor.id' => $user->id,
                'two_factor.generation' => $user->browser_session_generation,
                'two_factor.expires' => now()->addMinutes(5)->timestamp,
                'two_factor.remember' => $request->boolean('remember'),
            ]);

            return redirect()->route('two-factor.challenge');
        }

        Auth::login($user, $request->boolean('remember'));

        $request->session()->regenerate();

        return redirect()->intended(route('feed'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
