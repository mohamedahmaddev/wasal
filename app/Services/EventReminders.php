<?php

namespace App\Services;

use App\Models\Event;
use App\Notifications\SocialActivity;

/**
 * Tells the people who said they are going that the event is tomorrow. It runs
 * from a request rather than a cron because the app is hosted on a plan with no
 * scheduler, and it marks each attendee so a reminder is never sent twice.
 */
class EventReminders
{
    /** @return int how many people were reminded */
    public function run(): int
    {
        $events = Event::query()
            ->where('starts_at', '>', now())
            ->where('starts_at', '<=', now()->addDay())
            ->with(['attendees' => fn ($query) => $query
                ->where('status', 'going')
                ->whereNull('reminded_at')
                ->with('user')])
            ->get();

        $sent = 0;

        foreach ($events as $event) {
            foreach ($event->attendees as $attendee) {
                $user = $attendee->user;

                if ($user === null) {
                    continue;
                }

                // Claim the reminder before sending it, so two requests racing
                // each other cannot both notify the same person.
                $claimed = \App\Models\EventAttendee::query()
                    ->whereKey($attendee->getKey())
                    ->whereNull('reminded_at')
                    ->update(['reminded_at' => now()]);

                if ($claimed === 0) {
                    continue;
                }

                $user->notify(new SocialActivity(
                    message: __('مناسبة :title بتبدأ بكره 🎉', ['title' => $event->title]),
                    url: route('events.show', $event, false),
                    kind: 'event',
                ));

                $sent++;
            }
        }

        return $sent;
    }
}
