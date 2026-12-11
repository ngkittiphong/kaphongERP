<?php

namespace App\Jobs\Hr;

use App\Models\Hr\Device;
use App\Services\Hr\Devices\DeviceAdapterFactory;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class CheckAttendanceDeviceHealth implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 20;

    public int $uniqueFor = 300;

    public function __construct(public int $deviceId)
    {
        $this->onConnection('hr-attendance')->onQueue('hr-health');
    }

    public function uniqueId(): string
    {
        return (string) $this->deviceId;
    }

    public function handle(DeviceAdapterFactory $adapters): void
    {
        if (! config('hr.sync_enabled')) {
            return;
        }

        $device = Device::query()->operational()->find($this->deviceId);
        if ($device === null) {
            return;
        }

        $checkedAt = now('UTC');
        $online = false;
        try {
            $info = $adapters->for($device)->deviceInfo();
            $online = $device->serial_number === null || $device->serial_number === ($info['serial_number'] ?? null);
        } catch (Throwable) {
            // The minute scheduler will probe this device again.
        }

        $current = Device::query()->operational()->whereKey($this->deviceId)
            ->where('host', $device->host)->where('port', $device->port)->where('scheme', $device->scheme)
            ->where('transport', $device->transport)
            ->where(fn ($query) => $query->whereNull('last_health_checked_at')->orWhere('last_health_checked_at', '<=', $checkedAt));

        $current->update(['health_status' => $online ? 'online' : 'offline', 'last_health_checked_at' => $checkedAt]);
        if ($online) {
            $current->where(fn ($query) => $query->whereNull('last_seen_at')->orWhere('last_seen_at', '<', $checkedAt))
                ->update(['last_seen_at' => $checkedAt]);
        }
    }
}
