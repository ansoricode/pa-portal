<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('sipp:sync-schedules')
    ->hourly()
    ->when(fn () => filled(config('services.sipp_schedule.url')) && filled(config('services.sipp_schedule.token')));
