<div class="pb-4">
    @php($display = \App\Services\Hr\AttendancePresentation::class)
    @php($stats = [
        'active_employees' => $activeCount,
        'checked_in' => $inCount,
        'checked_out' => $outCount,
        'no_check_in' => $noCheckIn,
        'incomplete' => $incompleteCount,
        'online' => $onlineCount,
        'offline' => $offlineCount,
        'sync_failures' => $failedCount,
    ])
    <div class="row g-3 mb-3">
        @foreach($stats as $label => $value)
            <div class="col-6 col-xl-3" wire:key="attendance-stat-{{ $label }}">
                <div class="card h-100">
                    <div class="card-body">
                        <div class="text-muted">{{ __('hr_attendance.'.$label) }}</div>
                        <div class="fs-3 fw-semibold">{{ number_format($value) }}</div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
    <p class="small text-muted">
        {{ __('hr_attendance.last_sync') }} · {{ $lastSync ? $display::localTime($lastSync->toDateTimeString()) : '—' }}
    </p>
    <section class="card">
        <div class="card-header"><h2 class="h5 mb-0">{{ __('hr_attendance.recent_events') }}</h2></div>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col">{{ __('hr_attendance.event_time') }}</th>
                        <th scope="col">{{ __('hr_attendance.employee') }}</th>
                        <th scope="col">{{ __('hr_attendance.device') }}</th>
                        <th scope="col">{{ __('hr_attendance.method') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($recentEvents as $event)
                        @php($employee = $mappings->get($event->device_id.':'.$event->external_employee_id)?->employee)
                        <tr wire:key="attendance-event-{{ $event->id }}">
                            <td>{{ $display::localTime($event->occurred_at->toDateTimeString()) }}</td>
                            <td>{{ $employee ? $display::employeeName($employee) : __('hr_attendance.unknown_employee') }}</td>
                            <td>{{ $event->device?->name ?? '—' }}</td>
                            <td>{{ __('hr_attendance.'.$event->method) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4">{{ __('hr_attendance.no_events') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
