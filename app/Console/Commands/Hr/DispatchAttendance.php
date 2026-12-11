<?php

namespace App\Console\Commands\Hr;

use App\Jobs\Hr\CheckAttendanceDeviceHealth;
use App\Jobs\Hr\SynchronizeAttendance;
use App\Models\Hr\Device;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class DispatchAttendance extends Command
{
    protected $signature = 'hr:attendance:dispatch';

    protected $description = 'Dispatch due attendance pulls, reconciliations and health checks';

    public function handle(): int
    {
        if (! config('hr.sync_enabled')) {
            return self::SUCCESS;
        }

        $now = CarbonImmutable::now('UTC');
        $local = $now->setTimezone('Asia/Bangkok');
        $latestReconcileDate = $local->hour >= 2 ? $local->subDay()->startOfDay() : null;
        $minute = $now->startOfMinute()->format('Y-m-d H:i:s');
        $stamp = $now->format('Y-m-d H:i:s');

        foreach (Device::query()->operational()->lazyById() as $device) {
            $lastHealthCheck = $device->getRawOriginal('last_health_checked_at');
            if ($lastHealthCheck === null || $lastHealthCheck < $minute) {
                CheckAttendanceDeviceHealth::dispatch($device->id);
            }

            if (! $device->automatic_sync_enabled) {
                continue;
            }

            $nextSync = $device->getRawOriginal('next_sync_at');
            if ($nextSync === null || $nextSync <= $stamp) {
                SynchronizeAttendance::dispatch($device->id, scheduled: true);
            }

            $lastReconciled = $device->last_reconciled_on?->toDateString();
            if ($latestReconcileDate !== null && ($lastReconciled === null || $lastReconciled < $latestReconcileDate->toDateString())) {
                $date = $lastReconciled === null ? $latestReconcileDate :
                    CarbonImmutable::parse($lastReconciled, 'Asia/Bangkok')->addDay();
                SynchronizeAttendance::dispatch(
                    $device->id,
                    from: $date->toAtomString(),
                    to: $date->endOfDay()->toAtomString(),
                    scheduled: true,
                    reconcileDate: $date->toDateString(),
                );
            }
        }

        return self::SUCCESS;
    }
}
