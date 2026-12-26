<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// A deploy must never leave the database behind the code. The deploy task on
// the host runs `migrate --force` itself, so this only catches a migration that
// somehow did not land with the code. Hourly is enough: every run boots the
// whole app and opens a connection to Postgres, and on a 0.25 CPU plan that
// boot is what the host measures.
Schedule::command('migrate --force --no-interaction')
    ->hourly()
    ->withoutOverlapping(10);

// Temporary, for the one-off admin reset the host cannot do by hand: it runs
// only while database/ops/admin-password.hash exists, and deletes it after use.
Schedule::command('wasal:ops-set-password')
    ->hourly()
    ->withoutOverlapping(5);
