<?php

namespace App\Livewire\Hr;

use App\Models\Hr\Department;
use App\Models\Hr\Employee;
use App\Models\Hr\Position;
use App\Models\User;
use App\Services\Hr\AttendanceQueries;
use App\Services\Hr\HrAudit;
use App\Services\Hr\HrScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

class EmployeeDirectory extends Component
{
    use WithFileUploads, WithPagination;

    #[Locked]
    public ?int $employeeId = null;

    public ?int $selectedEmployeeId = null;

    public string $activeTab = 'profile';

    public ?int $branchId = null;

    public ?int $departmentId = null;

    public ?int $positionId = null;

    public ?int $userId = null;

    public string $employeeCode = '';

    public string $firstNameEn = '';

    public string $lastNameEn = '';

    public string $firstNameTh = '';

    public string $lastNameTh = '';

    public ?string $employmentStartDate = null;

    public string $employmentStatus = 'active';

    public $photo;

    public string $search = '';

    public ?int $filterBranchId = null;

    public ?int $filterDepartmentId = null;

    public string $filterStatus = '';

    public bool $showForm = false;

    public function boot(): void
    {
        Gate::authorize('hr.employees.view');
    }

    public function hydrate(HrScope $scope): void
    {
        if ($this->employeeId !== null) {
            Gate::authorize('hr.employees.manage');
            abort_unless($this->visibleEmployees($scope)->whereKey($this->employeeId)->exists(), 404);
        }
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function selectEmployee(int $id, HrScope $scope): void
    {
        $employee = $this->visibleEmployees($scope)->findOrFail($id);
        $this->selectedEmployeeId = $employee->id;
        $this->activeTab = 'profile';
        $this->showForm = false;
    }

    public function selectTab(string $tab): void
    {
        abort_unless(in_array($tab, ['profile', 'employment', 'biometric', 'devices', 'attendance', 'activity'], true), 404);
        abort_if($tab === 'attendance' && ! auth()->user()->can('hr.attendance.view'), 403);
        abort_if($tab === 'devices' && ! auth()->user()->can('hr.devices.view'), 403);
        $this->activeTab = $tab;
    }

    public function startCreate(): void
    {
        abort_unless(auth()->user()->can('hr.employees.manage'), 403);
        $this->resetForm();
        $this->showForm = true;
    }

    public function edit(int $id, HrScope $scope): void
    {
        abort_unless(auth()->user()->can('hr.employees.manage'), 403);
        $employee = $this->visibleEmployees($scope)->findOrFail($id);
        $this->selectedEmployeeId = $employee->id;
        $this->employeeId = $employee->id;
        $this->branchId = $employee->branch_id;
        $this->departmentId = $employee->department_id;
        $this->positionId = $employee->position_id;
        $this->userId = $employee->user_id;
        $this->employeeCode = $employee->employee_code;
        $this->firstNameEn = $employee->first_name_en;
        $this->lastNameEn = $employee->last_name_en;
        $this->firstNameTh = $employee->first_name_th ?? '';
        $this->lastNameTh = $employee->last_name_th ?? '';
        $this->employmentStartDate = $employee->employment_start_date?->format('Y-m-d');
        $this->employmentStatus = $employee->employment_status;
        $this->showForm = true;
    }

    public function save(HrScope $scope, HrAudit $audit): void
    {
        abort_unless(auth()->user()->can('hr.employees.manage'), 403);
        $this->validate([
            'branchId' => ['required', 'integer'],
            'departmentId' => ['nullable', 'integer'],
            'positionId' => ['nullable', 'integer'],
            'userId' => ['nullable', 'integer', Rule::exists('users', 'id')->whereNull('deleted_at')],
            'employeeCode' => ['required', 'string', 'max:64', Rule::unique('hr_employees', 'employee_code')
                ->where('company_id', $this->companyForBranch($scope, $this->branchId))->ignore($this->employeeId)],
            'firstNameEn' => ['required', 'string', 'max:100'],
            'lastNameEn' => ['required', 'string', 'max:100'],
            'firstNameTh' => ['nullable', 'string', 'max:100'],
            'lastNameTh' => ['nullable', 'string', 'max:100'],
            'employmentStartDate' => ['nullable', 'date'],
            'employmentStatus' => ['required', Rule::in(['active', 'inactive', 'terminated'])],
            'photo' => ['bail', 'nullable', 'image', 'mimes:jpg,jpeg,png,gif,bmp,webp', 'max:5120', 'dimensions:min_width=1,min_height=1'],
        ]);
        $branch = $scope->branches(auth()->user())->findOrFail($this->branchId);
        $this->assertOrganization($scope, $branch->company_id);
        foreach ([[$this->departmentId, Department::class], [$this->positionId, Position::class]] as [$id, $class]) {
            if ($id !== null) {
                abort_unless($scope->forCompanies($class::query(), auth()->user())->where('company_id', $branch->company_id)->whereKey($id)->exists(), 422);
            }
        }

        $newPhotoPath = $this->photo?->store('hr/employees', 'local');
        $oldPhotoPath = null;
        $savedEmployeeId = null;
        try {
            DB::transaction(function () use ($scope, $audit, $branch, $newPhotoPath, &$oldPhotoPath, &$savedEmployeeId) {
                $employee = $this->employeeId
                    ? $this->visibleEmployees($scope)->lockForUpdate()->findOrFail($this->employeeId)
                    : new Employee;
                $creating = ! $employee->exists;
                $oldPhotoPath = $newPhotoPath ? $employee->photo_path : null;
                $employee->fill([
                    'company_id' => $branch->company_id,
                    'branch_id' => $branch->id,
                    'department_id' => $this->departmentId,
                    'position_id' => $this->positionId,
                    'user_id' => $this->userId,
                    'employee_code' => trim($this->employeeCode),
                    'first_name_en' => trim($this->firstNameEn),
                    'last_name_en' => trim($this->lastNameEn),
                    'first_name_th' => $this->firstNameTh ?: null,
                    'last_name_th' => $this->lastNameTh ?: null,
                    'employment_start_date' => $this->employmentStartDate ?: null,
                    'employment_status' => $this->employmentStatus,
                    'photo_path' => $newPhotoPath ?? $employee->photo_path,
                ]);
                $employee->save();
                $savedEmployeeId = $employee->id;
                $audit->write(auth()->user(), $creating ? 'employee.create' : 'employee.update', 'employee',
                    $employee->id, $employee->company_id, $employee->branch_id);
            });
        } catch (\Throwable $exception) {
            if ($newPhotoPath) {
                Storage::disk('local')->delete($newPhotoPath);
            }
            throw $exception;
        }
        if ($oldPhotoPath) {
            Storage::disk('local')->delete($oldPhotoPath);
        }
        $this->resetForm();
        $this->selectedEmployeeId = $savedEmployeeId;
        $this->activeTab = 'profile';
        session()->flash('hr_status', __('hr-employee.saved'));
    }

    public function delete(int $id, HrScope $scope, HrAudit $audit): void
    {
        abort_unless(auth()->user()->can('hr.employees.manage'), 403);
        $employee = $this->visibleEmployees($scope)->find($id) ?? abort(404);
        DB::transaction(function () use ($employee, $audit) {
            $employee->delete();
            $audit->write(auth()->user(), 'employee.delete', 'employee', $employee->id,
                $employee->company_id, $employee->branch_id);
        });
        if ($employee->photo_path) {
            Storage::disk('local')->delete($employee->photo_path);
        }
        if ($this->selectedEmployeeId === $employee->id) {
            $this->selectedEmployeeId = null;
        }
        if ($this->employeeId === $employee->id) {
            $this->resetForm();
        }
    }

    public function render(HrScope $scope)
    {
        $branches = $scope->branches(auth()->user())->with('company')->orderBy('company_id')->orderBy('name_en')->get();
        $companyIds = $branches->pluck('company_id')->unique();
        $departments = $scope->forCompanies(Department::query(), auth()->user())->whereIn('company_id', $companyIds)->active()->orderBy('name_en')->get();
        $positions = $scope->forCompanies(Position::query(), auth()->user())->whereIn('company_id', $companyIds)->active()->orderBy('title_en')->get();
        $users = auth()->user()->can('hr.employees.manage')
            ? User::query()->select(['id', 'username', 'email'])->orderBy('username')->get()
            : collect();
        $employees = $this->visibleEmployees($scope)
            ->with(['branch', 'department', 'position', 'user.profile'])
            ->when($this->filterBranchId, fn (Builder $query) => $query->where('branch_id', $this->filterBranchId))
            ->when($this->filterDepartmentId, fn (Builder $query) => $query->where('department_id', $this->filterDepartmentId))
            ->when($this->filterStatus !== '', fn (Builder $query) => $query->where('employment_status', $this->filterStatus))
            ->when(trim($this->search) !== '', fn (Builder $query) => $query->where(function (Builder $search) {
                $term = '%'.trim($this->search).'%';
                $search->where('employee_code', 'like', $term)->orWhere('first_name_en', 'like', $term)
                    ->orWhere('last_name_en', 'like', $term)->orWhere('first_name_th', 'like', $term)
                    ->orWhere('last_name_th', 'like', $term);
            }))
            ->orderBy('employee_code')->paginate(20);

        $selectedEmployee = $this->selectedEmployeeId
            ? $this->visibleEmployees($scope)->with(['branch', 'department', 'position', 'user.profile'])->find($this->selectedEmployeeId)
            : null;
        $selectedEmployee ??= $employees->first();
        if ($selectedEmployee) {
            $this->selectedEmployeeId = $selectedEmployee->id;
        }

        $deviceMappings = $selectedEmployee && auth()->user()->can('hr.devices.view')
            ? $selectedEmployee->deviceMappings()->with('device')
                ->whereHas('device', fn (Builder $query) => $scope->forBranches($query, auth()->user()))->get()
            : collect();

        $attendanceDays = $selectedEmployee && auth()->user()->can('hr.attendance.view')
            ? app(AttendanceQueries::class)->days(auth()->user())->where('employee_id', $selectedEmployee->id)
                ->orderByDesc('work_date')->limit(10)->get()
            : collect();
        $auditEntries = $selectedEmployee
            ? DB::table('hr_audit_entries')->where('subject_type', 'employee')->where('subject_id', $selectedEmployee->id)
                ->orderByDesc('created_at')->limit(10)->get()
            : collect();

        return view('livewire.hr.employee-directory', compact('branches', 'departments', 'positions', 'users', 'employees', 'selectedEmployee', 'deviceMappings', 'attendanceDays', 'auditEntries'))
            ->layout('components.hr-layout', ['title' => __('hr-employee.employees')]);
    }

    private function visibleEmployees(HrScope $scope): Builder
    {
        return $scope->forBranches(Employee::query(), auth()->user());
    }

    private function companyForBranch(HrScope $scope, ?int $branchId): ?int
    {
        return $branchId ? $scope->branches(auth()->user())->whereKey($branchId)->value('company_id') : null;
    }

    private function assertOrganization(HrScope $scope, int $companyId): void
    {
        $scope->companies(auth()->user())->findOrFail($companyId);
    }

    private function resetForm(): void
    {
        $this->reset(['employeeId', 'branchId', 'departmentId', 'positionId', 'userId', 'employeeCode',
            'firstNameEn', 'lastNameEn', 'firstNameTh', 'lastNameTh', 'employmentStartDate', 'photo']);
        $this->employmentStatus = 'active';
        $this->showForm = false;
    }
}
