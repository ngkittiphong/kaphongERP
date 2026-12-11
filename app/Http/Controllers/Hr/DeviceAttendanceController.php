<?php

namespace App\Http\Controllers\Hr;

use App\Models\Hr\AttendanceEvent;
use App\Models\Hr\Device;
use App\Services\Hr\AttendancePuller;
use App\Services\Hr\HrAudit;
use App\Services\Hr\HrScope;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Throwable;

class DeviceAttendanceController
{
    public function events(Request $request, int $device, HrScope $scope): View
    {
        $record = $scope->forBranches(Device::query(), $request->user())->findOrFail($device);
        $unknown = $request->boolean('unknown');
        $events = $scope->forBranches(AttendanceEvent::query(), $request->user(), 'hr_attendance_events.branch_id')
            ->leftJoin('hr_device_employees as mapping', function ($join) {
                $join->on('mapping.device_id', '=', 'hr_attendance_events.device_id')
                    ->on('mapping.external_employee_id', '=', 'hr_attendance_events.external_employee_id');
            })
            ->where('hr_attendance_events.device_id', $record->id)
            ->when($unknown, fn ($query) => $query->whereNull('mapping.id'))
            ->orderByDesc('occurred_at')->orderByDesc('hr_attendance_events.id')
            ->select('hr_attendance_events.*', 'mapping.id as mapping_id')
            ->paginate(25)->withQueryString();

        return view('hr.devices.events', ['device' => $record, 'events' => $events, 'unknown' => $unknown]);
    }

    public function sync(Request $request, int $device, HrScope $scope, AttendancePuller $puller, HrAudit $audit): RedirectResponse
    {
        $record = $scope->forBranches(Device::query(), $request->user())->findOrFail($device);
        $dates = $request->validate([
            'from' => ['nullable', 'required_with:to', 'date_format:Y-m-d'],
            'to' => ['nullable', 'required_with:from', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $from = $to = null;
        if (isset($dates['from'], $dates['to'])) {
            $from = CarbonImmutable::parse($dates['from'], $record->timezone)->startOfDay();
            $to = CarbonImmutable::parse($dates['to'], $record->timezone)->endOfDay();
            if ($to->gt($from->addDays(7))) {
                throw ValidationException::withMessages(['to' => __('hr-device.history_range')]);
            }
        }

        try {
            $result = $puller->run($record, $request->user(), $from, $to);
        } catch (Throwable) {
            return back()->withErrors(['device' => __('hr-device.operation_failed')]);
        }

        if ($result === null) {
            return back()->withErrors(['device' => __('hr-device.sync_busy')]);
        }

        $audit->write($request->user(), $from === null ? 'device.attendance_pull' : 'device.attendance_reconcile',
            'device', $record->id, $record->company_id, $record->branch_id, $result);

        return back()->with('hr_status', __('hr-device.sync_complete', $result));
    }
}
