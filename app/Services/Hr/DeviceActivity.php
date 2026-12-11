<?php

namespace App\Services\Hr;

use App\Models\Hr\Device;
use App\Models\Hr\DeviceSyncRun;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class DeviceActivity
{
    public function start(Device $device, string $operation, ?User $actor = null): DeviceSyncRun
    {
        return $device->syncRuns()->create([
            'user_id' => $actor?->id,
            'operation' => $operation,
            'status' => 'running',
            'started_at' => now('UTC'),
        ]);
    }

    public function finish(DeviceSyncRun $run, int $received = 0, int $inserted = 0, ?string $failureCode = null): void
    {
        $run->update([
            'status' => $failureCode === null ? 'succeeded' : 'failed',
            'finished_at' => now('UTC'),
            'received' => $received,
            'inserted' => $inserted,
            'failure_code' => $failureCode,
        ]);
    }

    public function progress(DeviceSyncRun $run, int $received, int $inserted): void
    {
        $run->update(['received' => $received, 'inserted' => $inserted]);
    }

    public function seen(Device $device): void
    {
        $now = now('UTC');
        Device::query()->whereKey($device->id)
            ->where(fn ($query) => $query->whereNull('last_seen_at')->orWhere('last_seen_at', '<', $now))
            ->update(['last_seen_at' => $now]);
    }

    public function recordSync(Device $device, bool $success): void
    {
        $values = ['last_sync_status' => $success ? 'succeeded' : 'failed'];

        if ($success) {
            $values['last_synced_at'] = now('UTC');
        }

        Device::query()->whereKey($device->id)->update($values);
    }

    public function recoverInterruptedRuns(): int
    {
        return DB::table('hr_device_sync_runs')->where('status', 'running')
            ->where('started_at', '<', now('UTC')->subDay())->update([
                'status' => 'failed',
                'finished_at' => now('UTC'),
                'failure_code' => 'interrupted',
            ]);
    }

    public function recoverInterruptedAttendance(Device $device): void
    {
        // The caller owns the device's attendance lock. Any previous run was abandoned.
        $device->syncRuns()->whereIn('operation', ['pull', 'reconcile'])->where('status', 'running')->update([
            'status' => 'failed',
            'finished_at' => now('UTC'),
            'failure_code' => 'interrupted',
        ]);
    }
}
