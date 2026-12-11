<section class="panel panel-flat">
    <div class="panel-heading"><h2 class="panel-title">{{ __('hr-device.erp_people') }}</h2></div>
    <div class="panel-body">
        <form class="form-inline form-group" method="GET" action="{{ route('hr.devices.people', $device) }}">
            <label for="find-employee">{{ __('hr-device.employee_name') }}</label>
            <input id="find-employee" class="form-control" name="employee" type="search" value="{{ $search }}" maxlength="100">
            <button type="submit" class="btn btn-default">{{ __('hr-common.search') }}</button>
        </form>
        @if($employees->isNotEmpty())
            <form class="form-inline form-group" action="{{ route('hr.devices.people.sync', $device) }}" method="POST">
                @csrf
                <label for="single-employee">{{ __('hr-device.sync_employee') }}</label>
                <select class="form-control" id="single-employee" name="employee_id" required>
                    @foreach($employees as $employee)
                        <option value="{{ $employee->id }}">{{ $employee->employee_code }} · {{ $employee->first_name_en }} {{ $employee->last_name_en }}</option>
                    @endforeach
                </select>
                <label for="new-device-id">{{ __('hr-device.external_id_optional') }}</label>
                <input id="new-device-id" class="form-control" name="external_id" maxlength="32">
                <button type="submit" class="btn btn-primary">{{ __('hr-device.sync_employee') }}</button>
            </form>
            <form class="form-inline form-group" action="{{ route('hr.devices.people.link', $device) }}" method="POST">
                @csrf
                <label for="link-employee">{{ __('hr-device.link_employee') }}</label>
                <select class="form-control" id="link-employee" name="employee_id" required>
                    @foreach($employees as $employee)
                        <option value="{{ $employee->id }}">{{ $employee->employee_code }} · {{ $employee->first_name_en }} {{ $employee->last_name_en }}</option>
                    @endforeach
                </select>
                <label for="link-device-id">{{ __('hr-device.external_id') }}</label>
                <input id="link-device-id" class="form-control" name="external_id" maxlength="32" required>
                <button type="submit" class="btn btn-default">{{ __('hr-device.link_employee') }}</button>
            </form>
            <form action="{{ route('hr.devices.people.bulk', $device) }}" method="POST" class="form-group">
                @csrf
                <fieldset>
                    <legend>{{ __('hr-device.bulk_sync') }}</legend>
                    @foreach($employees as $employee)
                        <label class="checkbox">
                            <input type="checkbox" value="{{ $employee->id }}" name="employee_ids[]">
                            {{ $employee->employee_code }} · {{ $employee->first_name_en }} {{ $employee->last_name_en }}
                        </label>
                    @endforeach
                    <button type="submit" class="btn btn-primary">{{ __('hr-device.bulk_sync') }}</button>
                </fieldset>
            </form>
            {{ $employees->links() }}
        @endif
    </div>
</section>
@can('hr.employees.manage')
    <section class="panel panel-flat">
        <div class="panel-heading"><h2 class="panel-title">{{ __('hr-device.import_employee') }}</h2></div>
        <div class="panel-body">
            <form action="{{ route('hr.devices.people.import', $device) }}" method="POST">
                @csrf
                <div class="row">
                    @foreach(['external_id' => 32, 'employee_code' => 64, 'first_name_en' => 100, 'last_name_en' => 100, 'first_name_th' => 100, 'last_name_th' => 100] as $key => $max)
                        <div class="form-group col-md-4">
                            <label for="import-{{ $key }}">{{ __('hr-device.'.$key) }}</label>
                            <input class="form-control" id="import-{{ $key }}" name="{{ $key }}" maxlength="{{ $max }}"
                                @required(in_array($key, ['external_id', 'employee_code', 'first_name_en', 'last_name_en'], true))>
                        </div>
                    @endforeach
                    <div class="form-group col-md-4">
                        <label for="import-start">{{ __('hr-device.employment_start_date') }}</label>
                        <input class="form-control" id="import-start" type="date" name="employment_start_date">
                    </div>
                </div>
                <button type="submit" class="btn btn-primary">{{ __('hr-device.import_employee') }}</button>
            </form>
        </div>
    </section>
@endcan
