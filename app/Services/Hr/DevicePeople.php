<?php

namespace App\Services\Hr;

use App\Models\Hr\AttendanceEvent;
use App\Models\Hr\Device;
use App\Models\Hr\Employee;
use App\Models\User;
use App\Services\Hr\Devices\DeviceAccessPlanException;
use App\Services\Hr\Devices\DeviceAdapter;
use App\Services\Hr\Devices\DeviceAdapterFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class DevicePeople
{
    public function __construct(
        private readonly DeviceAdapterFactory $adapters,
        private readonly DeviceActivity $activity,
        private readonly HrAudit $audit,
        private readonly HrScope $scope,
    ) {}

    public function employees(Device $device, User $actor): Builder
    {
        return $this->scope->forBranches(Employee::query()->where('company_id', $device->company_id), $actor);
    }

    public function synchronize(Device $device, Employee $employee, User $actor, ?string $requestedIdentity = null): void
    {
        $this->perform($device, $actor, 'employee_sync', function (DeviceAdapter $adapter) use ($device, $employee, $actor, $requestedIdentity) {
            $employee = $this->employees($device, $actor)->withTrashed()->findOrFail($employee->id);
            $link = $device->mappings()->where('employee_id', $employee->id)->first();
            $identity = $link?->external_employee_id ?? $requestedIdentity ?? $employee->employee_code;
            $this->validateIdentity($identity);
            $existing = $adapter->findUser($identity);

            if ($existing !== null) {
                $this->assertOrdinaryUser($existing);
            }
            if ($link === null && ($existing !== null ||
                $device->mappings()->where('external_employee_id', $identity)->exists() ||
                AttendanceEvent::query()->where('device_id', $device->id)->where('external_employee_id', $identity)->exists())) {
                throw new RuntimeException('device_identity_already_used');
            }

            if ($link === null && ($employee->trashed() || $employee->employment_status !== 'active')) {
                throw new RuntimeException('employee_inactive');
            }

            $link ??= $device->mappings()->create([
                'employee_id' => $employee->id,
                'external_employee_id' => $identity,
                'sync_status' => 'pending',
            ]);

            try {
                $name = trim(implode(' ', [$employee->first_name_th ?: $employee->first_name_en,
                    $employee->last_name_th ?: $employee->last_name_en]));
                $active = $employee->employment_status === 'active' && ! $employee->trashed();
                $adapter->upsertUser($identity, $name, $active);
                $confirmed = $adapter->findUser($identity);
                if ($confirmed === null || $confirmed['active'] !== $active) {
                    throw new RuntimeException('device_user_unconfirmed');
                }
                $link->update(['sync_status' => 'synced', 'last_synced_at' => now('UTC'), 'last_error' => null]);
            } catch (Throwable $exception) {
                $link->update(['sync_status' => 'failed', 'last_error' => $exception instanceof DeviceAccessPlanException
                    ? 'access_plan_unconfirmed' : 'employee_sync_failed']);

                throw $exception;
            }
        }, ['employee_id' => $employee->id]);
    }

    public function link(Device $device, User $actor, string $identity, ?Employee $employee, array $import = []): Employee
    {
        $this->validateIdentity($identity);

        return $this->perform($device, $actor, $employee === null ? 'employee_import' : 'employee_link',
            function (DeviceAdapter $adapter) use ($device, $actor, $identity, $employee, $import) {
                $remote = $adapter->findUser($identity);
                if ($remote === null) {
                    throw new RuntimeException('device_identity_missing');
                }
                $this->assertOrdinaryUser($remote);

                $employee = DB::transaction(function () use ($device, $actor, $identity, $employee, $import, $remote) {
                    $importing = $employee === null;
                    if ($employee !== null) {
                        $employee = $this->employees($device, $actor)->lockForUpdate()->findOrFail($employee->id);
                    }

                    $mapped = $device->mappings()->where('external_employee_id', $identity)->first();
                    if ($mapped !== null) {
                        if ($employee !== null && $employee->id !== $mapped->employee_id) {
                            throw new RuntimeException('device_identity_already_used');
                        }

                        return $this->employees($device, $actor)->findOrFail($mapped->employee_id);
                    }

                    $employee ??= Employee::query()->create(array_replace($import, [
                        'company_id' => $device->company_id,
                        'branch_id' => $device->branch_id,
                        'employment_status' => $remote['active'] ? 'active' : 'inactive',
                    ]));
                    if ($device->mappings()->where('employee_id', $employee->id)->exists()) {
                        throw new RuntimeException('employee_already_linked');
                    }

                    $device->mappings()->create([
                        'employee_id' => $employee->id,
                        'external_employee_id' => $identity,
                        'sync_status' => 'linked',
                    ]);
                    $this->audit->write($actor, $importing ? 'employee.import' : 'employee.link_device',
                        'employee', $employee->id, $employee->company_id, $employee->branch_id, ['device_id' => $device->id]);

                    return $employee;
                });

                app(AttendanceProjector::class)->rebuildEmployee($employee->id);

                return $employee;
            });
    }

    public function enrollment(Device $device, Employee $employee, User $actor, string $operation, mixed $sample = null): array
    {
        return $this->perform($device, $actor, $operation, function (DeviceAdapter $adapter) use ($device, $actor, $employee, $operation, $sample) {
            $employee = $this->employees($device, $actor)->findOrFail($employee->id);
            $identity = $device->mappings()->where('employee_id', $employee->id)->firstOrFail()->external_employee_id;
            $this->validateIdentity($identity);

            $remote = $adapter->findUser($identity);
            if ($remote === null) {
                throw new RuntimeException('device_identity_missing');
            }
            $this->assertOrdinaryUser($remote);

            match ($operation) {
                'face_upload' => $adapter->uploadFace($identity, $sample),
                'face_capture' => $adapter->captureFace($identity),
                'finger_capture' => $adapter->captureFingerprint($identity, $sample),
                'card_enroll' => $adapter->enrollCard($identity, $sample),
                'card_capture' => $adapter->captureCard($identity),
                'enrollment_status' => null,
                default => throw new RuntimeException('enrollment_operation_invalid'),
            };

            return $adapter->enrollmentStatus($identity);
        }, ['employee_id' => $employee->id]);
    }

    private function perform(Device $device, User $actor, string $operation, callable $action, array $details = []): mixed
    {
        return Cache::lock('hr:device-people:'.$device->id, 150)->block(3, function () use ($device, $actor, $operation, $action, $details) {
            $current = $this->scope->forBranches(Device::query()->where('active', true), $actor)->findOrFail($device->id);
            if ($current->branch_id !== $device->branch_id || $current->company_id !== $device->company_id) {
                throw new RuntimeException('device_branch_changed');
            }
            $run = $this->activity->start($current, $operation, $actor);

            try {
                $result = $action($this->adapters->for($current));
                $this->activity->seen($current);
                $this->activity->finish($run);
                $this->audit->write($actor, 'device.'.$operation, 'device', $current->id, $current->company_id,
                    $current->branch_id, $result instanceof Employee ? ['employee_id' => $result->id] : $details);

                return $result;
            } catch (Throwable $exception) {
                $this->activity->finish($run, failureCode: $operation.'_failed');

                throw $exception;
            }
        });
    }

    private function assertOrdinaryUser(array $user): void
    {
        if (($user['protected'] ?? false) || ! in_array(strtolower($user['type']), ['normal', 'blacklist'], true)) {
            throw new RuntimeException('device_user_protected');
        }
    }

    private function validateIdentity(string $identity): void
    {
        if (! preg_match('/\A[A-Za-z0-9_-]{1,32}\z/D', $identity) || $identity === '888888') {
            throw new RuntimeException('device_identity_invalid');
        }
    }
}
