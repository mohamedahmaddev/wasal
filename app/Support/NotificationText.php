<?php

namespace App\Support;

/**
 * Bell messages are written when the thing happens, but read later and maybe in
 * another language. Rows that carry the original template are translated again
 * for whoever is reading; older rows fall back to the words they were saved with.
 */
class NotificationText
{
    public static function for(array $data): string
    {
        $template = $data['template'] ?? null;

        if (! is_string($template) || $template === '') {
            return (string) ($data['message'] ?? '');
        }

        $vars = is_array($data['vars'] ?? null) ? $data['vars'] : [];

        return __($template, $vars);
    }
}
