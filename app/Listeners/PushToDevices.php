<?php

namespace App\Listeners;

use App\Events\NotificationCreated;
use App\Models\DeviceToken;
use App\Services\FcmService;

/**
 * The bell is only useful if it reaches the phone. Every bell entry also goes
 * out as a push to the phones that account signed in on.
 */
class PushToDevices
{
    public function __construct(private FcmService $fcm) {}

    public function handle(NotificationCreated $event): void
    {
        if (! $this->fcm->configured()) {
            return;
        }

        $tokens = DeviceToken::where('user_id', $event->userId)->pluck('token');

        foreach ($tokens as $token) {
            try {
                $this->fcm->send($token, __('وصال'), $event->message, ['url' => $event->url]);
            } catch (\Throwable $error) {
                // A dead phone must never break the action that caused the bell.
                report($error);
            }
        }
    }
}
