<?php

namespace App\Jobs\Hr;

use App\Models\Hr\Device;
use App\Models\User;
use App\Services\Hr\AttendancePuller;
use App\Services\Hr\HrAudit;
use App\Services\Hr\HrScope;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;
use Throwable;

class SynchronizeAttendance implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public int $timeout = 570;

    public int $uniqueFor = 3600;

    public array $backoff = [30, 90, 270];

    public function __construct(
        public int $deviceId,
        public ?int $actorId = null,
        public ?string $from = null,
        public ?string $to = null,
        public bool $scheduled = false,
        public ?string $reconcileDate = null,
    ) {
        $this->onConnection('hr-attendance')->onQueue('hr-attendance');
    }

    public function uniqueId(): string
    {
        $range = $this->from === null ? 'incremental' : hash('sha256', $this->from.'|'.$this->to);
        $origin = $this->scheduled ? 'scheduled' : 'manual:'.($this->actorId ?? 'system');

        return $this->deviceId.':'.$origin.':'.$range;
    }

    public function handle(AttendancePuller $puller, HrScope $scope, HrAudit $audit): void
    {
        $query = Device::query()->operational();
        $actor = null;
        if ($this->actorId !== null) {
            $actor = User::query()->find($this->actorId);
            if ($actor === null || ! $actor->can('hr.devices.manage')) {
                return;
            }
            $query = $scope->forBranches($query, $actor);
        }

        $device = $query->find($this->deviceId);
        if ($device === null || ($this->scheduled && ! $this->isDue($device))) {
            return;
        }

        $from = $this->from === null ? null : CarbonImmutable::parse($this->from);
        $to = $this->to === null ? null : CarbonImmutable::parse($this->to);
        try {
            $result = $puller->run($device, $actor, $from, $to);
        } catch (Throwable) {
            throw new RuntimeException('Attendance synchronization failed.');
        }

        if ($result === null) {
            $this->release(210);

            return;
        }

        if ($this->reconcileDate !== null) {
            Device::query()->whereKey($device->id)
                ->where(fn ($query) => $query->whereNull('last_reconciled_on')->orWhere('last_reconciled_on', '<', $this->reconcileDate))
                ->update(['last_reconciled_on' => $this->reconcileDate]);
        } elseif ($this->from === null) {
            $this->scheduleNextPoll();
        }

        if ($actor !== null) {
            $audit->write($actor, $from === null ? 'device.attendance_pull' : 'device.attendance_reconcile',
                'device', $device->id, $device->company_id, $device->branch_id, $result);
        }
    }

    public function failed(?Throwable $exception): void
    {
        if ($this->scheduled && $this->from === null) {
            $this->scheduleNextPoll(onlyIfDue: true);
        }
    }

    private function isDue(Device $device): bool
    {
        if (! config('hr.sync_enabled') || ! $device->automatic_sync_enabled) {
            return false;
        }

        if ($this->reconcileDate !== null) {
            $lastReconciled = $device->last_reconciled_on?->toDateString();

            return $lastReconciled === null || $lastReconciled < $this->reconcileDate;
        }

        $nextSync = $device->getRawOriginal('next_sync_at');

        return $nextSync === null || $nextSync <= now('UTC')->format('Y-m-d H:i:s');
    }

    private function scheduleNextPoll(bool $onlyIfDue = false): void
    {
        $query = Device::query()->operational()->whereKey($this->deviceId)->where('automatic_sync_enabled', true)
            ->when($onlyIfDue, fn ($query) => $query->where(fn ($query) => $query->whereNull('next_sync_at')->orWhere('next_sync_at', '<=', now('UTC'))));
        $device = $query->first();
        if ($device !== null) {
            $query->where('sync_interval_minutes', $device->sync_interval_minutes)
                ->update(['next_sync_at' => now('UTC')->startOfMinute()->addMinutes($device->sync_interval_minutes)]);
        }
    }
}
