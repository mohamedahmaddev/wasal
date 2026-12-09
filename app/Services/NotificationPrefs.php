<?php

namespace App\Services;

use App\Models\User;

/**
 * The bell carries likes, comments and follows. Each of them can be turned off
 * without touching the others, on the website and in the app.
 */
class NotificationPrefs
{
    /** Group => the notification kinds it covers. */
    public const GROUPS = [
        'likes' => ['like', 'reaction'],
        'comments' => ['comment', 'reply'],
        'follows' => ['follow'],
        'events' => ['event'],
        'topics' => ['topic'],
    ];

    /** @return list<string> */
    public static function muted(User $user): array
    {
        $saved = (array) ($user->muted_notification_kinds ?? []);

        return array_values(array_intersect(array_keys(self::GROUPS), $saved));
    }

    /** @param  list<string>  $groups */
    public static function setMuted(User $user, array $groups): void
    {
        $user->forceFill([
            'muted_notification_kinds' => array_values(array_intersect(array_keys(self::GROUPS), $groups)),
        ])->save();
    }

    public static function isMuted(User $user, string $kind): bool
    {
        foreach (self::GROUPS as $group => $kinds) {
            if (in_array($kind, $kinds, true) && in_array($group, self::muted($user), true)) {
                return true;
            }
        }

        return false;
    }
}
