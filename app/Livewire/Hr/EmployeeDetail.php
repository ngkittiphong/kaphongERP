<?php

namespace App\Livewire\Hr;

use App\Models\Hr\Employee;
use App\Services\Hr\HrScope;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Component;

class EmployeeDetail extends Component
{
    public Employee $record;

    public function mount(int $employee, HrScope $scope): void
    {
        abort_unless(auth()->user()->can('hr.employees.view'), 403);
        $this->record = $this->visibleEmployees($scope)->with(['company', 'branch', 'department', 'position', 'user'])
            ->findOrFail($employee);
    }

    public function render()
    {
        return view('livewire.hr.employee-detail')
            ->layout('components.hr-layout', ['title' => __('hr-employee.employee_details')]);
    }

    private function visibleEmployees(HrScope $scope): Builder
    {
        return $scope->forBranches(Employee::query(), auth()->user());
    }
}
