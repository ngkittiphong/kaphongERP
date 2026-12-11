<?php

namespace App\Http\Controllers\Hr;

use App\Models\Hr\Device;
use App\Services\Hr\DeviceActivity;
use App\Services\Hr\Devices\DeviceAdapter;
use App\Services\Hr\Devices\DeviceAdapterFactory;
use App\Services\Hr\HrAudit;
use App\Services\Hr\HrScope;
use App\Services\Hr\NotificationConfiguration;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Throwable;

class DeviceOperationsController
{
    public function __construct(
        private readonly HrScope $scope,
        private readonly HrAudit $audit,
        private readonly DeviceActivity $activity,
        private readonly DeviceAdapterFactory $adapters,
    ) {}

    public function probe(Request $request, int $device): RedirectResponse
    {
        return $this->perform($request, $device, 'probe', function (Device $record, DeviceAdapter $adapter) {
            $identity = $adapter->deviceInfo();
            $record->update([
                'model' => $identity['model'],
                'firmware' => $identity['firmware'],
                'serial_number' => $identity['serial_number'],
                'user_count' => $adapter->userCount(),
                'capabilities' => $adapter->capabilities(),
            ]);
        });
    }

    public function settings(Request $request, int $device): View|RedirectResponse
    {
        $record = $this->record($request, $device);
        $settings = ['clock' => null, 'mode' => null, 'modes' => []];

        try {
            $adapter = $this->adapters->for($record);
        } catch (Throwable) {
            return back()->withErrors(['device' => __('hr-device.operation_failed')]);
        }

        try {
            $settings['clock'] = $adapter->deviceTime();
            $this->activity->seen($record);
        } catch (Throwable) {
            // Independent settings can still be read when the terminal rejects its clock endpoint.
        }

        try {
            $settings['mode'] = $adapter->attendanceMode();
            $settings['modes'] = $adapter->attendanceModes();
        } catch (Throwable) {
            // Omit write controls when the terminal does not advertise usable modes.
        }

        return view('hr.devices.settings', ['device' => $record, 'settings' => $settings]);
    }

    public function setTime(Request $request, int $device): RedirectResponse
    {
        return $this->perform($request, $device, 'set_time', function (Device $record, DeviceAdapter $adapter) {
            $adapter->setDeviceTime(CarbonImmutable::now($record->timezone));
        });
    }

    public function setMode(Request $request, int $device): RedirectResponse
    {
        $data = $request->validate(['mode' => ['required', 'string', 'max:32']]);

        return $this->perform($request, $device, 'set_mode', function (Device $record, DeviceAdapter $adapter) use ($data) {
            abort_unless(in_array($data['mode'], $adapter->attendanceModes(), true), 422);
            $adapter->setAttendanceMode($data['mode']);
        });
    }

    public function configurePush(Request $request, int $device, NotificationConfiguration $settings): RedirectResponse
    {
        $data = $request->validate([
            'slot' => ['required', 'integer', 'in:1'],
            'push_token' => ['required', 'string', 'size:48', 'alpha_num:ascii'],
        ]);

        return $this->perform($request, $device, 'configure_push', function (Device $record) use ($data, $settings) {
            $settings->configure($record, (int) $data['slot'], $data['push_token']);
        });
    }

    public function restorePush(Request $request, int $device, NotificationConfiguration $settings): RedirectResponse
    {
        return $this->perform($request, $device, 'restore_push', fn (Device $record) => $settings->restore($record));
    }

    private function record(Request $request, int $id): Device
    {
        return $this->scope->forBranches(Device::query(), $request->user())->where('active', true)->findOrFail($id);
    }

    private function perform(Request $request, int $device, string $operation, Closure $call): RedirectResponse
    {
        $record = $this->record($request, $device);
        $run = $this->activity->start($record, $operation, $request->user());

        try {
            $call($record, $this->adapters->for($record));
            $this->activity->seen($record);
            $this->activity->finish($run);
            $this->audit->write($request->user(), 'device.'.$operation, 'device',
                $record->id, $record->company_id, $record->branch_id);
        } catch (Throwable) {
            $this->activity->finish($run, failureCode: $operation.'_failed');

            return back()->withErrors(['device' => __('hr-device.operation_failed')]);
        }

        return back()->with('hr_status', __('hr-device.operation_complete'));
    }
}
