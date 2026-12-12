<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use App\Listeners\SendSocialNotification;
use App\View\Composers\LayoutComposer;
use Illuminate\Support\Facades\View;
use Illuminate\Auth\Notifications\ResetPassword;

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
        // Ids are numbers. Without this a link with a word where the number
        // should be, which every crawler eventually asks for, reached the
        // database and came back as a 500 instead of a plain 404.
        foreach (['post', 'comment', 'story', 'media', 'highlight', 'event', 'message'] as $id) {
            Route::pattern($id, '[0-9]+');
        }

        if (request()->header('X-Forwarded-Proto') === 'https') {
            URL::forceScheme('https');
        }

        // The live site keeps its database on a server of its own, so every
        // cache and session write was a network round trip and each page waited
        // on two of them. Cache and sessions live in local files on the host
        // instead. This sits here rather than in .env because the deploy job
        // only pulls code; it has nothing that writes environment values.
        if (! $this->app->runningUnitTests() && $this->app->environment('production')) {
            config([
                'cache.default' => 'file',
                'session.driver' => 'file',
            ]);
        }

        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Login::class, function ($event): void {
            if ($event->guard === 'web' && request()->hasSession()) {
                request()->session()->put(\App\Http\Middleware\CheckBrowserSession::KEY, $event->user->browser_session_generation);
            }
        });

        View::composer('layouts.app', LayoutComposer::class);

        // A new post or comment may name people with @username; the observer
        // rings their bells from one place, wherever the post was created.
        \App\Models\Post::observe(\App\Observers\MentionObserver::class);
        \App\Models\Comment::observe(\App\Observers\MentionObserver::class);

        // A photo goes when the thing it was uploaded for goes, so nothing is
        // left in the database with no row pointing at it.
        foreach ([
            \App\Models\Post::class,
            \App\Models\Message::class,
            \App\Models\Story::class,
            \App\Models\Comment::class,
            \App\Models\Group::class,
            \App\Models\Page::class,
        ] as $model) {
            $model::observe(\App\Observers\MediaCleanupObserver::class);
        }

        // SendSocialNotification is discovered automatically because it lives in
        // app/Listeners and type-hints these events on handle(). Registering it
        // here as well made every event run the listener twice, which is how the
        // bell ended up with two identical rows per like. Keep the registration
        // in one place: the discovery.

        // Arabic reset email. Laravel's default copy is English and reads like
        // a system message; this keeps the tone of the rest of wasal and names
        // the expiry in hours instead of minutes.
        ResetPassword::toMailUsing(function ($notifiable, string $token) {
            $locale = method_exists($notifiable, 'preferredLocale') ? $notifiable->preferredLocale() : app()->getLocale();
            $minutes = config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 60);
            $url = url(route('password.reset', [
                'token' => $token,
                'email' => $notifiable->getEmailForPasswordReset(),
            ], false));

            $ar = [
                'subject' => 'تعيين باسورد جديد لحسابك على وصال',
                'line1' => 'وصلنا طلب إنك تعيّن باسورد جديد لحسابك على وصال.',
                'action' => 'تعيين باسورد جديد',
                'line2' => 'اللينك ده صالح لمدة '.round($minutes / 60).' ساعة وبعدها لازم تطلب واحد جديد.',
                'line3' => 'لو مش إنت اللي طلبت ده، تجاهل الإيميل ده وباسوردك هيفضل زي ما هو.',
            ];
            $en = [
                'subject' => 'Set a new password for your wasal account',
                'line1' => 'We got a request to set a new password for your wasal account.',
                'action' => 'Set a new password',
                'line2' => 'This link works for '.round($minutes / 60).' hours. After that, request a new one.',
                'line3' => 'If you did not ask for this, ignore this email and your password stays the same.',
            ];
            $t = $locale === 'en' ? $en : $ar;

            return (new \Illuminate\Notifications\Messages\MailMessage)
                ->subject($t['subject'])
                ->greeting($locale === 'en' ? 'Hi '.$notifiable->name : 'أهلاً '.$notifiable->name)
                ->line($t['line1'])
                ->action($t['action'], $url)
                ->line($t['line2'])
                ->line($t['line3'])
                ->salutation($locale === 'en' ? 'wasal' : 'وصال');
        });

        // Named global limiter, separate from the route-fingerprint throttles.
        // A signed-in person is counted by their account: the address a caller
        // claims can be rewritten, the session behind it cannot.
        RateLimiter::for('global', function (Request $request) {
            $user = $request->user();

            return $user !== null
                ? Limit::perMinute(240)->by('u'.$user->getAuthIdentifier())
                : Limit::perMinute(120)->by($request->ip() ?? 'unknown');
        });
    }
}
