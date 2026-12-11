<x-hr-layout :title="__('hr-device.settings').' · '.$device->name">
    <div class="panel panel-flat">
        <div class="panel-body">
            @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
            <dl class="dl-horizontal">
                <dt>{{ __('hr-device.clock') }}</dt>
                <dd>{{ $settings['clock']?->setTimezone($device->timezone)->format('Y-m-d H:i:s P') ?? __('hr-device.unavailable') }}</dd>
                <dt>{{ __('hr-device.attendance_mode') }}</dt>
                <dd>{{ $settings['mode'] ?? __('hr-device.unavailable') }}</dd>
            </dl>
            @if($settings['clock'] !== null)
                <form action="{{ route('hr.devices.set-time', $device) }}" method="POST" class="form-group">
                    @csrf
                    <button type="submit" class="btn btn-default">{{ __('hr-device.set_time') }}</button>
                </form>
            @endif
            @if($settings['modes'] !== [])
                <form action="{{ route('hr.devices.set-mode', $device) }}" method="POST" class="form-group form-inline">
                    @csrf
                    <label for="attendance-mode">{{ __('hr-device.attendance_mode') }}</label>
                    <select id="attendance-mode" class="form-control" name="mode">
                        @foreach($settings['modes'] as $mode)
                            <option value="{{ $mode }}" @selected($mode === $settings['mode'])>{{ $mode }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="btn btn-primary">{{ __('hr-device.save') }}</button>
                </form>
            @endif
            @include('hr.devices.push-settings')
            <a class="btn btn-default" href="{{ route('hr.devices.show', $device) }}">{{ __('hr-device.device_details') }}</a>
        </div>
    </div>
</x-hr-layout>
