@if($device->notification_slot !== null || config('hr.allow_push_url_token'))
    <section>
        <h2 class="h4">{{ __('hr-device.push_settings') }}</h2>
        @if($device->notification_slot !== null)
            <p>{{ __('hr-device.push_slot_active', ['slot' => $device->notification_slot]) }}</p>
            <form action="{{ route('hr.devices.restore-push', $device) }}" method="POST" class="form-group">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-default">{{ __('hr-device.operation_restore_push') }}</button>
            </form>
        @else
            <form action="{{ route('hr.devices.configure-push', $device) }}" method="POST" class="form-group form-inline">
                @csrf
                <input type="hidden" name="slot" value="1">
                <label for="push-setup-token">{{ __('hr-device.push_token') }}</label>
                <input type="password" minlength="48" maxlength="48" id="push-setup-token" name="push_token"
                    class="form-control" autocomplete="off" required>
                <button type="submit" class="btn btn-primary">{{ __('hr-device.operation_configure_push') }}</button>
            </form>
        @endif
    </section>
@endif
