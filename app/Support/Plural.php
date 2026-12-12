<?php

namespace App\Support;

/**
 * Counting words in the two languages this site speaks.
 *
 * Laravel's trans_choice needs one message with a fixed number of forms per
 * language, and Arabic wants six while English wants two; a single string
 * cannot serve both. So the forms live here, in plain __() strings, and the
 * right one is picked from the number: Arabic says عضوين for two, أعضاء for
 * three to ten, and عضو again from eleven up, exactly as the language does.
 */
final class Plural
{
    public static function members(int $count): string
    {
        return match (true) {
            $count <= 0 => __('مفيش أعضاء'),
            $count === 1 => __('عضو واحد'),
            $count === 2 => __('عضوين'),
            $count <= 10 => __(':count أعضاء', ['count' => $count]),
            default => __(':count عضو', ['count' => $count]),
        };
    }

    public static function votes(int $count): string
    {
        return match (true) {
            $count <= 0 => __('مفيش أصوات'),
            $count === 1 => __('صوت واحد'),
            $count === 2 => __('صوتين'),
            $count <= 10 => __(':count أصوات', ['count' => $count]),
            default => __(':count صوت', ['count' => $count]),
        };
    }
}
