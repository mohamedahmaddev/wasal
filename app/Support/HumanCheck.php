<?php

namespace App\Support;

use Illuminate\Http\Request;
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

        // Math challenge stored server-side in the session.
        $answer = $request->session()->pull('human_check_answer');
        if ($answer === null || (int) $request->input('captcha') !== (int) $answer) {
            self::reject($request);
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
