<?php

use App\Http\Controllers\Hr\AttendancePushController;
use Illuminate\Support\Facades\Route;

Route::post('/hr/device-events/{device}/{key?}', AttendancePushController::class)
    ->whereNumber('device')->where('key', '[A-Za-z0-9]{48}')
    ->middleware('throttle:180,1')->name('hr.device-events.push');
