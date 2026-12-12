<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * The second step at sign-in. The password has already been checked, but the
 * person is not signed in yet: the session only remembers who is waiting, and
 * that pointer is dropped the moment the code is right (or wrong too often).
 */
class TwoFactorChallengeController extends Controller
{
    public function show(Request $request): View|RedirectResponse
    {
        if (! $request->session()->has('two_factor.id')) {
            return redirect()->route('login');
        }

        return view('auth.two-factor');
    }

    public function store(Request $request): RedirectResponse
    {
        $id = $request->session()->get('two_factor.id');

        if (! $id) {
            return redirect()->route('login');
        }

        $user = User::find($id);

        if (! $user || ! $user->hasTwoFactor()
            || $request->session()->get('two_factor.generation') !== $user->browser_session_generation
            || (int) $request->session()->get('two_factor.expires') <= now()->timestamp) {
            $this->forget($request);

            return redirect()->route('login')->withErrors(['login' => __('الحساب ده مش محتاج كود دلوقتي. سجّل دخول تاني.')]);
        }

        $key = 'two-factor:'.$user->id;

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                'code' => __('محاولات كتير. استنى ٥ دقايق وجرّب تاني.'),
            ]);
        }

        $data = $request->validate(['code' => ['required', 'string', 'max:20']]);

        if (! $user->verifyTwoFactor($data['code'])) {
            RateLimiter::hit($key, 300);

            throw ValidationException::withMessages(['code' => __('الكود مش صح. لو مش لاقي التطبيق، استخدم واحد من أكواد الاسترجاع.')]);
        }

        RateLimiter::clear($key);

        $remember = (bool) $request->session()->pull('two_factor.remember', false);
        $this->forget($request);

        Auth::login($user, $remember);
        $request->session()->regenerate();

        return redirect()->intended(route('feed'));
    }

    /** "It is not me": drop the pending sign-in and go back to the password step. */
    public function cancel(Request $request): RedirectResponse
    {
        $this->forget($request);

        return redirect()->route('login');
    }

    private function forget(Request $request): void
    {
        $request->session()->forget(['two_factor.id', 'two_factor.remember', 'two_factor.generation', 'two_factor.expires']);
    }
}
