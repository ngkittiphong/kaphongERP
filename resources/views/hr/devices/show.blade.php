<x-hr-layout :title="$device->name">
    <div class="panel panel-flat">
        <div class="panel-body">
            @if($errors->any())
                <div class="alert alert-danger" role="alert"><ul>
                    @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
                </ul></div>
            @endif
            <dl class="dl-horizontal">
                <dt>{{ __('hr-common.branch') }}</dt><dd>{{ $device->branch?->name_th }}</dd>
                <dt>{{ __('hr-device.location') }}</dt><dd>{{ $device->location ?? '—' }}</dd>
                <dt>{{ __('hr-device.address') }}</dt><dd>{{ $device->scheme }} · {{ $device->host }} · {{ $device->port }}</dd>
                <dt>{{ __('hr-device.model') }}</dt><dd>{{ $device->model ?? '—' }}</dd>
                <dt>{{ __('hr-device.firmware') }}</dt><dd>{{ $device->firmware ?? '—' }}</dd>
                <dt>{{ __('hr-device.serial') }}</dt><dd>{{ $device->serial_number ?? '—' }}</dd>
                <dt>{{ __('hr-device.user_count') }}</dt><dd>{{ $device->user_count ?? '—' }}</dd>
                <dt>{{ __('hr-device.capabilities') }}</dt><dd>{{ implode(', ', array_keys(array_filter($device->capabilities ?? []))) ?: '—' }}</dd>
                <dt>{{ __('hr-device.timezone') }}</dt><dd>{{ $device->timezone }}</dd>
            </dl>
            @include('hr.devices.actions')
            <a class="btn btn-default" href="{{ route('hr.devices') }}">{{ __('hr-device.back') }}</a>
        </div>
    </div>
    <livewire:hr.device-synchronization :device-id="$device->id" />
</x-hr-layout>
