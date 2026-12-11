<?php

namespace App\Console\Commands\Hr;

use App\Models\Hr\Device;
use App\Services\Hr\AttendancePuller;
use App\Services\Hr\DeviceActivity;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Throwable;

class PullAttendance extends Command
{
    protected $signature = 'hr:attendance:pull
        {--device= : Restrict execution to an ERP device ID}
        {--from= : Inclusive historical start (ISO 8601)}
        {--to= : Inclusive historical end (ISO 8601)}';

    protected $description = 'Synchronize attendance events from registered, enabled HR devices';

    public function handle(AttendancePuller $puller, DeviceActivity $activity): int
    {
        $deviceId = $this->option('device');
        $from = $this->option('from');
        $to = $this->option('to');

        if (($deviceId !== null && (! ctype_digit($deviceId) || (int) $deviceId < 1)) ||
            (($from !== null || $to !== null) && ($deviceId === null || $from === null || $to === null))) {
            $this->error('Use a valid device ID and both timestamps for historical reconciliation.');

            return self::INVALID;
        }

        try {
            $timezone = config('hr.timezone');
            $start = $from === null ? null : CarbonImmutable::parse($from, $timezone);
            $end = $to === null ? null : CarbonImmutable::parse($to, $timezone);
            if ($start !== null && ($end->lt($start) || $end->gt($start->addDays(31)))) {
                throw new \InvalidArgumentException;
            }
        } catch (Throwable) {
            $this->error('Enter a valid date range of up to 31 days.');

            return self::INVALID;
        }

        $devices = Device::query()->operational()
            ->when($deviceId, fn ($query) => $query->whereKey((int) $deviceId));
        if ($deviceId !== null && ! $devices->exists()) {
            $this->error('The requested device is missing or disabled.');

            return self::FAILURE;
        }

        $activity->recoverInterruptedRuns();
        $failed = false;

        foreach ($devices->lazyById() as $device) {
            try {
                $result = $puller->run($device, null, $start, $end);
                if ($result === null) {
                    $this->warn("Device {$device->id}: synchronization is already in progress.");
                } else {
                    $this->info("Device {$device->id}: {$result['received']} accepted, {$result['inserted']} added.");
                }
            } catch (Throwable) {
                $failed = true;
                $this->error("Device {$device->id}: synchronization failed. Review the device activity history.");
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
