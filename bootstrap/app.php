<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        channels: __DIR__.'/../routes/channels.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');

        $middleware->web(prepend: [
            \App\Http\Middleware\BlockBots::class,
        ]);

        $middleware->web(append: [
            \App\Http\Middleware\TouchPresence::class,
            \App\Http\Middleware\SetLocale::class,
            \App\Http\Middleware\SecurityHeaders::class,
            \App\Http\Middleware\RunDueWork::class,
            \Illuminate\Routing\Middleware\ThrottleRequests::class.':global',
        ]);

        // SDP is whitespace-significant: Chrome rejects a session description
        // that lost its trailing CRLF. Laravel trims every string by default,
        // which silently shortened every offer and answer by two characters.
        $middleware->trimStrings(except: [
            'offer.sdp',
            'answer.sdp',
        ]);

        $middleware->alias([
            'admin' => \App\Http\Middleware\EnsureUserIsAdmin::class,
            'api.token' => \App\Http\Middleware\ApiTokenAuth::class,
            'media.access' => \App\Http\Middleware\MediaAccess::class,
            'json.poll' => \App\Http\Middleware\MarkJsonPoll::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api', 'api/*') || $request->expectsJson(),
        );
    })->create();
