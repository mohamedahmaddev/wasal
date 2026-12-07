<?php

namespace App\Services;

use App\Models\User;

/**
 * The four things that make a new account feel alive: a photo, a line about
 * themselves, a few people to follow and a first post. The home page shows them
 * as a checklist until they are done or the person hides it.
 */
class FirstStepsService
{
    private const FOLLOW_GOAL = 3;

    /** Steps with their state, for the website card and the app card alike. */
    public function for(User $user): array
    {
        $follows = $user->following()->count();
        $posted = $user->posts()->exists();

        $steps = [
            [
                'key' => 'photo',
                'label' => __('حط صورة شخصية'),
                'done' => filled($user->avatar),
                'url' => route('settings.index'),
                'icon' => 'camera',
                'hint' => null,
            ],
            [
                'key' => 'bio',
                'label' => __('اكتب نبذة عنك'),
                'done' => filled($user->bio),
                'url' => route('settings.index'),
                'icon' => 'edit',
                'hint' => null,
            ],
            [
                'key' => 'people',
                'label' => __('تابع ٣ ناس يعنولك'),
                'done' => $follows >= self::FOLLOW_GOAL,
                'url' => route('people'),
                'icon' => 'users',
                'hint' => __(':count من ٣', ['count' => min($follows, self::FOLLOW_GOAL)]),
            ],
            [
                'key' => 'post',
                'label' => __('انشر أول بوست'),
                'done' => $posted,
                'url' => route('feed').'#compose',
                'icon' => 'send',
                'hint' => null,
            ],
        ];

        $done = count(array_filter($steps, fn (array $step) => $step['done']));

        return [
            'hidden' => $user->first_steps_hidden_at !== null,
            'done' => $done,
            'total' => count($steps),
            'complete' => $done === count($steps),
            'steps' => $steps,
        ];
    }

    public function hide(User $user): void
    {
        $user->forceFill(['first_steps_hidden_at' => now()])->save();
    }

    public function restore(User $user): void
    {
        $user->forceFill(['first_steps_hidden_at' => null])->save();
    }
}
