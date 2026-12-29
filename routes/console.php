<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('seo:audit --scheduled')
    ->dailyAt('03:00')
    ->withoutOverlapping(10)
    ->when(fn (): bool => (bool) config('seo.audit.enabled', false));

// Shared hosting has no permanent queue worker, so the scheduler empties the queue.
Schedule::command('queue:work --stop-when-empty --max-time=50 --tries=3')
    ->everyMinute()
    ->withoutOverlapping(10)
    ->runInBackground()
    ->when(fn (): bool => config('queue.default') === 'database');
