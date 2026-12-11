<?php

namespace App\Support;

use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

/**
 * Site-wide switches the admin sets, kept in the settings table.
 *
 * A missing table is not an error: a deploy can land before its migration, and
 * a page must still render, so every read falls back to the default.
 */
class SiteSettings
{
    /** Members may decide for themselves whether a group or a page is open. */
    public const MEMBERS_CAN_OPEN_GROUPS = 'members_can_open_groups';

    /** @var array<string, string|null> */
    private static array $cache = [];

    public static function get(string $key, bool $default = true): bool
    {
        if (! array_key_exists($key, self::$cache)) {
            self::$cache[$key] = null;

            if (Schema::hasTable('settings')) {
                self::$cache[$key] = DB::table('settings')->where('key', $key)->value('value');
            }
        }

        $value = self::$cache[$key];

        return $value === null ? $default : $value === '1';
    }

    public static function put(string $key, bool $on): void
    {
        self::$cache[$key] = $on ? '1' : '0';

        if (! Schema::hasTable('settings')) {
            return;
        }

        DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $on ? '1' : '0', 'updated_at' => now(), 'created_at' => now()]);
    }

    /** Members decide the visibility of their own groups and pages. */
    public static function membersCanOpenGroups(): bool
    {
        return self::get(self::MEMBERS_CAN_OPEN_GROUPS, true);
    }

    /** Forgets what was read, for tests that change a switch mid-run. */
    public static function flush(): void
    {
        self::$cache = [];
    }
}
