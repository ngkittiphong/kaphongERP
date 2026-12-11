<?php

use App\Http\Controllers\Hr\AttendanceReportController;
use App\Http\Controllers\Hr\BranchAccessController;
use App\Http\Controllers\Hr\DeviceAttendanceController;
use App\Http\Controllers\Hr\DeviceController;
use App\Http\Controllers\Hr\DeviceOperationsController;
use App\Http\Controllers\Hr\DevicePeopleController;
use App\Http\Controllers\Hr\EmployeePhotoController;
use App\Http\Middleware\ForcePasswordChange;
use App\Http\Middleware\SetLocale;
use App\Livewire\Hr\AttendanceDashboard;
use App\Livewire\Hr\AttendanceRegister;
use App\Livewire\Hr\AttendanceReports;
use App\Livewire\Hr\EmployeeDetail;
use App\Livewire\Hr\EmployeeDirectory;
use App\Livewire\Hr\OrganizationDirectory;
use Illuminate\Support\Facades\Route;

Route::prefix('hr')->name('hr.')->middleware(['auth', ForcePasswordChange::class, SetLocale::class])->group(function () {
    Route::get('/', [AttendanceDashboard::class, '__invoke'])->middleware('can:hr.attendance.view')->name('dashboard');
    Route::get('/organization', [OrganizationDirectory::class, '__invoke'])
        ->middleware('can:hr.organization.view')->name('organization');
    Route::get('/employees', [EmployeeDirectory::class, '__invoke'])->middleware('can:hr.employees.view')->name('employees');
    Route::get('/employees/{employee}', [EmployeeDetail::class, '__invoke'])->whereNumber('employee')
        ->middleware('can:hr.employees.view')->name('employees.show');
    Route::get('/employees/{employee}/photo', [EmployeePhotoController::class, '__invoke'])->whereNumber('employee')
        ->middleware('can:hr.employees.view')->name('employees.photo');
    Route::get('/attendance', [AttendanceRegister::class, '__invoke'])->middleware('can:hr.attendance.view')->name('attendance.index');
    Route::get('/reports', [AttendanceReports::class, '__invoke'])->middleware('can:hr.reports.view')->name('reports.index');
    Route::get('/reports/export', [AttendanceReportController::class, 'export'])
        ->middleware(['can:hr.reports.view', 'can:hr.reports.export'])->name('reports.export');
    Route::get('/reports/print', [AttendanceReportController::class, 'print'])
        ->middleware('can:hr.reports.view')->name('reports.print');

    Route::get('/access', [BranchAccessController::class, 'index'])
        ->middleware('can:hr.access.manage')->name('access');
    Route::post('/access', [BranchAccessController::class, 'update'])
        ->middleware('can:hr.access.manage')->name('access.update');

    Route::prefix('devices')->controller(DeviceController::class)->group(function () {
        Route::get('/', 'index')->middleware('can:hr.devices.view')->name('devices');
        Route::get('/create', 'create')->middleware('can:hr.devices.manage')->name('devices.create');
        Route::post('/', 'store')->middleware('can:hr.devices.manage')->name('devices.store');
        Route::get('/{device}', 'show')->whereNumber('device')->middleware('can:hr.devices.view')->name('devices.show');
        Route::get('/{device}/edit', 'edit')->whereNumber('device')->middleware('can:hr.devices.manage')->name('devices.edit');
        Route::put('/{device}', 'update')->whereNumber('device')->middleware('can:hr.devices.manage')->name('devices.update');
        Route::put('/{device}/default-access', 'updateDefaultAccess')->whereNumber('device')
            ->middleware('can:hr.devices.manage')->name('devices.default-access');
        Route::delete('/{device}', 'destroy')->whereNumber('device')->middleware('can:hr.devices.manage')->name('devices.destroy');
        Route::post('/{device}/restore', 'restore')->whereNumber('device')->middleware('can:hr.devices.manage')->name('devices.restore');
        Route::post('/{device}/push-token', 'rotatePushToken')->whereNumber('device')
            ->middleware('can:hr.devices.manage')->name('devices.token');
    });

    Route::get('/devices/{device}/events', [DeviceAttendanceController::class, 'events'])
        ->whereNumber('device')->middleware('can:hr.attendance.view')->name('devices.events');
    Route::post('/devices/{device}/attendance-sync', [DeviceAttendanceController::class, 'sync'])
        ->whereNumber('device')->middleware('can:hr.devices.manage')->name('devices.attendance-sync');

    Route::prefix('devices/{device}')->where(['device' => '[0-9]+'])->middleware('can:hr.devices.manage')
        ->controller(DeviceOperationsController::class)->group(function () {
            Route::post('/probe', 'probe')->name('devices.probe');
            Route::get('/settings', 'settings')->name('devices.settings');
            Route::post('/clock', 'setTime')->name('devices.set-time');
            Route::post('/attendance-mode', 'setMode')->name('devices.set-mode');
            Route::post('/http-push', 'configurePush')->name('devices.configure-push');
            Route::delete('/http-push', 'restorePush')->name('devices.restore-push');
        });

    Route::prefix('devices/{device}/people')->where(['device' => '[0-9]+', 'mapping' => '[0-9]+'])
        ->controller(DevicePeopleController::class)->group(function () {
            Route::get('/', 'index')->middleware(['can:hr.devices.view', 'can:hr.employees.view'])->name('devices.people');
            Route::post('/sync', 'synchronize')->middleware('can:hr.employees.sync')->name('devices.people.sync');
            Route::post('/bulk', 'bulk')->middleware('can:hr.employees.sync')->name('devices.people.bulk');
            Route::post('/link', 'link')->middleware('can:hr.employees.sync')->name('devices.people.link');
            Route::post('/import', 'import')->middleware(['can:hr.employees.sync', 'can:hr.employees.manage'])
                ->name('devices.people.import');
            Route::get('/{mapping}/enrollment', 'enrollment')->middleware('can:hr.enrollment.manage')
                ->name('devices.people.enrollment');
            Route::post('/{mapping}/enrollment', 'enroll')->middleware('can:hr.enrollment.manage')
                ->name('devices.people.enroll');
        });
});
