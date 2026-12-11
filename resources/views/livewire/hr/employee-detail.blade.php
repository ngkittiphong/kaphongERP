<section class="card card-body">
    <p><a href="{{ route('hr.employees') }}">{{ __('hr-employee.back_to_employees') }}</a></p>
    @if($record->photo_path)
        <img src="{{ route('hr.employees.photo', $record) }}" alt="{{ __('hr-employee.profile_photo') }}" width="160" height="160" loading="lazy">
    @endif
    <h1>{{ $record->first_name_en }} {{ $record->last_name_en }}</h1>
    @if($record->first_name_th || $record->last_name_th)<p lang="th">{{ $record->first_name_th }} {{ $record->last_name_th }}</p>@endif
    <dl>
        <dt>{{ __('hr-employee.employee_code') }}</dt><dd>{{ $record->employee_code }}</dd>
        <dt>{{ __('hr-employee.branch') }}</dt><dd>{{ $record->branch->name_en ?: $record->branch->name_th }}</dd>
        <dt>{{ __('hr-employee.department') }}</dt><dd>{{ $record->department?->name_en }}</dd>
        <dt>{{ __('hr-employee.position') }}</dt><dd>{{ $record->position?->title_en }}</dd>
        <dt>{{ __('hr-employee.employment_start_date') }}</dt><dd>{{ $record->employment_start_date?->format('Y-m-d') }}</dd>
        <dt>{{ __('hr-employee.employment_status') }}</dt><dd>{{ __('hr-employee.'.$record->employment_status) }}</dd>
        <dt>{{ __('hr-employee.erp_login_account') }}</dt><dd>{{ $record->user?->username }}</dd>
    </dl>
</section>
