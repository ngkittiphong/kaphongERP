<?php

namespace App\Livewire\Hr;

use App\Services\Hr\AttendanceCorrections;
use App\Services\Hr\AttendancePresentation;
use App\Services\Hr\AttendanceQueries;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

class AttendanceRegister extends Component
{
    use WithPagination;

    public array $filters = [];

    #[Locked]
    public array $applied = [];

    #[Locked]
    public ?int $historyDay = null;

    #[Locked]
    public ?int $editingDay = null;

    public ?string $arrival = null;

    public ?string $departure = null;

    public string $reason = '';

    public bool $corrected = false;

    public function mount(AttendanceQueries $queries): void
    {
        Gate::authorize('hr.attendance.view');
        $this->applied = $queries->filters([]);
        $this->filters = $this->applied;
    }

    public function applyFilters(AttendanceQueries $queries): void
    {
        Gate::authorize('hr.attendance.view');
        $this->applied = $queries->filters($this->filters);
        $this->resetPage();
    }

    public function showHistory(int $dayId, AttendanceQueries $queries): void
    {
        Gate::authorize('hr.attendance.view');
        $day = $queries->days(auth()->user())->find($dayId) ?? abort(404);
        $this->historyDay = $day->id;
        $this->resetPage('historyPage');
    }

    public function edit(int $dayId, AttendanceQueries $queries): void
    {
        Gate::authorize('hr.attendance.view');
        Gate::authorize('hr.attendance.correct');
        $day = $queries->days(auth()->user())->find($dayId) ?? abort(404);
        $this->editingDay = $day->id;
        $this->arrival = AttendancePresentation::localTime($day->check_in_at, 'Y-m-d\TH:i:s');
        $this->departure = AttendancePresentation::localTime($day->check_out_at, 'Y-m-d\TH:i:s');
        $this->reason = '';
        $this->corrected = false;
        $this->resetValidation();
    }

    public function save(AttendanceCorrections $corrections): void
    {
        Gate::authorize('hr.attendance.view');
        Gate::authorize('hr.attendance.correct');
        abort_if($this->editingDay === null, 404);
        $corrections->correct(auth()->user(), $this->editingDay, $this->arrival, $this->departure, $this->reason);
        $this->historyDay = $this->editingDay;
        $this->cancel();
        $this->corrected = true;
    }

    public function cancel(): void
    {
        $this->reset('editingDay', 'arrival', 'departure', 'reason');
        $this->resetValidation();
    }

    public function render(AttendanceQueries $queries)
    {
        Gate::authorize('hr.attendance.view');
        $user = auth()->user();
        $days = $queries->days($user);
        $editing = $this->editingDay === null ? null : (clone $days)->with('employee')->find($this->editingDay);
        $history = $this->historyDay === null ? null : $days->with('employee')->find($this->historyDay);
        abort_if(($this->editingDay !== null && $editing === null) || ($this->historyDay !== null && $history === null), 404);

        return view('livewire.hr.attendance-register', $queries->options($user) + [
            'rows' => $queries->report($user, $queries->filters($this->applied))->orderByDesc('work_date')->orderBy('id')->paginate(25),
            'editing' => $editing,
            'history' => $history,
            'corrections' => $history?->corrections()->with('actor')->latest('id')->paginate(10, pageName: 'historyPage'),
        ])->layout('components.hr-layout', ['title' => __('hr_attendance.register')]);
    }
}
