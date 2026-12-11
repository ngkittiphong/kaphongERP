<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();

Schedule::command('hr:attendance:dispatch')->everyMinute()->withoutOverlapping(5)
    ->when(fn () => config('hr.sync_enabled'));
