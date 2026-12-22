<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Run by the scheduler container (php artisan schedule:work), or on a plain
// server by cron: * * * * * cd /path/to/app && php artisan schedule:run

// Expired password-reset tokens are otherwise kept forever.
Schedule::command('auth:clear-resets')->daily();

// Failed queue jobs older than 30 days.
Schedule::command('queue:prune-failed --hours=720')->weekly();
