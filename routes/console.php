<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Each entry only queues one job per workspace; the work itself runs on the queues.
Schedule::command('tenants:run subscription')->hourly()->withoutOverlapping()->onOneServer();
Schedule::command('tenants:run automation')->everyTenMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('tenants:run recover')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('tenants:run scheduled-videos')->everyTenMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('tenants:run analytics')->dailyAt('09:00')->withoutOverlapping()->onOneServer();
Schedule::command('providers:check')->everyThirtyMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('horizon:snapshot')->everyFiveMinutes()->onOneServer();
Schedule::command('queue:prune-failed --hours=720')->daily()->onOneServer();
Schedule::command('auth:clear-resets')->daily()->onOneServer();
