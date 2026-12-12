<?php

namespace App\Support;

/**
 * Cloudflare Turnstile, read where it is used.
 *
 * The keys can be typed in the admin dashboard (site settings), which is how
 * they reach the live site without a redeploy; the environment stays as the
 * fallback for a fresh install. Reading them here, not once at boot, means a
 * key saved in the dashboard applies to the very next page.
 */
final class Turnstile
{
    public static function siteKey(): string
    {
        $saved = SiteSettings::text(SiteSettings::TURNSTILE_SITE_KEY);

        return $saved !== '' ? $saved : (string) config('services.turnstile.site_key', '');
    }

    public static function secretKey(): string
    {
        $saved = SiteSettings::text(SiteSettings::TURNSTILE_SECRET_KEY);

        return $saved !== '' ? $saved : (string) config('services.turnstile.secret_key', '');
    }

    /**
     * On only with a real site key: Cloudflare's own test keys start with "1x"
     * and would let every bot through, so they never count as protection.
     */
    public static function enabled(): bool
    {
        $key = self::siteKey();

        return $key !== '' && ! str_starts_with($key, '1x');
    }
}
