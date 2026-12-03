<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;

class SetLocale
{
    public function handle(Request $request, Closure $next)
    {
        $locale = $request->session()->get('locale');

        if (! in_array($locale, ['ar', 'en'], true)) {
            $locale = str_starts_with((string) $request->getPreferredLanguage(['ar', 'en']), 'ar') ? 'ar' : 'en';
        }

        App::setLocale($locale);

        return $next($request);
    }
}
