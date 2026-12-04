<?php

namespace App\Http\Middleware;

use App\Models\ApiToken;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Uploads are not public links, but the phone app cannot send a session
 * cookie. A request gets in when it carries a valid signature (the app's
 * payloads are built with signed URLs), an ordinary signed-in session, or a
 * bearer token.
 */
class MediaAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->hasValidSignature()) {
            return $next($request);
        }

        if ($request->user()) {
            return $next($request);
        }

        $plain = (string) $request->bearerToken();
        $token = $plain !== '' ? ApiToken::findPlain($plain) : null;

        if ($token && $token->user) {
            Auth::setUser($token->user);
            $request->setUserResolver(fn () => $token->user);

            return $next($request);
        }

        abort(403);
    }
}
