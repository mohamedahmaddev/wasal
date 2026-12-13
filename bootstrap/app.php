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
        // The host sits behind a reverse proxy, so the forwarded client address
        // and scheme are needed. Host and Prefix are not: trusting them let a
        // caller rewrite every link and form action the site generated.
        $middleware->trustProxies(at: '*', headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO);

        $middleware->web(prepend: [
            \App\Http\Middleware\BlockBots::class,
        ]);

        // Reject a revoked browser identity before any route can authorize it.
        $middleware->prependToPriorityList(\Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests::class, \App\Http\Middleware\CheckBrowserSession::class);

        $middleware->web(append: [
            \App\Http\Middleware\CheckBrowserSession::class,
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
        $exceptions->dontFlash(['service_account', 'client_secret', 'token', 'cf-turnstile-response']);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api', 'api/*') || $request->expectsJson(),
        );

        // A profile link whose handle no longer exists is not the whole site
        // being broken: say the account is gone and offer a way back.
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\NotFoundHttpException $e, Request $request) {
            // A model that is not there arrives here already wrapped as a 404.
            $missing = $e->getPrevious() instanceof \Illuminate\Database\Eloquent\ModelNotFoundException;

            if ($missing && $request->is('@*') && ! $request->expectsJson()) {
                return response()->view('profile.missing', [
                    'handle' => ltrim((string) $request->path(), '@'),
                ], 404);
            }

            return null;
        });
    })->create();
