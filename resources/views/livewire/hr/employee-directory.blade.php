<section class="employee-directory">
    <div wire:loading.flex class="d-flex align-items-center justify-content-center w-100 employee-page-loading"
        style="position: fixed; top: 50%; left: 65%; transform: translate(-50%, -50%); z-index: 9999;">
        <div class="panel-body">
            <div class="loader">
                <div class="loader-inner ball-beat">
                    <div></div>
                    <div></div>
                    <div></div>
                </div>
            </div>
        </div>
    </div>

    <div wire:loading.remove>
      <div class="container-fluid page-people">
        <div class="row">
            <aside class="col-lg-4 col-md-4 col-sm-5 secondary-sidebar">
                <div class="sidebar-content employee-list-panel">
                    <div class="panel panel-flat">
                        <div class="panel-heading">
                            <div class="employee-list-heading"><h2 class="panel-title">{{ __('hr-employee.employees') }}</h2>@can('hr.employees.manage')<button class="btn btn-success btn-sm" type="button" wire:click="startCreate">{{ __('hr-employee.add_employee') }}</button>@endcan</div>
                            <div class="form-group has-feedback has-feedback-left m-t-10">
                                <label class="sr-only" for="employeeSearch">{{ __('hr-employee.search') }}</label>
                                <input id="employeeSearch" class="form-control" type="search" placeholder="{{ __('hr-employee.search') }}" wire:model.live.debounce.300ms="search">
                                <div class="form-control-feedback"><i class="icon-search4 text-size-base"></i></div>
                            </div>
                            <div class="row m-t-10">
                                <div class="col-xs-6">
                                    <label class="sr-only" for="filterBranch">{{ __('hr-employee.branch') }}</label>
                                    <select id="filterBranch" class="form-control input-sm" wire:model.live="filterBranchId">
                                        <option value="">{{ __('hr-employee.all_branches') }}</option>
                                        @foreach($branches as $branch)<option value="{{ $branch->id }}">{{ app()->getLocale() === 'th' ? ($branch->name_th ?: $branch->name_en) : $branch->name_en }}</option>@endforeach
                                    </select>
                                </div>
                                <div class="col-xs-6">
                                    <label class="sr-only" for="filterStatus">{{ __('hr-employee.employment_status') }}</label>
                                    <select id="filterStatus" class="form-control input-sm" wire:model.live="filterStatus">
                                        <option value="">{{ __('hr-employee.all_statuses') }}</option>
                                        <option value="active">{{ __('hr-employee.active') }}</option>
                                        <option value="inactive">{{ __('hr-employee.inactive') }}</option>
                                        <option value="terminated">{{ __('hr-employee.terminated') }}</option>
                                    </select>
                                </div>
                            </div>
                            <div class="form-group m-t-10">
                                <label class="sr-only" for="filterDepartment">{{ __('hr-employee.department') }}</label>
                                <select id="filterDepartment" class="form-control input-sm" wire:model.live="filterDepartmentId">
                                    <option value="">{{ __('hr-employee.all_departments') }}</option>
                                    @foreach($departments as $department)<option value="{{ $department->id }}">{{ app()->getLocale() === 'th' ? ($department->name_th ?: $department->name_en) : $department->name_en }}</option>@endforeach
                                </select>
                            </div>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-hover datatable-reorder-state-saving datatable-fixed-left employee-list-table">
                                <thead><tr><th scope="col">{{ __('hr-employee.employee') }}</th></tr></thead>
                                <tbody>
                                    @forelse($employees as $employee)
                                        @php($employeeName = app()->getLocale() === 'th'
                                            ? trim(($employee->first_name_th ?: $employee->first_name_en).' '.($employee->last_name_th ?: $employee->last_name_en))
                                            : trim($employee->first_name_en.' '.$employee->last_name_en))
                                        <tr wire:key="employee-{{ $employee->id }}" class="lease-order-row {{ $selectedEmployee?->id === $employee->id ? 'active' : '' }}" wire:click="selectEmployee({{ $employee->id }})" wire:keydown.enter="selectEmployee({{ $employee->id }})" wire:keydown.space.prevent="selectEmployee({{ $employee->id }})" tabindex="0" aria-current="{{ $selectedEmployee?->id === $employee->id ? 'true' : 'false' }}">
                                            <td>
                                                <div class="media-left">
                                                    <img src="{{ $employee->photo_path ? route('hr.employees.photo', $employee) : asset('assets/images/faces/face_default.png') }}" class="img-circle employee-avatar" alt="{{ __('hr-employee.profile_photo') }}" loading="lazy">
                                                </div>
                                                <div class="media-body">
                                                    <a class="media-heading text-size-extralarge text-dark" href="{{ route('hr.employees.show', $employee) }}" x-on:click.stop>{{ $employeeName }}</a>
                                                    <span class="text-size-small text-muted">{{ $employee->employee_code }}@if($employee->user?->profile?->nickname) · {{ $employee->user->profile->nickname }}@endif</span>
                                                    <span class="text-size-small text-muted">{{ app()->getLocale() === 'th' ? ($employee->department?->name_th ?: $employee->department?->name_en) : $employee->department?->name_en }}</span>
                                                </div>
                                                <div class="media-right media-middle">
                                                    <span class="status-mark {{ $employee->employment_status === 'active' ? 'bg-success' : 'bg-grey-lighter' }}" title="{{ __('hr-employee.'.$employee->employment_status) }}" aria-label="{{ __('hr-employee.'.$employee->employment_status) }}"></span>
                                                </div>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr><td class="text-center text-muted p-20">{{ __('hr-employee.no_employees') }}</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                        <div class="panel-body p-t-0">{{ $employees->links() }}</div>
                    </div>
                </div>
            </aside>

            <div class="col-lg-8 col-md-8 col-sm-7">
                @if($showForm && auth()->user()->can('hr.employees.manage'))
                    <form wire:submit="save" enctype="multipart/form-data" class="panel panel-flat employee-form">
                        <div class="panel-heading"><h2 class="panel-title">{{ $employeeId ? __('hr-employee.edit_employee') : __('hr-employee.add_employee') }}</h2></div>
                        <div class="panel-body">
                            <div class="row">
                                <div class="col-md-6 form-group"><label for="employeeCode">{{ __('hr-employee.employee_code') }}</label><input id="employeeCode" class="form-control" type="text" wire:model="employeeCode" required>@error('employeeCode')<p class="text-danger" role="alert">{{ $message }}</p>@enderror</div>
                                <div class="col-md-6 form-group"><label for="branchId">{{ __('hr-employee.branch') }}</label><select id="branchId" class="form-control" wire:model.live="branchId" required><option value="">{{ __('hr-employee.select_branch') }}</option>@foreach($branches as $branch)<option value="{{ $branch->id }}">{{ app()->getLocale() === 'th' ? ($branch->name_th ?: $branch->name_en) : $branch->name_en }}</option>@endforeach</select>@error('branchId')<p class="text-danger" role="alert">{{ $message }}</p>@enderror</div>
                                <div class="col-md-6 form-group"><label for="firstNameEn">{{ __('hr-employee.first_name_en') }}</label><input id="firstNameEn" class="form-control" type="text" wire:model="firstNameEn" required>@error('firstNameEn')<p class="text-danger" role="alert">{{ $message }}</p>@enderror</div>
                                <div class="col-md-6 form-group"><label for="lastNameEn">{{ __('hr-employee.last_name_en') }}</label><input id="lastNameEn" class="form-control" type="text" wire:model="lastNameEn" required>@error('lastNameEn')<p class="text-danger" role="alert">{{ $message }}</p>@enderror</div>
                                <div class="col-md-6 form-group"><label for="firstNameTh">{{ __('hr-employee.first_name_th') }}</label><input id="firstNameTh" class="form-control" type="text" wire:model="firstNameTh"></div>
                                <div class="col-md-6 form-group"><label for="lastNameTh">{{ __('hr-employee.last_name_th') }}</label><input id="lastNameTh" class="form-control" type="text" wire:model="lastNameTh"></div>
                                <div class="col-md-6 form-group"><label for="departmentId">{{ __('hr-employee.department') }}</label><select id="departmentId" class="form-control" wire:model="departmentId"><option value="">{{ __('hr-employee.none') }}</option>@foreach($departments->where('company_id', $branches->firstWhere('id', (int)$branchId)?->company_id) as $department)<option value="{{ $department->id }}">{{ app()->getLocale() === 'th' ? ($department->name_th ?: $department->name_en) : $department->name_en }}</option>@endforeach</select></div>
                                <div class="col-md-6 form-group"><label for="positionId">{{ __('hr-employee.position') }}</label><select id="positionId" class="form-control" wire:model="positionId"><option value="">{{ __('hr-employee.none') }}</option>@foreach($positions->where('company_id', $branches->firstWhere('id', (int)$branchId)?->company_id) as $position)<option value="{{ $position->id }}">{{ app()->getLocale() === 'th' ? ($position->title_th ?: $position->title_en) : $position->title_en }}</option>@endforeach</select></div>
                                <div class="col-md-6 form-group"><label for="userId">{{ __('hr-employee.erp_login_account') }}</label><select id="userId" class="form-control" wire:model="userId"><option value="">{{ __('hr-employee.none') }}</option>@foreach($users as $user)<option value="{{ $user->id }}">{{ $user->username }} ({{ $user->email }})</option>@endforeach</select></div>
                                <div class="col-md-6 form-group"><label for="employmentStartDate">{{ __('hr-employee.employment_start_date') }}</label><input id="employmentStartDate" class="form-control" type="date" wire:model="employmentStartDate"></div>
                                <div class="col-md-6 form-group"><label for="employmentStatus">{{ __('hr-employee.employment_status') }}</label><select id="employmentStatus" class="form-control" wire:model="employmentStatus" required><option value="active">{{ __('hr-employee.active') }}</option><option value="inactive">{{ __('hr-employee.inactive') }}</option><option value="terminated">{{ __('hr-employee.terminated') }}</option></select></div>
                                <div class="col-md-6 form-group"><label for="photo">{{ __('hr-employee.profile_photo') }}</label><input id="photo" class="form-control" type="file" accept="image/*" wire:model="photo">@error('photo')<p class="text-danger" role="alert">{{ $message }}</p>@enderror</div>
                            </div>
                            <div wire:loading wire:target="photo" class="text-muted m-b-10">{{ __('hr-employee.photo_uploading') }}</div>
                            <div class="text-right"><button class="btn btn-default" type="button" wire:click="$set('showForm', false)">{{ __('hr-employee.cancel') }}</button> <button class="btn bg-amber-darkest" type="submit" wire:loading.attr="disabled" wire:target="save">{{ __('hr-employee.save') }}</button></div>
                        </div>
                    </form>
                @elseif($selectedEmployee)
                    @php($employeeName = app()->getLocale() === 'th'
                        ? trim(($selectedEmployee->first_name_th ?: $selectedEmployee->first_name_en).' '.($selectedEmployee->last_name_th ?: $selectedEmployee->last_name_en))
                        : trim(($selectedEmployee->first_name_en ?: $selectedEmployee->first_name_th).' '.($selectedEmployee->last_name_en ?: $selectedEmployee->last_name_th)))
                    <div class="panel panel-flat employee-profile-panel" wire:loading.class="opacity-50">
                        <div class="panel-body">
                            <div class="row">
                                <div class="col-md-4 col-xs-12">
                                    <div class="text-center employee-profile-summary">
                                        <div class="employee-profile-avatar">
                                            <img src="{{ $selectedEmployee->photo_path ? route('hr.employees.photo', $selectedEmployee) : asset('assets/images/faces/face_default.png') }}" alt="{{ __('hr-employee.profile_photo') }}" loading="lazy">
                                        </div>
                                        <h2 class="no-margin-bottom m-t-10">{{ $employeeName }}</h2>
                                        @if($selectedEmployee->first_name_th || $selectedEmployee->last_name_th)<p lang="th">{{ trim(($selectedEmployee->first_name_th ?? '').' '.($selectedEmployee->last_name_th ?? '')) }}</p>@endif
                                        <span class="status-mark {{ $selectedEmployee->employment_status === 'active' ? 'bg-success' : 'bg-grey-lighter' }}" aria-hidden="true"></span>
                                        <span>{{ __('hr-employee.'.$selectedEmployee->employment_status) }}</span>
                                    </div>
                                </div>
                                <div class="col-md-8 col-xs-12">
                                    <div class="panel-heading no-padding-bottom employee-profile-heading">
                                        <div><h2 class="panel-title">{{ __('hr-employee.employee_details') }}</h2><p class="text-muted m-t-5">{{ $selectedEmployee->employee_code }}</p></div>
                                        @can('hr.employees.manage')
                                            <div class="elements"><button class="btn bg-amber-darkest" type="button" wire:click="edit({{ $selectedEmployee->id }})">{{ __('hr-employee.edit_employee') }}</button> <button class="btn btn-danger" type="button" wire:click="delete({{ $selectedEmployee->id }})" wire:confirm="{{ __('hr-employee.delete_employee') }}">{{ __('hr-employee.delete') }}</button></div>
                                        @endcan
                                    </div>
                                    <div class="list-group list-group-lg list-group-borderless employee-summary-list">
                                        <div class="list-group-item"><i class="icon-office"></i> {{ app()->getLocale() === 'th' ? ($selectedEmployee->department?->name_th ?: $selectedEmployee->department?->name_en) : ($selectedEmployee->department?->name_en ?: __('hr-employee.none')) }}</div>
                                        <div class="list-group-item"><i class="icon-briefcase"></i> {{ app()->getLocale() === 'th' ? ($selectedEmployee->position?->title_th ?: $selectedEmployee->position?->title_en) : ($selectedEmployee->position?->title_en ?: __('hr-employee.none')) }}</div>
                                        <div class="list-group-item"><i class="icon-location4"></i> {{ app()->getLocale() === 'th' ? ($selectedEmployee->branch?->name_th ?: $selectedEmployee->branch?->name_en) : $selectedEmployee->branch?->name_en }}</div>
                                    </div>
                                </div>
                            </div>
                            <div class="tabbable m-t-20">
                                <ul class="nav nav-tabs nav-tabs-highlight" role="tablist">
                                    @foreach(['profile' => __('hr-employee.tab_profile'), 'employment' => __('hr-employee.tab_employment'), 'biometric' => __('hr-employee.tab_biometric'), 'devices' => __('hr-employee.tab_devices'), 'attendance' => __('hr-employee.tab_attendance'), 'activity' => __('hr-employee.tab_activity')] as $tab => $label)
                                        @if(($tab !== 'attendance' || auth()->user()->can('hr.attendance.view')) && ($tab !== 'devices' || auth()->user()->can('hr.devices.view')))
                                        <li class="{{ $activeTab === $tab ? 'active' : '' }}"><button type="button" class="btn btn-link" role="tab" aria-selected="{{ $activeTab === $tab ? 'true' : 'false' }}" wire:click="selectTab('{{ $tab }}')">{{ $label }}</button></li>
                                        @endif
                                    @endforeach
                                </ul>
                                <div class="tab-content p-15">
                                    @if($activeTab === 'profile')
                                        <dl class="dl-horizontal"><dt>{{ __('hr-employee.employee_code') }}</dt><dd>{{ $selectedEmployee->employee_code }}</dd><dt>{{ __('hr-employee.employee') }}</dt><dd>{{ $employeeName }}</dd><dt>{{ __('hr-employee.erp_login_account') }}</dt><dd>{{ $selectedEmployee->user?->username ?: __('hr-employee.none') }}</dd></dl>
                                    @elseif($activeTab === 'employment')
                                        <dl class="dl-horizontal"><dt>{{ __('hr-employee.department') }}</dt><dd>{{ app()->getLocale() === 'th' ? ($selectedEmployee->department?->name_th ?: $selectedEmployee->department?->name_en) : ($selectedEmployee->department?->name_en ?: __('hr-employee.none')) }}</dd><dt>{{ __('hr-employee.position') }}</dt><dd>{{ app()->getLocale() === 'th' ? ($selectedEmployee->position?->title_th ?: $selectedEmployee->position?->title_en) : ($selectedEmployee->position?->title_en ?: __('hr-employee.none')) }}</dd><dt>{{ __('hr-employee.branch') }}</dt><dd>{{ app()->getLocale() === 'th' ? ($selectedEmployee->branch?->name_th ?: $selectedEmployee->branch?->name_en) : $selectedEmployee->branch?->name_en }}</dd><dt>{{ __('hr-employee.employment_start_date') }}</dt><dd>{{ $selectedEmployee->employment_start_date?->format('Y-m-d') ?: __('hr-employee.none') }}</dd><dt>{{ __('hr-employee.employment_status') }}</dt><dd>{{ __('hr-employee.'.$selectedEmployee->employment_status) }}</dd></dl>
                                    @elseif($activeTab === 'biometric')
                                        <div class="alert alert-info"><strong>{{ __('hr-employee.enrollment_status') }}</strong><p>{{ __('hr-employee.biometric_not_on_profile') }}</p>@can('hr.devices.view')<a href="{{ route('hr.devices') }}" class="btn btn-default btn-sm">{{ __('hr-employee.open_devices') }}</a>@endcan</div>
                                        <ul class="list-unstyled"><li>{{ __('hr-employee.face_registration') }}: {{ __('hr-employee.check_on_device') }}</li><li>{{ __('hr-employee.fingerprint_registration') }}: {{ __('hr-employee.check_on_device') }}</li><li>{{ __('hr-employee.rfid_registration') }}: {{ __('hr-employee.check_on_device') }}</li></ul>
                                    @elseif($activeTab === 'devices')
                                        @if($deviceMappings->isNotEmpty())
                                            <div class="table-responsive"><table class="table table-hover"><thead><tr><th>{{ __('hr-device.device') }}</th><th>{{ __('hr-employee.device_employee_id') }}</th><th>{{ __('hr-employee.registration_status') }}</th><th>{{ __('hr-employee.last_synchronization') }}</th><th>{{ __('hr-employee.actions') }}</th></tr></thead><tbody>
                                                @foreach($deviceMappings as $mapping)<tr><td>{{ $mapping->device?->name ?: __('hr-employee.none') }}</td><td>{{ $mapping->external_employee_id }}</td><td>{{ $mapping->sync_status }}</td><td>{{ $mapping->last_synced_at?->timezone(config('hr.timezone'))->format('Y-m-d H:i') ?: __('hr-employee.none') }}</td><td>@if($mapping->device)<a class="btn btn-default btn-sm" href="{{ route('hr.devices.people', $mapping->device) }}">{{ __('hr-employee.open_device_assignment') }}</a>@endif</td></tr>@endforeach
                                            </tbody></table></div>
                                        @else
                                            <p class="text-muted">{{ __('hr-employee.no_device_assignments') }}</p><a href="{{ route('hr.devices') }}" class="btn btn-default btn-sm">{{ __('hr-employee.open_devices') }}</a>
                                        @endif
                                    @elseif($activeTab === 'attendance' && auth()->user()->can('hr.attendance.view'))
                                        @if($attendanceDays->isNotEmpty())<div class="table-responsive"><table class="table table-hover"><thead><tr><th>{{ __('hr-employee.work_date') }}</th><th>{{ __('hr-employee.check_in') }}</th><th>{{ __('hr-employee.check_out') }}</th><th>{{ __('hr-employee.attendance_status') }}</th></tr></thead><tbody>@foreach($attendanceDays as $day)<tr><td>{{ $day->work_date }}</td><td>{{ $day->check_in_at ? \Illuminate\Support\Carbon::parse($day->check_in_at)->timezone(config('hr.timezone'))->format('H:i') : '—' }}</td><td>{{ $day->check_out_at ? \Illuminate\Support\Carbon::parse($day->check_out_at)->timezone(config('hr.timezone'))->format('H:i') : '—' }}</td><td>{{ __('hr_attendance.'.$day->status) }}</td></tr>@endforeach</tbody></table></div>@else<p class="text-muted">{{ __('hr-employee.no_attendance_records') }}</p>@endif
                                    @else
                                        @if($auditEntries->isNotEmpty())<div class="table-responsive"><table class="table table-hover"><thead><tr><th>{{ __('hr-employee.activity') }}</th><th>{{ __('hr-employee.date') }}</th></tr></thead><tbody>@foreach($auditEntries as $entry)@php($auditLabel = match($entry->action) {'employee.create' => __('hr-employee.activity_employee_created'), 'employee.update' => __('hr-employee.activity_employee_updated'), 'employee.delete' => __('hr-employee.activity_employee_deleted'), default => $entry->action})<tr><td>{{ $auditLabel }}</td><td>{{ \Illuminate\Support\Carbon::parse($entry->created_at)->timezone(config('hr.timezone'))->format('Y-m-d H:i') }}</td></tr>@endforeach</tbody></table></div><p class="text-muted">{{ __('hr-employee.activity_log_scope') }}</p>@else<p class="text-muted">{{ __('hr-employee.no_activity_records') }}</p>@endif
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>
                @else
                    <div class="panel panel-flat"><div class="panel-body text-center text-muted p-30">{{ __('hr-employee.no_employees') }}</div></div>
                @endif
            </div>
        </div>
      </div>
    </div>
