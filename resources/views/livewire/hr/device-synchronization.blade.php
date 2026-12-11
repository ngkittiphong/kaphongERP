@use('App\Services\Hr\AttendancePresentation')

<div wire:poll.5s.visible>
    <section class="panel panel-flat">
        <div class="panel-heading"><h2 class="panel-title">{{ __('hr-device.sync_progress') }}</h2></div>
        <div class="panel-body" aria-live="polite">
            <dl class="dl-horizontal">
                <dt>{{ __('hr-device.status') }}</dt><dd>{{ __('hr-device.'.(!$device->active ? 'inactive' : ($device->online() ? 'online' : 'offline'))) }}</dd>
                <dt>{{ __('hr-device.last_contact') }}</dt><dd>{{ AttendancePresentation::localTime($device->getRawOriginal('last_seen_at'), timezone: $device->timezone) ?: '—' }}</dd>
                <dt>{{ __('hr-device.health_checked') }}</dt><dd>{{ AttendancePresentation::localTime($device->getRawOriginal('last_health_checked_at'), timezone: $device->timezone) ?: '—' }}</dd>
                <dt>{{ __('hr-device.last_sync') }}</dt><dd>{{ AttendancePresentation::localTime($device->getRawOriginal('last_synced_at'), timezone: $device->timezone) ?: '—' }}</dd>
                <dt>{{ __('hr-device.automatic_sync') }}</dt><dd>{{ __('hr-device.'.($device->automatic_sync_enabled ? 'active' : 'inactive')) }}</dd>
                <dt>{{ __('hr-device.poll_interval') }}</dt><dd>{{ $device->sync_interval_minutes }}</dd>
                <dt>{{ __('hr-device.next_sync') }}</dt><dd>@include('hr.devices.next-sync')</dd>
                <dt>{{ __('hr-device.sync_run_status') }}</dt><dd>{{ $syncRun ? __('hr-device.'.$syncRun->status) : '—' }}</dd>
                <dt>{{ __('hr-device.received') }}</dt><dd>{{ $syncRun?->received ?? '—' }}</dd>
                <dt>{{ __('hr-device.newly_imported') }}</dt><dd>{{ $syncRun?->inserted ?? '—' }}</dd>
            </dl>
        </div>
    </section>
    <section class="panel panel-flat">
        <div class="panel-heading"><h2 class="panel-title">{{ __('hr-device.history') }}</h2></div>
        <div class="panel-body">
            <div class="checkbox">
                <label><input type="checkbox" wire:model.live="failuresOnly"> {{ __('hr-device.sync_failures_only') }}</label>
            </div>
            <div class="table-responsive">
                <table class="table table-striped">
                    <thead><tr>
                        <th>{{ __('hr-device.operation') }}</th><th>{{ __('hr-device.started') }}</th><th>{{ __('hr-device.status') }}</th>
                        <th>{{ __('hr-device.received') }}</th><th>{{ __('hr-device.inserted') }}</th><th>{{ __('hr-device.failure') }}</th>
                    </tr></thead>
                    <tbody>
                    @forelse($runs as $run)
                        <tr wire:key="device-run-{{ $run->id }}">
                            <td>{{ __('hr-device.operation_'.$run->operation) }}</td>
                            <td>{{ AttendancePresentation::localTime($run->getRawOriginal('started_at'), timezone: $device->timezone) ?: '—' }}</td>
                            <td>{{ __('hr-device.'.$run->status) }}</td><td>{{ $run->received }}</td><td>{{ $run->inserted }}</td>
                            <td>{{ $run->failure_code ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6">{{ __('hr-common.no_results') }}</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            {{ $runs->links() }}
        </div>
    </section>
</div>
