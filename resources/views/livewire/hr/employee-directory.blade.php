<section>
    <div class="d-flex justify-content-between align-items-center">
        <h1>{{ __('hr-employee.employees') }}</h1>
        @can('hr.employees.manage')<button type="button" wire:click="startCreate">{{ __('hr-employee.add_employee') }}</button>@endcan
    </div>
    <div class="row g-2 mb-3">
        <div class="col"><label for="employeeSearch">{{ __('hr-employee.search') }}</label><input id="employeeSearch" type="search" wire:model.live.debounce.300ms="search"></div>
        <div class="col"><label for="filterBranch">{{ __('hr-employee.branch') }}</label><select id="filterBranch" wire:model.live="filterBranchId"><option value="">{{ __('hr-employee.all_branches') }}</option>@foreach($branches as $branch)<option value="{{ $branch->id }}">{{ $branch->name_en ?: $branch->name_th }}</option>@endforeach</select></div>
        <div class="col"><label for="filterDepartment">{{ __('hr-employee.department') }}</label><select id="filterDepartment" wire:model.live="filterDepartmentId"><option value="">{{ __('hr-employee.all_departments') }}</option>@foreach($departments as $department)<option value="{{ $department->id }}">{{ $department->name_en }}</option>@endforeach</select></div>
        <div class="col"><label for="filterStatus">{{ __('hr-employee.employment_status') }}</label><select id="filterStatus" wire:model.live="filterStatus"><option value="">{{ __('hr-employee.all_statuses') }}</option><option value="active">{{ __('hr-employee.active') }}</option><option value="inactive">{{ __('hr-employee.inactive') }}</option><option value="terminated">{{ __('hr-employee.terminated') }}</option></select></div>
    </div>

    @if($showForm && auth()->user()->can('hr.employees.manage'))
        <form wire:submit="save" enctype="multipart/form-data" class="card card-body mb-3">
            <h2>{{ $employeeId ? __('hr-employee.edit_employee') : __('hr-employee.add_employee') }}</h2>
            <label for="employeeCode">{{ __('hr-employee.employee_code') }}</label><input id="employeeCode" type="text" wire:model="employeeCode" required>@error('employeeCode')<p role="alert">{{ $message }}</p>@enderror
            <label for="firstNameEn">{{ __('hr-employee.first_name_en') }}</label><input id="firstNameEn" type="text" wire:model="firstNameEn" required>@error('firstNameEn')<p role="alert">{{ $message }}</p>@enderror
            <label for="lastNameEn">{{ __('hr-employee.last_name_en') }}</label><input id="lastNameEn" type="text" wire:model="lastNameEn" required>@error('lastNameEn')<p role="alert">{{ $message }}</p>@enderror
            <label for="firstNameTh">{{ __('hr-employee.first_name_th') }}</label><input id="firstNameTh" type="text" wire:model="firstNameTh">
            <label for="lastNameTh">{{ __('hr-employee.last_name_th') }}</label><input id="lastNameTh" type="text" wire:model="lastNameTh">
            <label for="branchId">{{ __('hr-employee.branch') }}</label><select id="branchId" wire:model.live="branchId" required><option value="">{{ __('hr-employee.select_branch') }}</option>@foreach($branches as $branch)<option value="{{ $branch->id }}">{{ $branch->name_en ?: $branch->name_th }}</option>@endforeach</select>@error('branchId')<p role="alert">{{ $message }}</p>@enderror
            <label for="departmentId">{{ __('hr-employee.department') }}</label><select id="departmentId" wire:model="departmentId"><option value="">{{ __('hr-employee.none') }}</option>@foreach($departments->where('company_id', $branches->firstWhere('id', (int)$branchId)?->company_id) as $department)<option value="{{ $department->id }}">{{ $department->name_en }}</option>@endforeach</select>
            <label for="positionId">{{ __('hr-employee.position') }}</label><select id="positionId" wire:model="positionId"><option value="">{{ __('hr-employee.none') }}</option>@foreach($positions->where('company_id', $branches->firstWhere('id', (int)$branchId)?->company_id) as $position)<option value="{{ $position->id }}">{{ $position->title_en }}</option>@endforeach</select>
            <label for="userId">{{ __('hr-employee.erp_login_account') }}</label><select id="userId" wire:model="userId"><option value="">{{ __('hr-employee.none') }}</option>@foreach($users as $user)<option value="{{ $user->id }}">{{ $user->username }} ({{ $user->email }})</option>@endforeach</select>
            <label for="employmentStartDate">{{ __('hr-employee.employment_start_date') }}</label><input id="employmentStartDate" type="date" wire:model="employmentStartDate">
            <label for="employmentStatus">{{ __('hr-employee.employment_status') }}</label><select id="employmentStatus" wire:model="employmentStatus" required><option value="active">{{ __('hr-employee.active') }}</option><option value="inactive">{{ __('hr-employee.inactive') }}</option><option value="terminated">{{ __('hr-employee.terminated') }}</option></select>
            <label for="photo">{{ __('hr-employee.profile_photo') }}</label><input id="photo" type="file" accept="image/*" wire:model="photo">@error('photo')<p role="alert">{{ $message }}</p>@enderror
            <div><button type="submit">{{ __('hr-employee.save') }}</button><button type="button" wire:click="$set('showForm', false)">{{ __('hr-employee.cancel') }}</button></div>
        </form>
    @endif

    <div class="table-responsive">
        <table class="table">
            <thead><tr><th>{{ __('hr-employee.employee_code') }}</th><th>{{ __('hr-employee.employee') }}</th><th>{{ __('hr-employee.branch') }}</th><th>{{ __('hr-employee.department') }}</th><th>{{ __('hr-employee.position') }}</th><th>{{ __('hr-employee.employment_status') }}</th><th>{{ __('hr-employee.actions') }}</th></tr></thead>
            <tbody>
                @forelse($employees as $employee)
                    <tr wire:key="employee-{{ $employee->id }}">
                        <td>{{ $employee->employee_code }}</td><td><a href="{{ route('hr.employees.show', $employee) }}">{{ $employee->first_name_en }} {{ $employee->last_name_en }}</a></td>
                        <td>{{ $employee->branch->name_en ?: $employee->branch->name_th }}</td><td>{{ $employee->department?->name_en }}</td><td>{{ $employee->position?->title_en }}</td><td>{{ __('hr-employee.'.$employee->employment_status) }}</td>
                        <td>@can('hr.employees.manage')<button type="button" wire:click="edit({{ $employee->id }})">{{ __('hr-employee.edit') }}</button><button type="button" wire:click="delete({{ $employee->id }})" wire:confirm="{{ __('hr-employee.delete_employee') }}">{{ __('hr-employee.delete') }}</button>@endcan</td>
                    </tr>
                @empty
                    <tr><td colspan="7">{{ __('hr-employee.no_employees') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $employees->links() }}
</section>
