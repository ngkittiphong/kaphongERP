@can('hr.devices.manage')
    <div class="form-group">
        <a class="btn btn-primary" href="{{ route('hr.devices.edit', $device) }}">{{ __('hr-device.edit') }}</a>
        <form action="{{ route('hr.devices.token', $device) }}" method="POST" class="inline-block">
            @csrf
            <button type="submit" class="btn btn-default">{{ __('hr-device.rotate_token') }}</button>
        </form>
        <form action="{{ route('hr.devices.destroy', $device) }}" method="POST" class="inline-block"
            onsubmit="return confirm(@js(__('hr-device.retire_confirm')))">
            @csrf
            @method('DELETE')
            <button type="submit" class="btn btn-danger">{{ __('hr-device.retire') }}</button>
        </form>
    </div>
@endcan

@can('hr.attendance.view')
    <a class="btn btn-default" href="{{ route('hr.devices.events', $device) }}">{{ __('hr-device.events') }}</a>
@endcan

@if($device->active && auth()->user()->can('hr.employees.view'))
    <a class="btn btn-default" href="{{ route('hr.devices.people', $device) }}">{{ __('hr-device.people') }}</a>
@endif

@can('hr.devices.manage')
    @if($device->active)
        <div class="form-group">
            <form action="{{ route('hr.devices.probe', $device) }}" method="POST" class="inline-block">
                @csrf
                <button type="submit" class="btn btn-primary">{{ __('hr-device.operation_probe') }}</button>
            </form>
            <a class="btn btn-default" href="{{ route('hr.devices.settings', $device) }}">{{ __('hr-device.settings') }}</a>
        </div>
        <div class="form-group">
            <form action="{{ route('hr.devices.attendance-sync', $device) }}" method="POST" class="form-inline">
                @csrf
                <button type="submit" class="btn btn-primary">{{ __('hr-device.sync_now') }}</button>
            </form>
        </div>
        <div class="form-group">
            <form action="{{ route('hr.devices.attendance-sync', $device) }}" method="POST" class="form-inline">
                @csrf
                <input type="hidden" name="historical" value="1">
                <label for="hr-from-date">{{ __('hr-device.from') }}</label>
                <input type="date" id="hr-from-date" class="form-control" name="from" value="{{ old('from') }}" required>
                <label for="hr-to-date">{{ __('hr-device.to') }}</label>
                <input type="date" id="hr-to-date" class="form-control" name="to" value="{{ old('to') }}" required>
                <button type="submit" class="btn btn-default">{{ __('hr-device.reconcile') }}</button>
            </form>
        </div>
    @endif
@endcan
