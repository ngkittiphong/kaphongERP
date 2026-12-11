<section class="hr-organization-page">
    <x-hr-loading />
    <div class="panel panel-flat">
        <div class="panel-heading">
            <div class="row">
                <div class="col-sm-4">
                    <h2 class="panel-title">{{ __('hr-employee.departments_and_positions') }}</h2>
                </div>
                <div class="col-sm-4">
                    <label class="sr-only" for="companyId">{{ __('hr-employee.company') }}</label>
                    <select id="companyId" class="form-control input-sm" wire:model.live="companyId">
                        @foreach($companies as $company)
                            <option value="{{ $company->id }}">{{ $company->company_name_th ?: $company->company_name_en }}</option>
                        @endforeach
                    </select>
                </div>
                @can('hr.organization.manage')
                    <div class="col-sm-4 text-right">
                        <div class="btn-group">
                            <button type="button" class="btn btn-success btn-sm" wire:click="startCreate('department')">
                                <i class="icon-plus2" aria-hidden="true"></i> {{ __('hr-employee.add_department') }}
                            </button>
                            <button type="button" class="btn btn-default btn-sm" wire:click="startCreate('position')">
                                <i class="icon-plus2" aria-hidden="true"></i> {{ __('hr-employee.add_position') }}
                            </button>
                        </div>
                    </div>
                @endcan
            </div>
        </div>
        <div class="panel-body">
            <div class="row">
                <div class="col-sm-7">
                    <div class="form-group has-feedback has-feedback-left">
                        <label class="sr-only" for="organizationSearch">{{ __('hr-employee.search') }}</label>
                        <input id="organizationSearch" class="form-control" type="search" autocomplete="off"
                            placeholder="{{ __('hr-employee.search') }}" wire:model.live.debounce.300ms="search">
                        <div class="form-control-feedback"><i class="icon-search4" aria-hidden="true"></i></div>
                    </div>
                </div>
                <div class="col-sm-5">
                    <label class="sr-only" for="organizationStatus">{{ __('hr-employee.status') }}</label>
                    <select id="organizationStatus" class="form-control" wire:model.live="status">
                        <option value="">{{ __('hr-employee.all_statuses') }}</option>
                        <option value="active">{{ __('hr-employee.active') }}</option>
                        <option value="inactive">{{ __('hr-employee.inactive') }}</option>
                    </select>
                </div>
            </div>

            @if($showForm && auth()->user()->can('hr.organization.manage'))
                <form class="panel panel-default" wire:submit="save">
                    <div class="panel-heading"><h3 class="panel-title">{{ $recordId ? __('hr-employee.edit') : __('hr-employee.add') }} {{ __('hr-employee.'.$kind) }}</h3></div>
                    <div class="panel-body">
                        <div class="row">
                            <div class="col-sm-6 form-group">
                                <label for="nameEn">{{ __('hr-employee.name_en') }}</label>
                                <input id="nameEn" class="form-control" type="text" wire:model="nameEn" required>
                                @error('nameEn') <p class="text-danger" role="alert">{{ $message }}</p> @enderror
                            </div>
                            <div class="col-sm-6 form-group">
                                <label for="nameTh">{{ __('hr-employee.name_th') }}</label>
                                <input id="nameTh" class="form-control" type="text" wire:model="nameTh">
                                @error('nameTh') <p class="text-danger" role="alert">{{ $message }}</p> @enderror
                            </div>
                            <div class="col-sm-6 form-group">
                                <label for="code">{{ __('hr-employee.code') }}</label>
                                <input id="code" class="form-control" type="text" wire:model="code">
                                @error('code') <p class="text-danger" role="alert">{{ $message }}</p> @enderror
                            </div>
                            <div class="col-sm-6 form-group">
                                <div class="checkbox"><label><input type="checkbox" wire:model="active"> {{ __('hr-employee.active') }}</label></div>
                            </div>
                        </div>
                        <button class="btn btn-primary" type="submit" wire:loading.attr="disabled" wire:target="save">{{ __('hr-employee.save') }}</button>
                        <button class="btn btn-default" type="button" wire:click="$set('showForm', false)">{{ __('hr-employee.cancel') }}</button>
                    </div>
                </form>
            @endif
        </div>
    </div>

    <div class="row">
        @foreach([
            ['key' => 'department', 'records' => $departments, 'title' => 'departments', 'name' => 'name'],
            ['key' => 'position', 'records' => $positions, 'title' => 'positions', 'name' => 'title'],
        ] as $list)
            <div class="col-lg-6">
                <div class="panel panel-flat">
                    <div class="panel-heading"><h2 class="panel-title">{{ __('hr-employee.'.$list['title']) }} <span class="text-muted">({{ $list['records']->count() }})</span></h2></div>
                    <div class="table-responsive">
                        <table class="table table-striped table-hover">
                            <thead><tr>
                                <th scope="col">{{ __('hr-employee.code') }}</th>
                                <th scope="col">{{ __('hr-employee.'.$list['name']) }}</th>
                                <th scope="col">{{ __('hr-employee.employees') }}</th>
                                <th scope="col">{{ __('hr-employee.status') }}</th>
                                @can('hr.organization.manage')<th scope="col">{{ __('hr-employee.actions') }}</th>@endcan
                            </tr></thead>
                            <tbody>
                            @forelse($list['records'] as $record)
                                @php($localizedName = $list['key'] === 'department' ? ($record->name_th ?: $record->name_en) : ($record->title_th ?: $record->title_en))
                                <tr wire:key="{{ $list['key'] }}-{{ $record->id }}">
                                    <td>{{ $record->code ?: '—' }}</td>
                                    <td>{{ app()->getLocale() === 'th' ? $localizedName : ($list['key'] === 'department' ? $record->name_en : $record->title_en) }}</td>
                                    <td>{{ number_format($record->employees_count) }}</td>
                                    <td><span class="label label-{{ $record->active ? 'success' : 'default' }}">{{ $record->active ? __('hr-employee.active') : __('hr-employee.inactive') }}</span></td>
                                    @can('hr.organization.manage')
                                        <td class="text-nowrap">
                                            <button class="btn btn-default btn-xs" type="button" wire:click="edit('{{ $list['key'] }}', {{ $record->id }})">{{ __('hr-employee.edit') }}</button>
                                            <button class="btn btn-danger btn-xs" type="button" wire:click="delete('{{ $list['key'] }}', {{ $record->id }})" wire:confirm="{{ __('hr-employee.delete_'.$list['key']) }}">{{ __('hr-employee.delete') }}</button>
                                        </td>
                                    @endcan
                                </tr>
                            @empty
                                <tr><td class="text-muted text-center" colspan="{{ auth()->user()->can('hr.organization.manage') ? 5 : 4 }}">{{ __('hr-common.no_results') }}</td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
</section>
