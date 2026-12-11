<x-hr-layout :title="$retired ? __('hr-device.retired_devices') : __('hr-common.devices')">
    <div class="panel panel-flat">
        <div class="panel-body">
            @can('hr.devices.manage')
                <p>
                    @if($retired)
                        <a class="btn btn-default" href="{{ route('hr.devices') }}">{{ __('hr-device.back') }}</a>
                    @else
                        <a class="btn btn-primary" href="{{ route('hr.devices.create') }}">{{ __('hr-device.add') }}</a>
                        <a class="btn btn-default" href="{{ route('hr.devices', ['retired' => 1]) }}">{{ __('hr-device.retired_devices') }}</a>
                    @endif
                </p>
            @endcan
            <div class="table-responsive">
                <table class="table table-striped">
                    <thead><tr>
                        <th>{{ __('hr-device.name') }}</th><th>{{ __('hr-common.branch') }}</th>
                        <th>{{ __('hr-device.address') }}</th><th>{{ __('hr-device.status') }}</th>
                        @if($retired)
                            <th>{{ __('hr-device.operation') }}</th>
                        @else
                            <th>{{ __('hr-device.last_contact') }}</th><th>{{ __('hr-device.last_sync') }}</th>
                        @endif
                    </tr></thead>
                    <tbody>
                    @forelse($devices as $device)
                        <tr>
                            <td>
                                @if($retired)
                                    {{ $device->name }}
                                @else
                                    <a href="{{ route('hr.devices.show', $device) }}">{{ $device->name }}</a>
                                @endif
                                <br>{{ $device->location }}
                            </td>
                            <td>{{ $device->branch?->name_th }}</td>
                            <td>{{ $device->scheme }} · {{ $device->host }} · {{ $device->port }}</td>
                            @if($retired)
                                <td>{{ __('hr-device.retired_status') }}</td>
                                <td>
                                    <form method="POST" action="{{ route('hr.devices.restore', $device) }}">
                                        @csrf
                                        <button class="btn btn-default" type="submit">{{ __('hr-device.restore') }}</button>
                                    </form>
                                </td>
                            @else
                                <td>{{ __('hr-device.'.(!$device->active ? 'inactive' : ($device->online() ? 'online' : 'offline'))) }}</td>
                                <td>{{ $device->last_seen_at?->setTimezone($device->timezone)->format('Y-m-d H:i:s') ?? '—' }}</td>
                                <td>{{ $device->last_synced_at?->setTimezone($device->timezone)->format('Y-m-d H:i:s') ?? '—' }}</td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="{{ $retired ? 5 : 6 }}">{{ __('hr-common.no_results') }}</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            {{ $devices->links() }}
        </div>
    </div>
</x-hr-layout>
