<x-hr-layout :title="$device->name">
    <div class="panel panel-flat">
        <div class="panel-body">
            @if($errors->any())
                <div class="alert alert-danger" role="alert"><ul>
                    @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
                </ul></div>
            @endif
            @include('hr.devices.navigation')
            <div class="hr-device-overview">
            <dl class="dl-horizontal">
                <dt>{{ __('hr-device.status') }}</dt>
                <dd><span class="label label-{{ $device->active && $device->online() ? 'success' : 'default' }}">{{ __('hr-device.'.(!$device->active ? 'inactive' : ($device->online() ? 'online' : 'offline'))) }}</span></dd>
                <dt>{{ __('hr-common.branch') }}</dt><dd>{{ $device->branch?->name_th }}</dd>
                <dt>{{ __('hr-device.location') }}</dt><dd>{{ $device->location ?? '—' }}</dd>
                <dt>{{ __('hr-device.address') }}</dt><dd>{{ $device->scheme }} · {{ $device->host }} · {{ $device->port }}</dd>
                <dt>{{ __('hr-device.model') }}</dt><dd>{{ $device->model ?? '—' }}</dd>
                <dt>{{ __('hr-device.firmware') }}</dt><dd>{{ $device->firmware ?? '—' }}</dd>
                <dt>{{ __('hr-device.serial') }}</dt><dd>{{ $device->serial_number ?? '—' }}</dd>
                <dt>{{ __('hr-device.user_count') }}</dt><dd>{{ $device->user_count ?? '—' }}</dd>
                <dt>{{ __('hr-device.capabilities') }}</dt><dd>{{ implode(', ', array_keys(array_filter($device->capabilities ?? []))) ?: '—' }}</dd>
                <dt>{{ __('hr-device.timezone') }}</dt><dd>{{ $device->timezone }}</dd>
                <dt>{{ __('hr-device.last_contact') }}</dt><dd>{{ \App\Services\Hr\AttendancePresentation::localTime($device->getRawOriginal('last_seen_at'), timezone: $device->timezone) ?: '—' }}</dd>
                <dt>{{ __('hr-device.last_sync') }}</dt><dd>{{ \App\Services\Hr\AttendancePresentation::localTime($device->getRawOriginal('last_synced_at'), timezone: $device->timezone) ?: '—' }}</dd>
                <dt>{{ __('hr-device.next_sync') }}</dt><dd>@include('hr.devices.next-sync')</dd>
            </dl>
            @include('hr.devices.actions')
            <a class="btn btn-default" href="{{ route('hr.devices') }}">{{ __('hr-device.back') }}</a>
            </div>
        </div>
    </div>
    <livewire:hr.device-synchronization :device-id="$device->id" />
</x-hr-layout>
