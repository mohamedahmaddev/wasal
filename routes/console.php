<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// A deploy must never leave the database behind the code. The host runs
// `php artisan schedule:run` every minute, so the migration that came with a
// push lands on its own instead of waiting for someone to open a shell.
// `migrate` is idempotent: with nothing pending it does one query and exits.
Schedule::command('migrate --force --no-interaction')
    ->everyMinute()
    ->withoutOverlapping(10);
