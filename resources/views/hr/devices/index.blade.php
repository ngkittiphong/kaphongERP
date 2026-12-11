<x-hr-layout :title="__('hr-common.devices')">
    <div class="panel panel-flat">
        <div class="panel-body">
            @can('hr.devices.manage')
                <p><a class="btn btn-primary" href="{{ route('hr.devices.create') }}">{{ __('hr-device.add') }}</a></p>
            @endcan
            <div class="table-responsive">
                <table class="table table-striped">
                    <thead><tr>
                        <th>{{ __('hr-device.name') }}</th><th>{{ __('hr-common.branch') }}</th>
                        <th>{{ __('hr-device.address') }}</th><th>{{ __('hr-device.status') }}</th>
                        <th>{{ __('hr-device.last_contact') }}</th><th>{{ __('hr-device.last_sync') }}</th>
                    </tr></thead>
                    <tbody>
                    @forelse($devices as $device)
                        <tr>
                            <td><a href="{{ route('hr.devices.show', $device) }}">{{ $device->name }}</a><br>{{ $device->location }}</td>
                            <td>{{ $device->branch?->name_th }}</td>
                            <td>{{ $device->scheme }} · {{ $device->host }} · {{ $device->port }}</td>
                            <td>{{ __('hr-device.'.(!$device->active ? 'inactive' : ($device->online() ? 'online' : 'offline'))) }}</td>
                            <td>{{ $device->last_seen_at?->setTimezone($device->timezone)->format('Y-m-d H:i:s') ?? '—' }}</td>
                            <td>{{ $device->last_synced_at?->setTimezone($device->timezone)->format('Y-m-d H:i:s') ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6">{{ __('hr-common.no_results') }}</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            {{ $devices->links() }}
        </div>
    </div>
</x-hr-layout>
