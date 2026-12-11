<?php

namespace App\Livewire\Hr;

use App\Services\Hr\AttendanceQueries;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

class AttendanceReports extends Component
{
    use WithPagination;

    public array $filters = [];

    #[Locked]
    public array $applied = [];

    #[Locked]
    public ?int $historyDay = null;

    public function mount(AttendanceQueries $queries): void
    {
        Gate::authorize('hr.reports.view');
        $this->applied = $queries->filters([]);
        $this->filters = $this->applied;
    }

    public function applyFilters(AttendanceQueries $queries): void
    {
        Gate::authorize('hr.reports.view');
        $this->applied = $queries->filters($this->filters);
        $this->resetPage();
    }

    public function showHistory(int $dayId, AttendanceQueries $queries): void
    {
        Gate::authorize('hr.reports.view');
        $day = $queries->days(auth()->user())->find($dayId) ?? abort(404);
        $this->historyDay = $day->id;
        $this->resetPage('historyPage');
    }

    public function render(AttendanceQueries $queries)
    {
        Gate::authorize('hr.reports.view');
        $user = auth()->user();
        $filters = $queries->filters($this->applied);
        $report = $queries->report($user, $filters);
        $history = $this->historyDay === null ? null : $queries->days($user)->with('employee')->find($this->historyDay);
        abort_if($this->historyDay !== null && $history === null, 404);

        return view('livewire.hr.attendance-reports', $queries->options($user) + [
            'rows' => $report->orderByDesc('work_date')->orderBy('id')->paginate(25),
            'reportFilters' => $filters,
            'history' => $history,
            'corrections' => $history?->corrections()->with('actor')->latest('id')->paginate(10, pageName: 'historyPage'),
        ])->layout('components.hr-layout', ['title' => __('hr_attendance.reports')]);
    }
}
