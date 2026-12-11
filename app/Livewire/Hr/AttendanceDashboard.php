<?php

namespace App\Livewire\Hr;

use App\Models\Hr\DeviceEmployee;
use App\Services\Hr\AttendanceQueries;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

class AttendanceDashboard extends Component
{
    public function render(AttendanceQueries $queries)
    {
        Gate::authorize('hr.attendance.view');
        $user = auth()->user();
        $today = CarbonImmutable::now(config('hr.timezone', 'Asia/Bangkok'))->startOfDay();
        $from = $today->utc()->toDateTimeString();
        $to = $today->addDay()->utc()->toDateTimeString();
        $days = $queries->days($user);
        $activeEmployees = $queries->employees($user)->withoutTrashed()->active();

        $todayCheckIns = (clone $days)->where('check_in_at', '>=', $from)->where('check_in_at', '<', $to);
        $todayCheckOuts = (clone $days)->where('check_out_at', '>=', $from)->where('check_out_at', '<', $to);

        $devices = $queries->devices($user)->withoutTrashed()
            ->get(['id', 'active', 'last_seen_at', 'last_synced_at', 'last_sync_status']);
        $recentEvents = $queries->recentEvents($user)->with([
            'device' => fn ($scoped) => $scoped->select('id', 'name')->whereIn('hr_devices.id', $queries->devices($user)->select('hr_devices.id')),
        ])
            ->orderByDesc('occurred_at')->orderByDesc('id')->limit(15)->get();
        $mappings = DeviceEmployee::query()->with('employee')
            ->whereIn('device_id', $recentEvents->pluck('device_id'))
            ->whereIn('external_employee_id', $recentEvents->pluck('external_employee_id'))
            ->whereIn('employee_id', $queries->employees($user)->select('hr_employees.id'))
            ->get()->keyBy(fn (DeviceEmployee $mapping): string => $mapping->device_id.':'.$mapping->external_employee_id);

        return view('livewire.hr.attendance-dashboard', [
            'activeCount' => (clone $activeEmployees)->count(),
            'inCount' => (clone $todayCheckIns)->distinct()->count('employee_id'),
            'outCount' => $todayCheckOuts->distinct()->count('employee_id'),
            'noCheckIn' => $activeEmployees->whereNotIn('hr_employees.id', $todayCheckIns->select('employee_id'))->count(),
            'incompleteCount' => $days->where('work_date', $today->toDateString())->where('status', '!=', 'complete')->count(),
            'onlineCount' => $devices->filter(fn ($device): bool => (bool) $device->online())->count(),
            'offlineCount' => $devices->filter(fn ($device): bool => $device->active && ! $device->online())->count(),
            'failedCount' => $devices->whereIn('last_sync_status', ['failed', 'partial'])->count(),
            'lastSync' => $devices->pluck('last_synced_at')->max(),
            'recentEvents' => $recentEvents,
            'mappings' => $mappings,
        ])->layout('components.hr-layout', ['title' => __('hr_attendance.dashboard')]);
    }
}
