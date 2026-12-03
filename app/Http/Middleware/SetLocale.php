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
            $locale = 'ar'; // Arabic is the default; users can switch to English
        }

        App::setLocale($locale);

        // Shared with every view so Blade never has to compute the direction itself.
        view()->share('isAr', $locale === 'ar');

        return $next($request);
    }
}
