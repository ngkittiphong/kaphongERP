<x-hr-layout :title="__('hr-device.people').' · '.$device->name">
    @if($errors->any())
        <div class="alert alert-danger" role="alert"><ul>
            @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
        </ul></div>
    @endif
    <p><a class="btn btn-default" href="{{ route('hr.devices.show', $device) }}">{{ __('hr-device.device_details') }}</a></p>
    @if($device->default_access_plan)
        <p>{{ __('hr-device.access_summary', $device->default_access_plan) }}</p>
    @endif

    <section class="panel panel-flat">
        <div class="panel-heading"><h2 class="panel-title">{{ __('hr-device.device_users') }}</h2></div>
        <div class="panel-body table-responsive">
            <a class="btn btn-default" href="{{ route('hr.devices.people', [$device, 'load' => 1, 'employee' => $search]) }}">
                {{ __('hr-device.load_device_users') }}
            </a>
            @if($readFailed)
                <p role="alert">{{ __('hr-device.operation_failed') }}</p>
            @elseif(request()->boolean('load'))
                <table class="table table-striped">
                    <thead><tr><th>{{ __('hr-device.external_id') }}</th><th>{{ __('hr-device.employee_name') }}</th>
                        <th>{{ __('hr-device.status') }}</th><th>{{ __('hr-device.mapping_status') }}</th></tr></thead>
                    <tbody>
                    @foreach($remote['users'] as $person)
                        @continue(($person['protected'] ?? false) || $person['external_employee_id'] === '888888')
                        <tr>
                            <td>{{ $person['external_employee_id'] }}</td><td>{{ $person['name'] }}</td>
                            <td>{{ __('hr-device.'.($person['active'] ? 'active' : 'inactive')) }}</td>
                            <td>{{ __('hr-device.'.($claimed->contains($person['external_employee_id']) ? 'mapped' : 'unknown')) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                @if($offset > 0)
                    <a class="btn btn-default" href="{{ request()->fullUrlWithQuery(['offset' => max(0, $offset - 25)]) }}">{{ __('hr-device.previous') }}</a>
                @endif
                @if($remote['next_offset'] !== null)
                    <a class="btn btn-default" href="{{ request()->fullUrlWithQuery(['offset' => $remote['next_offset']]) }}">{{ __('hr-device.next') }}</a>
                @endif
            @endif
        </div>
    </section>

    <section class="panel panel-flat">
        <div class="panel-heading"><h2 class="panel-title">{{ __('hr-device.mappings') }}</h2></div>
        <div class="panel-body table-responsive">
            <table class="table table-striped">
                <thead><tr><th>{{ __('hr-device.external_id') }}</th><th>{{ __('hr-device.employee_name') }}</th>
                    <th>{{ __('hr-device.status') }}</th><th>{{ __('hr-device.last_sync') }}</th><th>{{ __('hr-device.operation') }}</th></tr></thead>
                <tbody>
                @forelse($mappings as $link)
                    <tr>
                        <td>{{ $link->external_employee_id }}</td>
                        <td>{{ $link->employee->employee_code }} · {{ $link->employee->first_name_en }} {{ $link->employee->last_name_en }}</td>
                        <td>
                            {{ __('hr-device.mapping_'.$link->sync_status) }}
                            @if($link->last_error === 'access_plan_unconfirmed')
                                <br>{{ __('hr-device.access_plan_unconfirmed') }}
                            @endif
                        </td>
                        <td>{{ $link->last_synced_at?->setTimezone($device->timezone)->format('Y-m-d H:i:s') ?? '—' }}</td>
                        <td>
                            @can('hr.employees.sync')
                                <form method="POST" action="{{ route('hr.devices.people.sync', $device) }}" class="inline-block">
                                    @csrf
                                    <input type="hidden" name="employee_id" value="{{ $link->employee_id }}">
                                    <button type="submit" class="btn btn-default">{{ __('hr-device.sync_employee') }}</button>
                                </form>
                            @endcan
                            @can('hr.enrollment.manage')
                                @unless($link->employee->trashed())
                                    <a class="btn btn-default" href="{{ route('hr.devices.people.enrollment', [$device, $link]) }}">{{ __('hr-device.enrollment') }}</a>
                                @endunless
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5">{{ __('hr-common.no_results') }}</td></tr>
                @endforelse
                </tbody>
            </table>
            {{ $mappings->links() }}
        </div>
    </section>

    @can('hr.employees.sync')
        @include('hr.devices.people-actions')
    @endcan
</x-hr-layout>
