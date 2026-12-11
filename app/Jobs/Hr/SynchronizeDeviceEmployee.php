<?php

namespace App\Jobs\Hr;

use App\Models\Hr\Device;
use App\Models\User;
use App\Services\Hr\DevicePeople;
use App\Services\Hr\HrScope;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;
use Throwable;

class SynchronizeDeviceEmployee implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [15, 60];

    public int $timeout = 85;

    public function __construct(public int $deviceId, public int $employeeId, public int $actorId) {}

    public function handle(HrScope $scope, DevicePeople $people): void
    {
        $actor = User::query()->find($this->actorId);
        if ($actor === null || ! $actor->can('hr.employees.sync')) {
            return;
        }

        $device = $scope->forBranches(Device::query()->where('active', true), $actor)->find($this->deviceId);
        if ($device === null) {
            return;
        }

        $employee = $people->employees($device, $actor)->withTrashed()->find($this->employeeId);
        if ($employee !== null) {
            try {
                $people->synchronize($device, $employee, $actor);
            } catch (Throwable) {
                throw new RuntimeException('Device employee synchronization failed.');
            }
        }
    }
}
