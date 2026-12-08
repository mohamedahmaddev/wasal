<?php

namespace App\Http\Middleware;

use App\Services\EventReminders;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * The host has no cron and no queue worker, so the small due jobs run from a
 * normal page request, at most once every ten minutes, behind a lock.
 */
class RunDueWork
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('GET') && ! $request->is('api/*') && ! $request->is('up')) {
            if (Cache::add('due_work:tick', now()->toIso8601String(), now()->addMinutes(10))) {
                try {
                    app(EventReminders::class)->run();
                } catch (\Throwable $error) {
                    report($error);
                }
            }
        }

        return $next($request);
    }
}
