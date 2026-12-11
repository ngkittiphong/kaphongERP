<x-hr-layout :title="__('hr-device.events').' · '.$device->name">
    @include('hr.devices.navigation')
    <div class="panel panel-flat">
        <div class="panel-body">
            <form class="form-inline" action="{{ route('hr.devices.events', $device) }}" method="GET">
                <label><input type="checkbox" name="unknown" value="1" @checked($unknown)> {{ __('hr-device.unknown_only') }}</label>
                <button type="submit" class="btn btn-default">{{ __('hr-common.search') }}</button>
            </form>
            <div class="table-responsive">
                <table class="table table-striped table-hover">
                    <thead><tr>
                        <th>{{ __('hr-device.event_time') }}</th><th>{{ __('hr-device.external_id') }}</th>
                        <th>{{ __('hr-device.verification_method') }}</th><th>{{ __('hr-device.event_direction') }}</th>
                        <th>{{ __('hr-device.event_source') }}</th><th>{{ __('hr-device.mapping_status') }}</th>
                    </tr></thead>
                    <tbody>
                    @forelse($events as $event)
                        <tr>
                            <td>{{ $event->occurred_at->setTimezone($device->timezone)->format('Y-m-d H:i:s') }}</td>
                            <td>{{ $event->external_employee_id }}</td>
                            <td>{{ __('hr-device.method_'.$event->method) }}</td>
                            <td>{{ $event->direction ? __('hr-device.direction_'.$event->direction) : '—' }}</td>
                            <td>{{ __('hr-device.source_'.$event->source) }}</td>
                            <td><span class="label label-{{ $event->mapping_id ? 'success' : 'warning' }}">{{ __('hr-device.'.($event->mapping_id ? 'mapped' : 'unknown')) }}</span></td>
                        </tr>
                    @empty
                        <tr><td class="text-muted text-center" colspan="6">{{ __('hr-common.no_results') }}</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            {{ $events->links() }}
        </div>
    </div>
</x-hr-layout>
