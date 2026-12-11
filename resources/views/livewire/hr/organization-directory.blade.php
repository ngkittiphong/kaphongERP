<section>
    <h1>{{ __('hr-employee.departments_and_positions') }}</h1>
    <label for="companyId">{{ __('hr-employee.company') }}</label>
    <select id="companyId" wire:model.live="companyId">
        @foreach($companies as $company)
            <option value="{{ $company->id }}">{{ $company->company_name_en }}</option>
        @endforeach
    </select>

    @can('hr.organization.manage')
        <button type="button" wire:click="startCreate('department')">{{ __('hr-employee.add_department') }}</button>
        <button type="button" wire:click="startCreate('position')">{{ __('hr-employee.add_position') }}</button>
    @endcan

    @if($showForm && auth()->user()->can('hr.organization.manage'))
        <form wire:submit="save">
            <h2>{{ $recordId ? __('hr-employee.edit') : __('hr-employee.add') }} {{ __('hr-employee.'.$kind) }}</h2>
            <label for="nameEn">{{ __('hr-employee.name_en') }}</label>
            <input id="nameEn" type="text" wire:model="nameEn" required>
            @error('nameEn') <p role="alert">{{ $message }}</p> @enderror
            <label for="nameTh">{{ __('hr-employee.name_th') }}</label>
            <input id="nameTh" type="text" wire:model="nameTh">
            @error('nameTh') <p role="alert">{{ $message }}</p> @enderror
            <label for="code">{{ __('hr-employee.code') }}</label>
            <input id="code" type="text" wire:model="code">
            @error('code') <p role="alert">{{ $message }}</p> @enderror
            <label><input type="checkbox" wire:model="active"> {{ __('hr-employee.active') }}</label>
            <button type="submit">{{ __('hr-employee.save') }}</button>
            <button type="button" wire:click="$set('showForm', false)">{{ __('hr-employee.cancel') }}</button>
        </form>
    @endif

    <h2>{{ __('hr-employee.departments') }}</h2>
    <table>
        <thead><tr><th>{{ __('hr-employee.code') }}</th><th>{{ __('hr-employee.name') }}</th><th>{{ __('hr-employee.status') }}</th>@can('hr.organization.manage')<th>{{ __('hr-employee.actions') }}</th>@endcan</tr></thead>
        <tbody>
        @foreach($departments as $department)
            <tr wire:key="department-{{ $department->id }}">
                <td>{{ $department->code }}</td><td>{{ app()->getLocale() === 'th' ? ($department->name_th ?: $department->name_en) : $department->name_en }}</td><td>{{ $department->active ? __('hr-employee.active') : __('hr-employee.inactive') }}</td>
                @can('hr.organization.manage')<td><button type="button" wire:click="edit('department', {{ $department->id }})">{{ __('hr-employee.edit') }}</button><button type="button" wire:click="delete('department', {{ $department->id }})" wire:confirm="{{ __('hr-employee.delete_department') }}">{{ __('hr-employee.delete') }}</button></td>@endcan
            </tr>
        @endforeach
        </tbody>
    </table>

    <h2>{{ __('hr-employee.positions') }}</h2>
    <table>
        <thead><tr><th>{{ __('hr-employee.code') }}</th><th>{{ __('hr-employee.title') }}</th><th>{{ __('hr-employee.status') }}</th>@can('hr.organization.manage')<th>{{ __('hr-employee.actions') }}</th>@endcan</tr></thead>
        <tbody>
        @foreach($positions as $position)
            <tr wire:key="position-{{ $position->id }}">
                <td>{{ $position->code }}</td><td>{{ app()->getLocale() === 'th' ? ($position->title_th ?: $position->title_en) : $position->title_en }}</td><td>{{ $position->active ? __('hr-employee.active') : __('hr-employee.inactive') }}</td>
                @can('hr.organization.manage')<td><button type="button" wire:click="edit('position', {{ $position->id }})">{{ __('hr-employee.edit') }}</button><button type="button" wire:click="delete('position', {{ $position->id }})" wire:confirm="{{ __('hr-employee.delete_position') }}">{{ __('hr-employee.delete') }}</button></td>@endcan
            </tr>
        @endforeach
        </tbody>
    </table>
</section>
