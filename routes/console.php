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

Schedule::command('tickets:purge-evidence --isolated')->timezone('Asia/Ho_Chi_Minh')
    ->dailyAt('02:15')->withoutOverlapping(120);

Schedule::call([App\Services\AiChatSessions::class, 'expire'])->name('ai-chat-expire')
    ->everyFiveMinutes()->withoutOverlapping(10);
Schedule::call([App\Services\AiChatSessions::class, 'purge'])->name('ai-chat-purge')
    ->timezone('Asia/Ho_Chi_Minh')->dailyAt('00:00')->withoutOverlapping(120);
