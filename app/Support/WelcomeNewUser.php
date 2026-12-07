<?php

namespace App\Support;

use App\Models\User;
use App\Notifications\SocialActivity;

/**
 * A brand new account gets one note in the bell pointing at the two things that
 * make the site feel alive: a first post and a few people to follow.
 */
class WelcomeNewUser
{
    public static function send(User $user): void
    {
        $user->notify(new SocialActivity(
            message: __('أهلاً بيك في وصال 👋 اكتب أول بوست، وتابع كام واحد عشان الفيد يبقى مليان.'),
            url: route('feed', absolute: false),
            kind: 'welcome',
        ));
    }
}
