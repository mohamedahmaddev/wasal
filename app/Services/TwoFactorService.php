<?php

namespace App\Services;

use App\Models\User;
use App\Support\Totp;
use Illuminate\Support\Facades\Hash;

/**
 * Turning the second step on and off, and reading the codes people send.
 * Nothing here trusts a code without checking it, and a half-finished setup
 * never counts as protection: only a confirmed secret is enforced at sign-in.
 */
class TwoFactorService
{
    private const RECOVERY_CODES = 8;

    /**
     * Start a setup: a fresh secret is kept on the account but not yet enforced,
     * and the person has to prove their app shows the right six digits.
     */
    public function begin(User $user): string
    {
        $secret = Totp::secret();

        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        return $secret;
    }

    /** The QR code's contents: the app reads the secret out of this link. */
    public function provisioningUri(User $user): string
    {
        return Totp::provisioningUri((string) $user->two_factor_secret, $user->username.'@wasal');
    }

    /**
     * Prove the setup works. The recovery codes are made here and returned in
     * the clear once, because the server keeps only their hashes.
     *
     * @return array<int, string>
     */
    public function confirm(User $user, string $code): array
    {
        if (blank($user->two_factor_secret) || ! Totp::verify((string) $user->two_factor_secret, $code)) {
            // A validation error rather than a bare 422: the settings page shows
            // it under the field, and the app gets the same message as JSON.
            throw \Illuminate\Validation\ValidationException::withMessages([
                'code' => __('الكود مش صح. جرّب الكود اللي ظاهر في التطبيق دلوقتي.'),
            ]);
        }

        $codes = $this->freshCodes();

        $user->forceFill([
            'two_factor_recovery_codes' => array_map(fn (string $c) => Hash::make($c), $codes),
            'two_factor_confirmed_at' => now(),
        ])->save();

        return $codes;
    }

    /** New recovery codes, for someone who used or lost the old sheet. */
    public function regenerateRecoveryCodes(User $user): array
    {
        abort_unless($user->hasTwoFactor(), 403);

        $codes = $this->freshCodes();

        $user->forceFill([
            'two_factor_recovery_codes' => array_map(fn (string $c) => Hash::make($c), $codes),
        ])->save();

        return $codes;
    }

    public function disable(User $user): void
    {
        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();
    }

    /** @return array<int, string> */
    private function freshCodes(): array
    {
        $codes = [];

        for ($i = 0; $i < self::RECOVERY_CODES; $i++) {
            // Ten digits, grouped, so a code can be read off paper without a
            // squint: 1234-56789 style is easy to mistype, so use two blocks.
            $codes[] = substr((string) random_int(100000, 999999), 0, 6).substr((string) random_int(100000, 999999), 0, 4);
        }

        return $codes;
    }
}
