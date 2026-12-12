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
        \App\Support\WelcomeNewUser::send($user);

        [, $plain] = ApiToken::issue($user, $data['device_name'] ?? 'mobile');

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
