<x-hr-layout :title="__('hr-device.push_token')">
    <div class="panel panel-flat">
        <div class="panel-body">
            <p>{{ __('hr-device.token_help') }}</p>
            <p><code>{{ route('hr.device-events.push', ['device' => $device->id], absolute: false) }}</code></p>
            <p><code>{{ $token }}</code></p>
            <a class="btn btn-default" href="{{ route('hr.devices.show', $device) }}">{{ __('hr-device.device_details') }}</a>
        </div>
    </div>
</x-hr-layout>
