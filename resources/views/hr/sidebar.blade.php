@php
    $hrLinks = [
        'hr.dashboard' => ['hr.attendance.view', 'dashboard', 'icon-display4'],
        'hr.organization' => ['hr.organization.view', 'organization', 'icon-office'],
        'hr.employees' => ['hr.employees.view', 'employees', 'icon-users2'],
        'hr.devices' => ['hr.devices.view', 'devices', 'icon-mobile'],
        'hr.attendance.index' => ['hr.attendance.view', 'attendance', 'icon-watch'],
        'hr.reports.index' => ['hr.reports.view', 'reports', 'icon-file-stats'],
        'hr.access' => ['hr.access.manage', 'access', 'icon-key'],
    ];
    $availableHrLinks = collect($hrLinks)->filter(fn ($item, $name) =>
        Route::has($name) && auth()->user()?->can($item[0]));
@endphp
@if($availableHrLinks->isNotEmpty())
    <li class="list-title">{{ __('hr-common.hr') }}</li>
    @foreach($availableHrLinks as $name => [$permission, $label, $icon])
        <li @class(['active' => request()->routeIs($name, $name.'.*')])>
            <a href="{{ route($name) }}"><i class="{{ $icon }}" aria-hidden="true"></i> <span>{{ __('hr-common.'.$label) }}</span></a>
        </li>
    @endforeach
@endif
