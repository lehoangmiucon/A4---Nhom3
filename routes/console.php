<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('auth:purge-expired-unverified')->hourly()->withoutOverlapping();
Schedule::command('tickets:review-emergency')->everyMinute()->withoutOverlapping(5);

Schedule::command('schedules:warn-delay')->everyFiveMinutes()->withoutOverlapping(5);
