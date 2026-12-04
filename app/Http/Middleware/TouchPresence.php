<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Marks the signed-in person as seen, at most once a minute.
 *
 * A query-builder update is used on purpose: it must not bump updated_at or
 * fire model events for what is really just a heartbeat.
 */
class TouchPresence
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null) {
            $last = $user->last_seen_at;

            if ($last === null || $last->lt(now()->subMinute())) {
                DB::table('users')->where('id', $user->id)->update(['last_seen_at' => now()]);
            }
        }

        return $next($request);
    }
}
