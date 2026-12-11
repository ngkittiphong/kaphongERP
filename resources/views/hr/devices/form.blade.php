<x-hr-layout :title="$device->exists ? __('hr-device.edit') : __('hr-device.add')">
    <div class="panel panel-flat">
        <div class="panel-body">
            @if($errors->any())
                <div class="alert alert-danger" role="alert"><ul>
                    @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
                </ul>
                    @if(!$device->exists && $errors->has('host'))
                        <a href="{{ route('hr.devices', ['retired' => 1]) }}">{{ __('hr-device.retired_devices') }}</a>
                    @endif
                </div>
            @endif
            <form action="{{ $device->exists ? route('hr.devices.update', $device) : route('hr.devices.store') }}" method="POST">
                @csrf
                @if($device->exists) @method('PUT') @endif
                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="device-branch">{{ __('hr-common.branch') }}</label>
                            <select class="form-control" id="device-branch" name="branch_id" required>
                                @foreach($branches as $branch)
                                    <option value="{{ $branch->id }}" @selected(old('branch_id', $device->branch_id) == $branch->id)>
                                        {{ $branch->company->company_name_th }} / {{ $branch->name_th }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        @foreach(['name' => 120, 'location' => 180, 'timezone' => 80] as $field => $max)
                            <div class="form-group">
                                <label for="device-{{ $field }}">{{ __('hr-device.'.$field) }}</label>
                                <input class="form-control" id="device-{{ $field }}" name="{{ $field }}" value="{{ old($field, $device->$field) }}"
                                    maxlength="{{ $max }}" @required($field !== 'location')>
                            </div>
                        @endforeach
                        <input type="hidden" name="active" value="0">
                        <div class="checkbox"><label><input type="checkbox" name="active" value="1" @checked(old('active', $device->active))> {{ __('hr-device.active') }}</label></div>
                        <input type="hidden" name="automatic_sync_enabled" value="0">
                        <div class="checkbox">
                            <label><input type="checkbox" name="automatic_sync_enabled" value="1" @checked(old('automatic_sync_enabled', $device->automatic_sync_enabled))> {{ __('hr-device.automatic_sync') }}</label>
                        </div>
                        <div class="form-group">
                            <label for="device-sync-interval">{{ __('hr-device.poll_interval') }}</label>
                            <input class="form-control" id="device-sync-interval" name="sync_interval_minutes" type="number"
                                value="{{ old('sync_interval_minutes', $device->sync_interval_minutes) }}" min="1" max="1440" required>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="device-scheme">{{ __('hr-device.scheme') }}</label>
                            <select class="form-control" id="device-scheme" name="scheme">
                                @foreach(['https', 'http'] as $scheme)
                                    <option value="{{ $scheme }}" @selected(old('scheme', $device->scheme) === $scheme)>{{ strtoupper($scheme) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="device-host">{{ __('hr-device.address') }}</label>
                            <input class="form-control" id="device-host" name="host" value="{{ old('host', $device->host) }}" maxlength="253" required>
                        </div>
                        <div class="form-group">
                            <label for="device-port">{{ __('hr-device.port') }}</label>
                            <input class="form-control" type="number" id="device-port" name="port" value="{{ old('port', $device->port) }}" min="1" max="65535" required>
                        </div>
                        <div class="form-group">
                            <label for="device-user">{{ __('hr-device.device_username') }}</label>
                            <input class="form-control" id="device-user" name="device_username" maxlength="120" autocomplete="off" @required(!$device->exists)>
                            @if($device->exists)<p class="help-block">{{ __('hr-device.username_help') }}</p>@endif
                        </div>
                        <div class="form-group">
                            <label for="device-password">{{ __('hr-device.password') }}</label>
                            <input class="form-control" id="device-password" name="password" type="password" autocomplete="new-password" maxlength="512" @required(!$device->exists)>
                            @if($device->exists)<p class="help-block">{{ __('hr-device.password_help') }}</p>@endif
                        </div>
                    </div>
                </div>
                <button type="submit" class="btn btn-primary">{{ __('hr-device.save') }}</button>
                <a class="btn btn-default" href="{{ route('hr.devices') }}">{{ __('hr-device.back') }}</a>
            </form>
        </div>
    </div>
    @if($device->exists && auth()->user()->hasRole('super_admin'))
        <section class="panel panel-flat">
            <div class="panel-heading"><h2 class="panel-title">{{ __('hr-device.default_access') }}</h2></div>
            <div class="panel-body">
                <p>{{ __('hr-device.access_help') }}</p>
                <form class="form-inline" method="POST" action="{{ route('hr.devices.default-access', $device) }}">
                    @csrf
                    @method('PUT')
                    <div class="form-group">
                        <label for="access-door">{{ __('hr-device.access_door') }}</label>
                        <input id="access-door" name="door" class="form-control" type="number" min="1" max="65535"
                            value="{{ old('door', $device->default_access_plan['door'] ?? null) }}">
                    </div>
                    <div class="form-group">
                        <label for="access-template">{{ __('hr-device.access_template') }}</label>
                        <input id="access-template" name="template" class="form-control" type="number" min="1" max="65535"
                            value="{{ old('template', $device->default_access_plan['template'] ?? null) }}">
                    </div>
                    <button type="submit" class="btn btn-primary">{{ __('hr-device.save_access') }}</button>
                </form>
            </div>
        </section>
    @endif
</x-hr-layout>
