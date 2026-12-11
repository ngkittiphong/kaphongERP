@php($display = \App\Services\Hr\AttendancePresentation::class)
<div class="table-responsive">
    <table class="table table-striped align-middle">
        <thead>
            <tr>
                @foreach(['date', 'employee', 'department', 'branch', 'arrival', 'departure', 'elapsed', 'status'] as $header)
                    <th scope="col">{{ __('hr_attendance.'.$header) }}</th>
                @endforeach
                @if($interactive)<th scope="col">{{ __('hr_attendance.actions') }}</th>@endif
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $day)
                <tr wire:key="attendance-day-{{ $day->id }}">
                    <td>{{ $day->work_date }}</td>
                    <td>
                        {{ $display::employeeName($day->employee) }}
                            <small class="text-muted display-block">{{ $day->employee->employee_code }}</small>
                    </td>
                    <td>{{ $display::localized($day->employee->department?->name_en, $day->employee->department?->name_th) ?: '—' }}</td>
                    <td>{{ $display::localized($day->employee->branch?->name_en, $day->employee->branch?->name_th) ?: '—' }}</td>
                    @foreach(['in', 'out'] as $time)
                        <td>
                            {{ $display::localTime($day->{'check_'.$time.'_at'}) ?: '—' }}
                            @if($day->{'check_'.$time.'_origin'})
                                <small class="text-muted display-block">{{ __('hr_attendance.'.$day->{'check_'.$time.'_origin'}) }}</small>
                            @endif
                        </td>
                    @endforeach
                    <td>{{ $display::elapsed($day->elapsed_seconds) ?: '—' }}</td>
                    <td>
                        <span class="label label-{{ $day->status === 'complete' ? 'success' : 'warning' }}">{{ __('hr_attendance.'.$day->status) }}</span>
                        @if($day->has_correction)
                            <small class="text-muted display-block">{{ __('hr_attendance.corrected') }}</small>
                        @endif
                    </td>
                    @if($interactive)
                        <td>
                            @if($day->has_correction)
                                <button type="button" class="btn btn-xs btn-default" wire:click="showHistory({{ $day->id }})">{{ __('hr_attendance.history') }}</button>
                            @endif
                            @if($editable)
                                @can('hr.attendance.correct')
                                    <button type="button" class="btn btn-xs btn-primary" wire:click="edit({{ $day->id }})">{{ __('hr_attendance.correct') }}</button>
                                @endcan
                            @endif
                        </td>
                    @endif
                </tr>
            @empty
                <tr><td class="text-muted text-center" colspan="{{ $interactive ? 9 : 8 }}">{{ __('hr_attendance.no_records') }}</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
