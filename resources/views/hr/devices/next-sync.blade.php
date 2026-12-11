@use('App\Services\Hr\AttendancePresentation')

@if(!$device->active || !$device->automatic_sync_enabled)
    {{ __('hr-device.sync_disabled') }}
@elseif(!config('hr.sync_enabled'))
    {{ __('hr-device.scheduler_off') }}
@else
    {{ AttendancePresentation::localTime($device->getRawOriginal('next_sync_at'), timezone: $device->timezone) ?: __('hr-device.sync_due') }}
@endif
