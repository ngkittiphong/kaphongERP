<div class="pb-4">
    @include('livewire.hr.partials.attendance-filters')
    <div class="d-flex flex-wrap gap-2 mb-3">
        @can('hr.reports.export')
            <a href="{{ route('hr.reports.export', $reportFilters) }}" class="btn btn-primary">{{ __('hr_attendance.export') }}</a>
        @endcan
        <a href="{{ route('hr.reports.print', $reportFilters) }}" class="btn btn-secondary">{{ __('hr_attendance.print') }}</a>
    </div>
    @include('livewire.hr.partials.attendance-history')
    @include('livewire.hr.partials.attendance-table', ['interactive' => true, 'editable' => false])
    <div class="mt-3">{{ $rows->links() }}</div>
</div>
