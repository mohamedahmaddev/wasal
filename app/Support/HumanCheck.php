<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

/**
 * Self-hosted anti-bot checks for public auth forms:
 * honeypot field, minimum fill time, and a session math challenge.
 */
class HumanCheck
{
    public static function issue(Request $request): array
    {
        $a = random_int(2, 9);
        $b = random_int(2, 9);
        $request->session()->put('human_check_answer', $a + $b);

        return [
            'formStarted' => time(),
            'captchaQuestion' => "{$a} + {$b}",
        ];
    }

    public static function verify(Request $request): void
    {
        // Honeypot: real users never see or fill this field.
        if ($request->filled('website')) {
            self::reject($request);
        }

        // Timing: a human needs a few seconds to fill the form.
        $started = (int) $request->input('form_started');
        $elapsed = time() - $started;
        if ($started <= 0 || $elapsed < 3 || $elapsed > 7200) {
            self::reject($request);
        }

        // Cloudflare Turnstile token, verified server-side.
        if (! self::turnstileOk($request)) {
            self::reject($request);
        }

        // Math challenge stored server-side in the session.
        $answer = $request->session()->pull('human_check_answer');
        if ($answer === null || (int) $request->input('captcha') !== (int) $answer) {
            self::reject($request);
        }
    }

    private static function turnstileOk(Request $request): bool
    {
        // Nothing to verify while only Cloudflare's test keys are configured.
        if (! config('services.turnstile.enabled')) {
            return true;
        }

        $secret = config('services.turnstile.secret_key');
        if (! $secret) {
            return true;
        }

        $token = (string) $request->input('cf-turnstile-response');
        if ($token === '') {
            return false;
        }

        try {
            $res = Http::asForm()->timeout(5)->post('https://challenges.cloudflare.com/turnstile/v0/siteverify', [
                'secret' => $secret,
                'response' => $token,
                'remoteip' => $request->ip(),
            ]);

            return (bool) $res->json('success');
        } catch (\Throwable $e) {
            // Fail closed: if the verifier is unreachable we do not let it through.
            return false;
        }
    }

    private static function reject(Request $request): never
    {
        // Fresh challenge for the retry.
        self::issue($request);

        throw ValidationException::withMessages([
            'captcha' => __('التحقق البشري فشل، جرب تاني.'),
        ]);
    }
}