</section>

@push('styles')
<style>
    .employee-list-panel .panel-heading { padding-bottom: 10px; }
    .employee-list-heading { display: flex; align-items: center; justify-content: space-between; gap: 8px; }
    .employee-list-panel .table td { cursor: pointer; vertical-align: middle; }
    .sidebar-content.employee-list-panel { min-height: 70vh; }
    .employee-list-table .media-left { padding-right: 12px; }
    .employee-avatar { width: 42px; height: 42px; object-fit: cover; }
    .employee-list-table .media-body > span, .employee-list-table .media-body > a { display: block; }
    .employee-list-table tr.active { background-color: #f5f5f5; }
    .employee-list-table tr:focus { outline: 2px solid #4da6e8; outline-offset: -2px; }
    .employee-profile-avatar { width: 200px; height: 200px; margin: 0 auto; overflow: hidden; border-radius: 50%; background: #f5f5f5; }
    .employee-profile-avatar img { width: 100%; height: 100%; object-fit: cover; }
    .employee-profile-heading { display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; }
    .employee-summary-list .list-group-item { padding-left: 20px; }
    .employee-summary-list .list-group-item i { width: 22px; color: #777; }
    .employee-profile-panel .nav-tabs > li > button { padding: 12px 15px; border: 0; color: inherit; }
    .employee-profile-panel .nav-tabs > li.active > button { color: #333; background: #fff; border: 1px solid #ddd; border-bottom-color: #fff; border-radius: 4px 4px 0 0; }
    @media (max-width: 767px) {
        .sidebar-content.employee-list-panel { height: auto; min-height: 0; }
        .employee-profile-heading { flex-wrap: wrap; }
        .employee-profile-avatar { width: 140px; height: 140px; }
        .employee-profile-panel .nav-tabs { display: flex; overflow-x: auto; white-space: nowrap; }
    }
</style>
@endpush
