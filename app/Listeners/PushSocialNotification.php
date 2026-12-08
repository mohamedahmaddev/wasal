<?php

namespace App\Listeners;

use App\Models\DeviceToken;
use App\Models\User;
use App\Notifications\SocialActivity;
use App\Services\FcmService;
use Illuminate\Notifications\Events\NotificationSent;

/**
 * Every bell entry also reaches the phones that account signed in on. Hanging
 * this on the notification itself (rather than on each caller) means a new
 * kind of activity cannot be forgotten: if it lands in the bell, it pushes.
 */
class PushSocialNotification
{
    public function __construct(private FcmService $fcm) {}

    public function handle(NotificationSent $event): void
    {
        $notification = $event->notification;

        if (! $notification instanceof SocialActivity || ! $event->notifiable instanceof User) {
            return;
        }

        if (! $this->fcm->configured()) {
            return;
        }

        $tokens = DeviceToken::where('user_id', $event->notifiable->id)->pluck('token');

        foreach ($tokens as $token) {
            try {
                $this->fcm->send($token, __('وصال'), $notification->message, ['url' => $notification->url]);
            } catch (\Throwable $error) {
                // A dead phone must never break the action that caused the bell.
                report($error);
            }
        }
    }
}
