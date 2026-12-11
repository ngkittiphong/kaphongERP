<div class="hr-report-page">
    <x-hr-loading />
    @include('livewire.hr.partials.attendance-filters')
    <p class="text-muted small">{{ __('hr_attendance.elapsed_note') }}</p>
    <div class="form-group">
        @can('hr.reports.export')
            <a href="{{ route('hr.reports.export', $reportFilters) }}" class="btn btn-primary">{{ __('hr_attendance.export') }}</a>
        @endcan
        <a href="{{ route('hr.reports.print', $reportFilters) }}" class="btn btn-default">{{ __('hr_attendance.print') }}</a>
    </div>
    @include('livewire.hr.partials.attendance-history')
    @include('livewire.hr.partials.attendance-table', ['interactive' => true, 'editable' => false])
    <div class="hr-pagination">{{ $rows->links() }}</div>
</div>
