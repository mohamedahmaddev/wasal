<?php

namespace App\Support;

use App\Models\Event;

/**
 * An event as a calendar file, so it lands in the phone's own calendar.
 *
 * Plain iCalendar (RFC 5545): every line is folded at 75 octets, and commas,
 * semicolons and newlines inside text are escaped, otherwise Google Calendar
 * and Samsung Calendar refuse the file.
 */
final class EventCalendar
{
    public static function for(Event $event, string $url): string
    {
        $start = $event->starts_at?->copy()->utc() ?? now()->utc();
        $end = $event->ends_at?->copy()->utc() ?? $start->copy()->addHours(2);
        $host = parse_url($url, PHP_URL_HOST) ?: 'wasal';

        $description = trim((string) $event->description);
        $description = $description === '' ? $url : $description."\n\n".$url;

        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Wasal//Events//AR',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'BEGIN:VEVENT',
            'UID:wasal-event-'.$event->id.'@'.$host,
            'DTSTAMP:'.now()->utc()->format('Ymd\THis\Z'),
            'DTSTART:'.$start->format('Ymd\THis\Z'),
            'DTEND:'.$end->format('Ymd\THis\Z'),
            'SUMMARY:'.self::text($event->title),
        ];

        if ($event->place) {
            $lines[] = 'LOCATION:'.self::text($event->place);
        }

        $lines[] = 'DESCRIPTION:'.self::text($description);
        $lines[] = 'URL:'.$url;
        $lines[] = 'END:VEVENT';
        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", array_map([self::class, 'fold'], $lines))."\r\n";
    }

    /** Escapes the characters the format treats as syntax. */
    private static function text(string $value): string
    {
        $value = str_replace(["\r\n", "\r"], "\n", $value);
        $value = str_replace(["\\", ';', ','], ['\\\\', '\;', '\,'], $value);

        return str_replace("\n", '\n', $value);
    }

    /** Folds a line longer than 75 octets, as the format requires. */
    private static function fold(string $line): string
    {
        if (strlen($line) <= 75) {
            return $line;
        }

        $out = '';
        $chunk = '';
        $limit = 75;

        foreach (preg_split('//u', $line, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $char) {
            if (strlen($chunk) + strlen($char) > $limit) {
                $out .= ($out === '' ? '' : "\r\n ").$chunk;
                $chunk = '';
                $limit = 74; // continuation lines start with a space
            }

            $chunk .= $char;
        }

        return $out === '' ? $chunk : $out."\r\n ".$chunk;
    }
}
