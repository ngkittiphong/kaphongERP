<nav aria-label="{{ __('hr-device.device_navigation') }}" class="hr-device-navigation">
    <ul class="nav nav-tabs">
        <li role="presentation" @class(['active' => request()->routeIs('hr.devices.show')])>
            <a href="{{ route('hr.devices.show', $device) }}">{{ __('hr-device.device_details') }}</a>
        </li>
        @if($device->active && auth()->user()->can('hr.employees.view'))
            <li role="presentation" @class(['active' => request()->routeIs('hr.devices.people')])>
                <a href="{{ route('hr.devices.people', $device) }}">{{ __('hr-device.people') }}</a>
            </li>
        @endif
        @can('hr.attendance.view')
            <li role="presentation" @class(['active' => request()->routeIs('hr.devices.events')])>
                <a href="{{ route('hr.devices.events', $device) }}">{{ __('hr-device.events') }}</a>
            </li>
        @endcan
        @can('hr.devices.manage')
            <li role="presentation" @class(['active' => request()->routeIs('hr.devices.settings')])>
                <a href="{{ route('hr.devices.settings', $device) }}">{{ __('hr-device.settings') }}</a>
            </li>
        @endcan
        @if(request()->routeIs('hr.devices.show'))
            <li role="presentation"><a href="#device-sync-progress">{{ __('hr-device.sync_progress') }}</a></li>
            <li role="presentation"><a href="#device-sync-history">{{ __('hr-device.history') }}</a></li>
        @endif
    </ul>
</nav>
