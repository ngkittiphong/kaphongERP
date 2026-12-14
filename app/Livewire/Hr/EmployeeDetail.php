<?php

namespace App\Livewire\Hr;

use App\Models\Hr\Employee;
use App\Services\Hr\HrScope;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

class EmployeeDetail extends Component
{
    #[Locked]
    public int $employeeId;

    public function mount(int $employee): void
    {
        $this->employeeId = $employee;
    }

    public function render(HrScope $scope)
    {
        Gate::authorize('hr.employees.view');
        $record = $scope->forBranches(Employee::query(), auth()->user())
            ->with(['company', 'branch', 'department', 'position', 'user'])
            ->find($this->employeeId) ?? abort(404);

        return view('livewire.hr.employee-detail', compact('record'))
            ->layout('components.hr-layout', ['title' => __('hr-employee.employee_details')]);
    }
}
