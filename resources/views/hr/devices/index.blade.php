@use('App\Services\Hr\AttendancePresentation')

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
                        <th>{{ __('hr-device.name') }}</th><th>{{ __('hr-common.branch') }}</th><th>{{ __('hr-device.model') }}</th>
                        <th>{{ __('hr-device.address') }}</th><th>{{ __('hr-device.status') }}</th>
                        @if($retired)
                            <th>{{ __('hr-device.operation') }}</th>
                        @else
                        <th>{{ __('hr-device.last_contact') }}</th><th>{{ __('hr-device.last_sync') }}</th>
                            <th>{{ __('hr-device.next_sync') }}</th>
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
                                @if($device->location)<br><span class="text-muted">{{ $device->location }}</span>@endif
                            </td>
                            <td>{{ $device->branch?->name_th ?: $device->branch?->name_en }}</td>
                            <td>{{ $device->model ?: '—' }}</td>
                            <td>{{ $device->scheme }} · {{ $device->host }} · {{ $device->port }}</td>
                            @if($retired)
                                <td><span class="label label-default">{{ __('hr-device.retired_status') }}</span></td>
                                <td>
                                    <form method="POST" action="{{ route('hr.devices.restore', $device) }}">
                                        @csrf
                                        <button class="btn btn-default" type="submit">{{ __('hr-device.restore') }}</button>
                                    </form>
                                </td>
                            @else
                                <td><span class="label label-{{ !$device->active ? 'default' : ($device->online() ? 'success' : 'danger') }}">{{ __('hr-device.'.(!$device->active ? 'inactive' : ($device->online() ? 'online' : 'offline'))) }}</span></td>
                                <td>{{ AttendancePresentation::localTime($device->getRawOriginal('last_seen_at'), timezone: $device->timezone) ?: '—' }}</td>
                                <td>{{ AttendancePresentation::localTime($device->getRawOriginal('last_synced_at'), timezone: $device->timezone) ?: '—' }}</td>
                                <td>@include('hr.devices.next-sync')</td>
                            @endif
                        </tr>
                    @empty
                        <tr><td class="text-muted text-center" colspan="{{ $retired ? 6 : 8 }}">{{ __('hr-common.no_results') }}</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            {{ $devices->links() }}
        </div>
    </div>
</x-hr-layout>
