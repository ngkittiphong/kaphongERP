<?php

namespace App\Livewire\Hr;

use App\Models\Hr\Device;
use App\Services\Hr\HrScope;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

class DeviceSynchronization extends Component
{
    use WithPagination;

    #[Locked]
    public int $deviceId;

    public bool $failuresOnly = false;

    public function updatedFailuresOnly(): void
    {
        $this->resetPage();
    }

    public function render(HrScope $scope): View
    {
        Gate::authorize('hr.devices.view');
        $device = $scope->forBranches(Device::query(), auth()->user())->find($this->deviceId) ?? abort(404);
        $attendance = $device->syncRuns()->whereIn('operation', ['pull', 'reconcile']);
        $current = (clone $attendance)->where('status', 'running')->latest('id')->first();

        return view('livewire.hr.device-synchronization', [
            'device' => $device,
            'syncRun' => $current ?? (clone $attendance)->latest('id')->first(),
            'runs' => ($this->failuresOnly ? $attendance->where('status', 'failed') : $device->syncRuns())
                ->latest('started_at')->latest('id')->paginate(15),
        ]);
    }
}
