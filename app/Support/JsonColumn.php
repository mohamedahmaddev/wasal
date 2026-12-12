<?php

namespace App\Support;

/**
 * How this database hands back one field of a json column, as text.
 *
 * One place, because the two callers that read notification data (the bell's
 * filters and the test-account tool) must agree: Postgres returns text, and
 * comparing that text to a number is an error there rather than a mismatch.
 */
final class JsonColumn
{
    public static function path(object $query, string $key): string
    {
        return match ($query->getConnection()->getDriverName()) {
            'sqlite' => "CAST(json_extract(data, '$.$key') AS TEXT)",
            'pgsql' => "(data::json->>'$key')",
            default => "json_unquote(json_extract(data, '$.$key'))",
        };
    }
}
