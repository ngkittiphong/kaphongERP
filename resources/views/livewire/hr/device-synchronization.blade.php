@use('App\Services\Hr\AttendancePresentation')

<div wire:poll.5s.visible id="device-sync-progress">
    <section class="panel panel-flat">
        <div class="panel-heading"><h2 class="panel-title">{{ __('hr-device.sync_progress') }}</h2></div>
        <div class="panel-body" aria-live="polite">
            <dl class="dl-horizontal">
                <dt>{{ __('hr-device.status') }}</dt><dd><span class="label label-{{ $device->active && $device->online() ? 'success' : 'default' }}">{{ __('hr-device.'.(!$device->active ? 'inactive' : ($device->online() ? 'online' : 'offline'))) }}</span></dd>
                <dt>{{ __('hr-device.last_contact') }}</dt><dd>{{ AttendancePresentation::localTime($device->getRawOriginal('last_seen_at'), timezone: $device->timezone) ?: '—' }}</dd>
                <dt>{{ __('hr-device.health_checked') }}</dt><dd>{{ AttendancePresentation::localTime($device->getRawOriginal('last_health_checked_at'), timezone: $device->timezone) ?: '—' }}</dd>
                <dt>{{ __('hr-device.last_sync') }}</dt><dd>{{ AttendancePresentation::localTime($device->getRawOriginal('last_synced_at'), timezone: $device->timezone) ?: '—' }}</dd>
                <dt>{{ __('hr-device.automatic_sync') }}</dt><dd>{{ __('hr-device.'.($device->automatic_sync_enabled ? 'active' : 'inactive')) }}</dd>
                <dt>{{ __('hr-device.poll_interval') }}</dt><dd>{{ $device->sync_interval_minutes }}</dd>
                <dt>{{ __('hr-device.next_sync') }}</dt><dd>@include('hr.devices.next-sync')</dd>
                <dt>{{ __('hr-device.sync_run_status') }}</dt><dd>@if($syncRun)<span class="label label-{{ $syncRun->status === 'succeeded' ? 'success' : ($syncRun->status === 'failed' ? 'danger' : 'warning') }}">{{ __('hr-device.'.$syncRun->status) }}</span>@else — @endif</dd>
                <dt>{{ __('hr-device.received') }}</dt><dd>{{ $syncRun?->received ?? '—' }}</dd>
                <dt>{{ __('hr-device.newly_imported') }}</dt><dd>{{ $syncRun?->inserted ?? '—' }}</dd>
            </dl>
        </div>
    </section>
    <section class="panel panel-flat" id="device-sync-history">
        <div class="panel-heading"><h2 class="panel-title">{{ __('hr-device.history') }}</h2></div>
        <div class="panel-body">
            <div class="checkbox">
                <label><input type="checkbox" wire:model.live="failuresOnly"> {{ __('hr-device.sync_failures_only') }}</label>
            </div>
            <div class="table-responsive">
                <table class="table table-striped">
                    <thead><tr>
                        <th>{{ __('hr-device.operation') }}</th><th>{{ __('hr-device.started') }}</th><th>{{ __('hr-device.finished') }}</th><th>{{ __('hr-device.duration') }}</th><th>{{ __('hr-device.status') }}</th>
                        <th>{{ __('hr-device.received') }}</th><th>{{ __('hr-device.inserted') }}</th><th>{{ __('hr-device.failure') }}</th>
                    </tr></thead>
                    <tbody>
                    @forelse($runs as $run)
                        <tr wire:key="device-run-{{ $run->id }}">
                            <td>{{ __('hr-device.operation_'.$run->operation) }}</td>
                            <td>{{ AttendancePresentation::localTime($run->getRawOriginal('started_at'), timezone: $device->timezone) ?: '—' }}</td>
                            <td>{{ AttendancePresentation::localTime($run->getRawOriginal('finished_at'), timezone: $device->timezone) ?: '—' }}</td>
                            <td>{{ $run->finished_at ? $run->started_at->diffForHumans($run->finished_at, true) : '—' }}</td>
                            <td><span class="label label-{{ $run->status === 'succeeded' ? 'success' : ($run->status === 'failed' ? 'danger' : 'warning') }}">{{ __('hr-device.'.$run->status) }}</span></td>
                            <td>{{ number_format($run->received) }}</td><td>{{ number_format($run->inserted) }}</td>
                            <td>{{ $run->failure_code ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td class="text-muted text-center" colspan="8">{{ __('hr-common.no_results') }}</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            {{ $runs->links() }}
        </div>
    </section>
</div>
