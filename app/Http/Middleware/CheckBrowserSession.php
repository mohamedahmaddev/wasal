<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class CheckBrowserSession
{
    public const KEY = 'wasal.browser_session_generation';

    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard('web');
        $user = $guard->user();

        // Existing sessions keep working until this specific account revokes
        // them. A fresh login stores the current generation before any page.
        if ($user && $request->session()->get(self::KEY) !== $user->browser_session_generation) {
            $guard->logoutCurrentDevice();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return $next($request);
    }
}
