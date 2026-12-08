<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Polling endpoints answer JSON; they are not pages the user opened.
 *
 * Laravel remembers the last GET as the "previous URL" and sends people back
 * there after a like, a comment or a language switch. A background poll that
 * lands there leaves the user staring at raw JSON, so these routes are marked
 * as background calls before the session writes that URL down.
 */
class MarkJsonPoll
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('GET')) {
            $request->headers->set('X-Requested-With', 'XMLHttpRequest');
        }

        return $next($request);
    }
}
