<x-hr-layout :title="$device->name">
    <div class="panel panel-flat">
        <div class="panel-body">
            @if($errors->any())
                <div class="alert alert-danger" role="alert"><ul>
                    @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
                </ul></div>
            @endif
            <dl class="dl-horizontal">
                <dt>{{ __('hr-common.branch') }}</dt><dd>{{ $device->branch?->name_th }}</dd>
                <dt>{{ __('hr-device.location') }}</dt><dd>{{ $device->location ?? '—' }}</dd>
                <dt>{{ __('hr-device.address') }}</dt><dd>{{ $device->scheme }} · {{ $device->host }} · {{ $device->port }}</dd>
                <dt>{{ __('hr-device.model') }}</dt><dd>{{ $device->model ?? '—' }}</dd>
                <dt>{{ __('hr-device.firmware') }}</dt><dd>{{ $device->firmware ?? '—' }}</dd>
                <dt>{{ __('hr-device.serial') }}</dt><dd>{{ $device->serial_number ?? '—' }}</dd>
                <dt>{{ __('hr-device.user_count') }}</dt><dd>{{ $device->user_count ?? '—' }}</dd>
                <dt>{{ __('hr-device.capabilities') }}</dt><dd>{{ implode(', ', array_keys(array_filter($device->capabilities ?? []))) ?: '—' }}</dd>
                <dt>{{ __('hr-device.timezone') }}</dt><dd>{{ $device->timezone }}</dd>
                <dt>{{ __('hr-device.status') }}</dt><dd>{{ __('hr-device.'.(!$device->active ? 'inactive' : ($device->online() ? 'online' : 'offline'))) }}</dd>
                <dt>{{ __('hr-device.last_contact') }}</dt><dd>{{ $device->last_seen_at?->setTimezone($device->timezone)->format('Y-m-d H:i:s') ?? '—' }}</dd>
                <dt>{{ __('hr-device.last_sync') }}</dt><dd>{{ $device->last_synced_at?->setTimezone($device->timezone)->format('Y-m-d H:i:s') ?? '—' }}</dd>
            </dl>
            @include('hr.devices.actions')
            <a class="btn btn-default" href="{{ route('hr.devices') }}">{{ __('hr-device.back') }}</a>
        </div>
    </div>
    <div class="panel panel-flat">
        <div class="panel-heading"><h2 class="panel-title">{{ __('hr-device.history') }}</h2></div>
        <div class="panel-body table-responsive">
            <table class="table table-striped">
                <thead><tr>
                    <th>{{ __('hr-device.operation') }}</th><th>{{ __('hr-device.started') }}</th><th>{{ __('hr-device.status') }}</th>
                    <th>{{ __('hr-device.received') }}</th><th>{{ __('hr-device.inserted') }}</th><th>{{ __('hr-device.failure') }}</th>
                </tr></thead>
                <tbody>
                @forelse($runs as $run)
                    <tr>
                        <td>{{ __('hr-device.operation_'.$run->operation) }}</td>
                        <td>{{ $run->started_at->setTimezone($device->timezone)->format('Y-m-d H:i:s') }}</td>
                        <td>{{ __('hr-device.'.$run->status) }}</td><td>{{ $run->received }}</td><td>{{ $run->inserted }}</td>
                        <td>{{ $run->failure_code ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6">{{ __('hr-common.no_results') }}</td></tr>
                @endforelse
                </tbody>
            </table>
            {{ $runs->links() }}
        </div>
    </div>
</x-hr-layout>
