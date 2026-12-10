<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * The host only runs `schedule:run`. If the migration is not on the schedule,
 * a deploy sits there with the code ahead of the database until a human
 * notices, which is exactly how the last two branches got stuck.
 */
class ScheduledMigrationsTest extends TestCase
{
    public function test_the_schedule_carries_the_migration(): void
    {
        $commands = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
            ->map(fn ($event) => (string) $event->command)
            ->implode("\n");

        $this->assertStringContainsString('migrate --force', $commands);
    }

    public function test_the_migration_runs_every_minute_without_overlapping(): void
    {
        $event = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
            ->first(fn ($event) => str_contains((string) $event->command, 'migrate --force'));

        $this->assertNotNull($event);
        $this->assertSame('* * * * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping);
    }
}
