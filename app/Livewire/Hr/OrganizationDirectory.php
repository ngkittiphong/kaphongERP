<?php

namespace App\Livewire\Hr;

use App\Models\Hr\Department;
use App\Models\Hr\Position;
use App\Services\Hr\HrAudit;
use App\Services\Hr\HrScope;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Component;

class OrganizationDirectory extends Component
{
    public ?int $companyId = null;

    public string $search = '';

    public string $status = '';

    public string $kind = 'department';

    public bool $showForm = false;

    public ?int $recordId = null;

    public string $nameEn = '';

    public string $nameTh = '';

    public string $code = '';

    public bool $active = true;

    public function mount(HrScope $scope): void
    {
        abort_unless(auth()->user()->can('hr.organization.view'), 403);
        $this->companyId = $scope->companies(auth()->user())->orderBy('id')->value('id');
    }

    public function updatedCompanyId(): void
    {
        $this->resetForm();
    }

    public function startCreate(string $kind): void
    {
        abort_unless(in_array($kind, ['department', 'position'], true), 404);
        abort_unless(auth()->user()->can('hr.organization.manage'), 403);
        $this->kind = $kind;
        $this->resetForm();
        $this->showForm = true;
    }

    public function edit(string $kind, int $id, HrScope $scope): void
    {
        abort_unless(in_array($kind, ['department', 'position'], true), 404);
        abort_unless(auth()->user()->can('hr.organization.manage'), 403);
        $model = $this->modelClass($kind);
        $record = $scope->forCompanies($model::query(), auth()->user())->findOrFail($id);
        $this->kind = $kind;
        $this->recordId = $record->id;
        $this->companyId = $record->company_id;
        $this->nameEn = $kind === 'department' ? $record->name_en : $record->title_en;
        $this->nameTh = $kind === 'department' ? ($record->name_th ?? '') : ($record->title_th ?? '');
        $this->code = $record->code ?? '';
        $this->active = $record->active;
        $this->showForm = true;
    }

    public function save(HrScope $scope, HrAudit $audit): void
    {
        abort_unless(auth()->user()->can('hr.organization.manage'), 403);
        $kind = $this->kind;
        abort_unless(in_array($kind, ['department', 'position'], true), 404);
        $this->validate([
            'companyId' => ['required', 'integer'],
            'nameEn' => ['required', 'string', 'max:120'],
            'nameTh' => ['nullable', 'string', 'max:120'],
            'code' => [
                'nullable', 'string', 'max:32',
                Rule::unique($kind === 'department' ? 'hr_departments' : 'hr_positions', 'code')
                    ->where('company_id', $this->companyId)->ignore($this->recordId),
            ],
            'active' => ['boolean'],
        ]);
        $scope->authorizeCompanyManagement(auth()->user(), (int) $this->companyId);
        $class = $this->modelClass($kind);

        DB::transaction(function () use ($scope, $audit, $class, $kind) {
            $record = $this->recordId
                ? $scope->forCompanies($class::query(), auth()->user())->lockForUpdate()->findOrFail($this->recordId)
                : new $class;
            $isCreate = ! $record->exists;
            $record->fill([
                'company_id' => $this->companyId,
                $kind === 'department' ? 'name_en' : 'title_en' => trim($this->nameEn),
                $kind === 'department' ? 'name_th' : 'title_th' => $this->nameTh ?: null,
                'code' => $this->code ?: null,
                'active' => $this->active,
            ]);
            $record->save();
            $audit->write(auth()->user(), $kind.'.'.($isCreate ? 'create' : 'update'), $kind,
                $record->id, $record->company_id, null);
        });

        $this->resetForm();
        session()->flash('hr_status', __('hr-employee.saved'));
    }

    public function delete(string $kind, int $id, HrScope $scope, HrAudit $audit): void
    {
        abort_unless(in_array($kind, ['department', 'position'], true), 404);
        abort_unless(auth()->user()->can('hr.organization.manage'), 403);
        $class = $this->modelClass($kind);
        $record = $scope->forCompanies($class::query(), auth()->user())->findOrFail($id);
        $scope->authorizeCompanyManagement(auth()->user(), $record->company_id);
        abort_if($record->employees()->withTrashed()->exists(), 409, __('hr-employee.assigned_to_employees'));

        DB::transaction(function () use ($record, $audit, $kind) {
            $record->delete();
            $audit->write(auth()->user(), $kind.'.delete', $kind, $record->id, $record->company_id, null);
        });
    }

    public function render(HrScope $scope)
    {
        $companies = $scope->companies(auth()->user())->orderBy('id')->get();
        $search = trim($this->search);
        $status = in_array($this->status, ['active', 'inactive'], true) ? $this->status : null;
        $departments = $this->companyId
            ? $scope->forCompanies(Department::query(), auth()->user())->where('company_id', $this->companyId)
                ->withCount('employees')
                ->when($status !== null, fn ($query) => $query->where('active', $status === 'active'))
                ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search) {
                    $query->where('name_en', 'like', '%'.$search.'%')
                        ->orWhere('name_th', 'like', '%'.$search.'%')
                        ->orWhere('code', 'like', '%'.$search.'%');
                }))
                ->orderBy('name_en')->get()
            : collect();
        $positions = $this->companyId
            ? $scope->forCompanies(Position::query(), auth()->user())->where('company_id', $this->companyId)
                ->withCount('employees')
                ->when($status !== null, fn ($query) => $query->where('active', $status === 'active'))
                ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search) {
                    $query->where('title_en', 'like', '%'.$search.'%')
                        ->orWhere('title_th', 'like', '%'.$search.'%')
                        ->orWhere('code', 'like', '%'.$search.'%');
                }))
                ->orderBy('title_en')->get()
            : collect();

        return view('livewire.hr.organization-directory', compact('companies', 'departments', 'positions'))
            ->layout('components.hr-layout', ['title' => __('hr-employee.hr_organization')]);
    }

    private function modelClass(string $kind): string
    {
        return $kind === 'department' ? Department::class : Position::class;
    }

    private function resetForm(): void
    {
        $this->recordId = null;
        $this->nameEn = '';
        $this->nameTh = '';
        $this->code = '';
        $this->active = true;
        $this->showForm = false;
    }
}
