<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use App\Events\CommentPosted;
use App\Events\PostLiked;
use App\Events\PostReposted;
use App\Events\UserFollowed;
use App\Listeners\SendSocialNotification;
use App\View\Composers\LayoutComposer;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if (request()->header('X-Forwarded-Proto') === 'https') {
            URL::forceScheme('https');
        }

        View::composer('layouts.app', LayoutComposer::class);

        foreach ([PostLiked::class, CommentPosted::class, PostReposted::class, UserFollowed::class] as $event) {
            Event::listen($event, SendSocialNotification::class);
        }

        // Named global limiter: keyed by IP so it never shares a counter
        // with the route-fingerprint throttles on individual routes.
        RateLimiter::for('global', function (Request $request) {
            return Limit::perMinute(120)->by($request->ip() ?? 'unknown');
        });
    }
}
