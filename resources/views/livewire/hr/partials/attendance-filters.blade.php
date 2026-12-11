@php($display = \App\Services\Hr\AttendancePresentation::class)
<form class="card mb-3" wire:submit="applyFilters">
    <div class="card-body">
        <div class="row g-3 align-items-end">
            <div class="col-sm-6 col-lg-3">
                <label for="attendance-period" class="form-label">{{ __('hr_attendance.period') }}</label>
                <select id="attendance-period" class="form-select" wire:model.live="filters.period">
                    @foreach(['daily', 'monthly', 'range'] as $period)
                        <option value="{{ $period }}">{{ __('hr_attendance.'.$period) }}</option>
                    @endforeach
                </select>
                @error('period')<span class="text-danger">{{ $message }}</span>@enderror
            </div>
            <div class="col-sm-6 col-lg-3">
                <label for="attendance-from" class="form-label">{{ __('hr_attendance.'.(($filters['period'] ?? '') === 'range' ? 'from' : 'date')) }}</label>
                <input id="attendance-from" class="form-control" type="date" wire:model="filters.from" required>
                @error('from')<span class="text-danger">{{ $message }}</span>@enderror
            </div>
            @if(($filters['period'] ?? '') === 'range')
                <div class="col-sm-6 col-lg-3">
                    <label for="attendance-to" class="form-label">{{ __('hr_attendance.to') }}</label>
                    <input id="attendance-to" class="form-control" type="date" wire:model="filters.to" required>
                    @error('to')<span class="text-danger">{{ $message }}</span>@enderror
                </div>
            @endif
            @foreach([
                'employee' => $employees->mapWithKeys(fn ($model) => [$model->id => $model->employee_code.' · '.$display::employeeName($model)]),
                'department' => $departments->mapWithKeys(fn ($model) => [$model->id => $display::localized($model->name_en, $model->name_th)]),
                'branch' => $branches->mapWithKeys(fn ($model) => [$model->id => $display::localized($model->name_en, $model->name_th)]),
                'device' => $devices->pluck('name', 'id'),
                'status' => collect(['complete', 'missing_in', 'missing_out'])->mapWithKeys(fn ($key) => [$key => __('hr_attendance.'.$key)]),
            ] as $filter => $options)
                <div class="col-sm-6 col-lg-3" wire:key="attendance-filter-{{ $filter }}">
                    <label class="form-label" for="attendance-{{ $filter }}">{{ __('hr_attendance.'.$filter) }}</label>
                    <select class="form-select" id="attendance-{{ $filter }}" wire:model="filters.{{ $filter }}">
                        <option value="">{{ __('hr_attendance.all') }}</option>
                        @foreach($options as $value => $text)
                            <option value="{{ $value }}">{{ $text }}</option>
                        @endforeach
                    </select>
                    @error($filter)<span class="text-danger">{{ $message }}</span>@enderror
                </div>
            @endforeach
            <div class="col-auto">
                <button class="btn btn-primary" type="submit">{{ __('hr_attendance.apply') }}</button>
            </div>
        </div>
    </div>
</form>
