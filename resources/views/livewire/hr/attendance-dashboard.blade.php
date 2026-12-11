<div class="hr-dashboard-page">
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
    <div class="row">
        @foreach($stats as $label => $value)
            <div class="col-xs-6 col-lg-3" wire:key="attendance-stat-{{ $label }}">
                <div class="panel panel-flat">
                    <div class="panel-body">
                        <div class="text-muted">{{ __('hr_attendance.'.$label) }}</div>
                        <div class="h2 text-semibold no-margin-top">{{ number_format($value) }}</div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
    <p class="text-muted">
        {{ __('hr_attendance.last_sync') }} · {{ $lastSync ? $display::localTime($lastSync->toDateTimeString()) : '—' }}
    </p>
    <section class="panel panel-flat">
        <div class="panel-heading"><h2 class="panel-title">{{ __('hr_attendance.recent_events') }}</h2></div>
        <div class="table-responsive">
            <div class="panel-body"><p class="text-muted">{{ __('hr_attendance.raw_event_notice') }}</p></div>
            <table class="table table-striped table-hover">
                <thead>
                    <tr>
                        <th scope="col">{{ __('hr_attendance.event_time') }}</th>
                        <th scope="col">{{ __('hr_attendance.employee') }}</th>
                        <th scope="col">{{ __('hr_attendance.device') }}</th>
                        <th scope="col">{{ __('hr_attendance.method') }}</th>
                        <th scope="col">{{ __('hr_attendance.source') }}</th>
                        <th scope="col">{{ __('hr_attendance.event_identity') }}</th>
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
                            <td>{{ __('hr-device.source_'.$event->source) }}</td>
                            <td><span class="label label-{{ $employee ? 'success' : 'warning' }}">{{ __('hr-device.'.($employee ? 'mapped' : 'unknown')) }}</span></td>
                        </tr>
                    @empty
                        <tr><td class="text-muted text-center" colspan="6">{{ __('hr_attendance.no_events') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
