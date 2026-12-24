<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('finance:post-recurring')->dailyAt('06:00');
Schedule::command('sitemap:generate')->dailyAt('00:00');

// Lets the admin system-health page know whether the scheduler is running.
Schedule::call(fn () => Cache::put('scheduler:heartbeat', now(), 300))
    ->everyMinute()
    ->name('scheduler-heartbeat');
