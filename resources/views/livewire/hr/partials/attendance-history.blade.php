@if($history)
    @php($display = \App\Services\Hr\AttendancePresentation::class)
    <section class="panel panel-flat" wire:key="attendance-history-{{ $history->id }}">
        <div class="panel-heading"><h2 class="panel-title">{{ __('hr_attendance.history') }}</h2></div>
        <div class="panel-body">
            <p>{{ $display::employeeName($history->employee) }} · {{ $history->work_date }}</p>
            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            @foreach(['event_time', 'corrected_by', 'reason', 'before', 'after'] as $column)
                                <th scope="col">{{ __('hr_attendance.'.$column) }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($corrections as $entry)
                            <tr wire:key="attendance-history-entry-{{ $entry->id }}">
                                <td>{{ $display::localTime($entry->getRawOriginal('created_at')) }}</td>
                                <td>{{ $entry->actor?->username ?? '—' }}</td>
                                <td class="text-break">{{ $entry->reason }}</td>
                                @foreach(['before', 'after'] as $state)
                                    <td>
                                        {{ __('hr_attendance.arrival') }} · {{ $display::localTime($entry->{$state}['check_in_at']) ?: '—' }}<br>
                                        {{ __('hr_attendance.departure') }} · {{ $display::localTime($entry->{$state}['check_out_at']) ?: '—' }}
                                    </td>
                                @endforeach
                            </tr>
                        @empty
                            <tr><td colspan="5">{{ __('hr_attendance.no_corrections') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
                <div class="hr-pagination">{{ $corrections->links() }}</div>
            </div>
        </div>
    </section>
@endif
