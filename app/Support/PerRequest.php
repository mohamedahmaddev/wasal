<?php

namespace App\Support;

use Closure;

/**
 * A value computed once and reused for the rest of this request.
 *
 * The feed asks the same small questions once per card: did I block this
 * author, did I save this post, did I mute them. Each answer was a round trip
 * to a database that lives on another server, so a page of twenty cards paid
 * twenty times for the same three answers. The cache is tied to the request
 * object itself, so a second request (or the next job in a worker) starts
 * clean instead of reading yesterday's answer.
 */
final class PerRequest
{
    /** Tests turn this on to exercise the cache the way a web request uses it. */
    public static bool $allowInConsole = false;

    private static ?int $requestId = null;

    /** @var array<string, mixed> */
    private static array $values = [];

    public static function remember(string $key, Closure $compute): mixed
    {
        // Only a web request has a clear end to hang the answer on. A worker or
        // a command keeps its process, and a value read there must be the value
        // now, so those call the database every time.
        if (app()->runningInConsole() && ! self::$allowInConsole) {
            return $compute();
        }

        $id = spl_object_id(request());

        if (self::$requestId !== $id) {
            self::$requestId = $id;
            self::$values = [];
        }

        if (! array_key_exists($key, self::$values)) {
            self::$values[$key] = $compute();
        }

        return self::$values[$key];
    }

    public static function forget(string $key): void
    {
        unset(self::$values[$key]);
    }
}
