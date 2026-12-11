<?php

namespace App\Services\Hr;

use App\Models\Hr\AttendanceDay;
use App\Models\Hr\AttendanceEvent;
use App\Models\Hr\Department;
use App\Models\Hr\Device;
use App\Models\Hr\Employee;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Validator;

final class AttendanceQueries
{
    public function __construct(private HrScope $scope) {}

    public function employees(User $user): Builder
    {
        return $this->scope->forCompanies($this->scope->forBranches(Employee::query()->withTrashed(), $user), $user);
    }

    public function devices(User $user): Builder
    {
        return $this->scope->forCompanies($this->scope->forBranches(Device::query()->withTrashed(), $user), $user);
    }

    public function days(User $user): Builder
    {
        return AttendanceDay::query()
            ->whereIn('employee_id', $this->employees($user)->select('hr_employees.id'))
            ->whereNotExists(function ($sources) use ($user) {
                $sources->selectRaw('1')->from('hr_attendance_day_sources as sources')
                    ->whereColumn('sources.attendance_day_id', 'hr_attendance_days.id')
                    ->where(function ($outside) use ($user) {
                        $outside->whereNotIn('sources.branch_id', $this->scope->branches($user)->select('branches.id'))
                            ->orWhereNotIn('sources.company_id', $this->scope->companies($user)->select('companies.id'));
                    });
            });
    }

    public function recentEvents(User $user): Builder
    {
        $matches = fn ($query) => $query->selectRaw('1')->from('hr_device_employees as identities')
            ->whereColumn('identities.device_id', 'hr_attendance_events.device_id')
            ->whereColumn('identities.external_employee_id', 'hr_attendance_events.external_employee_id');

        return $this->scope->forCompanies($this->scope->forBranches(AttendanceEvent::query(), $user), $user)
            ->where(function (Builder $query) use ($matches, $user) {
                $query->whereNotExists($matches)
                    ->orWhereExists(fn ($mapped) => $matches($mapped)
                        ->whereIn('identities.employee_id', $this->employees($user)->select('hr_employees.id')));
            });
    }

    public function filters(array $input): array
    {
        $now = CarbonImmutable::now(config('hr.timezone', 'Asia/Bangkok'));

        $values = Validator::make($input + ['period' => 'daily'], [
            'period' => ['required', 'in:daily,monthly,range'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['exclude_unless:period,range', 'required_if:period,range', 'date_format:Y-m-d', 'after_or_equal:from'],
            'employee' => ['nullable', 'integer', 'min:1'],
            'department' => ['nullable', 'integer', 'min:1'],
            'branch' => ['nullable', 'integer', 'min:1'],
            'device' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', 'in:complete,missing_in,missing_out'],
        ])->validate();

        $start = CarbonImmutable::parse($values['from'] ?? $now->toDateString(), $now->timezone);
        $values['from'] = match ($values['period']) {
            'monthly' => $start->startOfMonth()->toDateString(),
            default => $start->toDateString(),
        };
        $values['to'] = match ($values['period']) {
            'monthly' => $start->endOfMonth()->toDateString(),
            'range' => $values['to'] ?? $values['from'],
            default => $values['from'],
        };

        return $values;
    }

    public function report(User $user, array $filters): Builder
    {
        $employeeFields = ['employee' => 'hr_employees.id', 'department' => 'department_id', 'branch' => 'branch_id'];

        return $this->days($user)
            ->whereBetween('work_date', [$filters['from'], $filters['to']])
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->whereHas('employee', function (Builder $query) use ($employeeFields, $filters) {
                foreach ($employeeFields as $key => $column) {
                    $query->when($filters[$key] ?? null, fn (Builder $same, $id) => $same->where($column, $id));
                }
            })
            ->when($filters['device'] ?? null, fn (Builder $query, $device) => $query
                ->whereExists(fn ($sources) => $sources->selectRaw('1')->from('hr_attendance_day_sources as sources')
                    ->whereColumn('sources.attendance_day_id', 'hr_attendance_days.id')->where('sources.device_id', $device)))
            ->with(['employee.branch', 'employee.department' => fn ($departments) => $departments->withTrashed()]);
    }

    public function options(User $user): array
    {
        return [
            'employees' => $this->employees($user)->orderBy('employee_code')->get([
                'id', 'employee_code', 'first_name_en', 'last_name_en', 'first_name_th', 'last_name_th',
            ]),
            'departments' => $this->scope->forCompanies(Department::withTrashed(), $user)->orderBy('code')
                ->get(['id', 'name_en', 'name_th']),
            'branches' => $this->scope->branches($user)->orderBy('branch_code')->get(['id', 'name_en', 'name_th']),
            'devices' => $this->devices($user)->orderBy('name')->get(['id', 'name']),
        ];
    }
}
