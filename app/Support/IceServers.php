<?php

namespace App\Support;

/**
 * The STUN/TURN servers a browser or phone needs to find the other side and,
 * when a direct connection fails (both people behind strict networks), to relay
 * the media. Kept server-side so TURN credentials never ship in a page or an
 * app binary, and so switching provider is an env change, not a release.
 */
class IceServers
{
    /** @return array<int, array<string, mixed>> */
    public static function all(): array
    {
        $servers = [];

        $stun = self::list(config('services.ice.stun'));
        if ($stun !== []) {
            $servers[] = ['urls' => $stun];
        }

        $turn = self::list(config('services.ice.turn_urls'));
        if ($turn !== []) {
            $servers[] = array_filter([
                'urls' => $turn,
                'username' => config('services.ice.turn_username') ?: null,
                'credential' => config('services.ice.turn_credential') ?: null,
            ]);
        }

        return $servers;
    }

    /** @return string[] */
    private static function list(?string $raw): array
    {
        if (! $raw) {
            return [];
        }

        return array_values(array_filter(array_map('trim', explode(',', $raw))));
    }
}
