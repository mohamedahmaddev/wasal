<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\ApiToken;
use App\Models\User;
use App\Services\AccountEraser;
use App\Services\AccountExport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Sign-in for the mobile app. The website's Turnstile widget cannot run in a native screen, so the
 * app gets the same server-side math challenge plus a honeypot, a minimum fill time, a one-time
 * challenge, a per-IP route throttle and a per-account lockout.
 */
class AuthController extends Controller
{
    public function challenge(): JsonResponse
    {
        $a = random_int(2, 9);
        $b = random_int(2, 9);
        $nonce = Str::random(24);

        return response()->json([
            'question' => "{$a} + {$b}",
            'challenge' => Crypt::encryptString(json_encode(['sum' => $a + $b, 'ts' => now()->timestamp, 'n' => $nonce])),
        ]);
    }

    /** Account creation from the app: same rules as the website, with the math challenge instead of Turnstile. */
    public function register(Request $request): JsonResponse
    {
        $request->merge(['username' => User::normalizeUsername((string) $request->input('username'))]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'min:3', 'max:30', 'alpha_dash', 'unique:users,username'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'max:255'],
            'challenge' => ['required', 'string', 'max:2000'],
            'captcha' => ['required', 'integer'],
            'device_name' => ['nullable', 'string', 'max:80'],
            'website' => ['nullable', 'string'],       // honeypot
        ]);

        abort_if(filled($data['website'] ?? null), 422, __('التحقق البشري فشل، جرب تاني.'));
        $this->checkChallenge($data['challenge'], (int) $data['captcha']);

        $user = User::create([
            'name' => $data['name'],
            'username' => $data['username'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
        ]);

        // The first account ever registered becomes the admin, exactly like the website.
        if (! User::where('is_admin', true)->exists()) {
            $user->forceFill(['is_admin' => true])->save();
        }

        \App\Support\WelcomeNewUser::send($user);

        [, $plain] = ApiToken::issue($user, $data['device_name'] ?? 'mobile');

        return response()->json(['token' => $plain, 'token_type' => 'Bearer', 'user' => new UserResource($user)], 201);
    }

    /**
     * The app has no mailer either, so a forgotten password becomes a request the
     * admin answers with a temporary password. The answer never says whether the
     * account exists.
     */
    public function passwordRequest(Request $request): JsonResponse
    {
        $data = $request->validate([
            'login' => ['required', 'string', 'max:255'],
            'website' => ['nullable', 'string'],       // honeypot
        ]);

        abort_if(filled($data['website'] ?? null), 422);

        $user = \App\Models\User::where('email', $data['login'])->orWhere('username', $data['login'])->first();

        if ($user) {
            \App\Models\PasswordResetRequest::create([
                'user_id' => $user->id,
                'identifier' => $user->username,
                'ip' => $request->ip(),
            ]);
        }

        return response()->json([
            'ok' => true,
            'message' => __('وصلنا طلبك. الإدارة هتعملك باسورد مؤقت وتبعتهولك.'),
        ]);
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'login' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
            'challenge' => ['required', 'string', 'max:2000'],
            'captcha' => ['required', 'integer'],
            'device_name' => ['nullable', 'string', 'max:80'],
            'website' => ['nullable', 'string'],       // honeypot
        ]);

        abort_if(filled($data['website'] ?? null), 422, __('التحقق البشري فشل، جرب تاني.'));

        $this->checkChallenge($data['challenge'], (int) $data['captcha']);

        // The account is the counter, so changing address does not buy more tries.
        $key = 'api-login:'.Str::lower($data['login']);
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return response()->json(['message' => __('محاولات كتير. جرّب بعد شوية.'), 'retry_after' => RateLimiter::availableIn($key)], 429);
        }

        $user = User::where('email', $data['login'])->orWhere('username', ltrim($data['login'], '@'))->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            RateLimiter::hit($key, 600);

            return response()->json(['message' => __('الإيميل أو الباسورد غلط.')], 422);
        }

        RateLimiter::clear($key);

        // A second step is on: the password was right, but no token yet. The
        // app gets a short-lived challenge it must trade in with a code, so the
        // second step cannot be skipped by using the phone instead of the site.
        if ($user->hasTwoFactor()) {
            $challenge = Str::random(40);

            Cache::put('api-2fa:'.hash('sha256', $challenge), [
                'user_id' => $user->id,
                'generation' => $user->browser_session_generation,
                'device' => $data['device_name'] ?? 'mobile',
            ], now()->addMinutes(5));

            return response()->json([
                'two_factor' => true,
                'challenge' => $challenge,
                'message' => __('اكتب كود تطبيق المصادقة، أو واحد من أكواد الاسترجاع.'),
            ]);
        }

        \App\Support\WelcomeNewUser::send($user);

        [, $plain] = ApiToken::issue($user, $data['device_name'] ?? 'mobile');

        return response()->json(['token' => $plain, 'token_type' => 'Bearer', 'user' => new UserResource($user)]);
    }

    /** Trade the challenge from a 2FA login plus a code for the real token. */
    public function twoFactor(Request $request): JsonResponse
    {
        $data = $request->validate([
            'challenge' => ['required', 'string', 'max:80'],
            'code' => ['required', 'string', 'max:20'],
        ]);

        $key = 'api-2fa:'.hash('sha256', $data['challenge']);
        $pending = Cache::get($key);

        if (! $pending) {
            return response()->json(['message' => __('الطلب ده انتهى. سجّل دخول تاني.')], 422);
        }

        $attempts = 'api-2fa-try:'.$pending['user_id'];

        if (RateLimiter::tooManyAttempts($attempts, 5)) {
            return response()->json(['message' => __('محاولات كتير. استنى ٥ دقايق وجرّب تاني.'), 'retry_after' => RateLimiter::availableIn($attempts)], 429);
        }

        $user = User::find($pending['user_id']);

        if (! $user || ! array_key_exists('generation', $pending) || $pending['generation'] !== $user->browser_session_generation) {
            Cache::forget($key);

            return response()->json(['message' => __('الطلب ده انتهى. سجّل دخول تاني.')], 422);
        }

        if (! $user->verifyTwoFactor($data['code'])) {
            RateLimiter::hit($attempts, 300);

            return response()->json(['message' => __('الكود مش صح. لو مش لاقي التطبيق، استخدم واحد من أكواد الاسترجاع.')], 422);
        }

        RateLimiter::clear($attempts);
        Cache::forget($key);

        \App\Support\WelcomeNewUser::send($user);

        [, $plain] = ApiToken::issue($user, $pending['device'] ?? 'mobile');

        return response()->json(['token' => $plain, 'token_type' => 'Bearer', 'user' => new UserResource($user)]);
    }

    public function me(Request $request): UserResource
    {
        return new UserResource($request->user()->loadCount(['posts', 'followers']));
    }

    public function logout(Request $request): JsonResponse
    {
        $request->attributes->get('api_token')?->delete();

        return response()->json(['ok' => true]);
    }

    /** Sign out of every device: all bearer tokens for this account go. */
    public function logoutEverywhere(Request $request): JsonResponse
    {
        \App\Models\ApiToken::where('user_id', $request->user()->id)->delete();

        return response()->json(['ok' => true]);
    }

    private function checkChallenge(string $encrypted, int $answer): void
    {
        try {
            $payload = json_decode(Crypt::decryptString($encrypted), true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable $e) {
            abort(422, __('التحقق البشري فشل، جرب تاني.'));
        }

        $age = now()->timestamp - (int) ($payload['ts'] ?? 0);
        $ok = $age >= 3 && $age <= 600
            && (int) ($payload['sum'] ?? -1) === $answer
            && Cache::add('api-challenge:'.($payload['n'] ?? ''), 1, 600);     // one use only

        abort_unless($ok, 422, __('التحقق البشري فشل، جرب تاني.'));
    }

    /**
     * Closing the account from the app. The password is asked for again so a
     * phone left unlocked cannot wipe someone's account.
     */
    public function destroyAccount(Request $request, AccountEraser $eraser): JsonResponse
    {
        $request->validate(['password' => ['required', 'current_password']], [
            'password.current_password' => __('الباسورد مش صح.'),
        ]);

        $eraser->erase($request->user());

        return response()->json(['message' => __('حسابك اتقفل، وكل حاجة كانت باسمك اتمسحت.')]);
    }

    /** Everything we hold about me, for the app to save or share. */
    public function exportData(Request $request, AccountExport $export): JsonResponse
    {
        return response()->json(['data' => $export->for($request->user())]);
    }
}
