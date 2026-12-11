<?php

namespace App\Http\Controllers\Hr;

use App\Jobs\Hr\SynchronizeDeviceEmployee;
use App\Models\Hr\Device;
use App\Models\Hr\DeviceEmployee;
use App\Services\Hr\DeviceActivity;
use App\Services\Hr\DevicePeople;
use App\Services\Hr\Devices\DeviceAccessPlanException;
use App\Services\Hr\Devices\DeviceAdapterFactory;
use App\Services\Hr\HrScope;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Throwable;

class DevicePeopleController
{
    public function __construct(private readonly DevicePeople $people, private readonly HrScope $scope) {}

    public function index(Request $request, int $device, DeviceAdapterFactory $adapters, DeviceActivity $activity): View
    {
        $record = $this->device($request, $device);
        $offset = min(100_000, max(0, $request->integer('offset')));
        $search = $request->string('employee')->trim()->limit(100)->toString();
        $remote = ['users' => [], 'next_offset' => null];
        $readFailed = false;

        if ($request->boolean('load')) {
            try {
                $remote = $adapters->for($record)->users($offset, 25);
                $activity->seen($record);
            } catch (Throwable) {
                $readFailed = true;
            }
        }

        $employeeIds = $this->people->employees($record, $request->user())->withTrashed()->select('hr_employees.id');
        $mappings = $record->mappings()->whereIn('employee_id', $employeeIds)
            ->with('employee')->latest('id')->paginate(15, pageName: 'mapping_page')->withQueryString();
        $employees = $this->people->employees($record, $request->user())
            ->when($search !== '', fn (Builder $query) => $query->where(function (Builder $query) use ($search) {
                $pattern = '%'.$search.'%';
                $query->where('employee_code', 'like', $pattern)->orWhere('first_name_en', 'like', $pattern)
                    ->orWhere('last_name_en', 'like', $pattern)->orWhere('first_name_th', 'like', $pattern)
                    ->orWhere('last_name_th', 'like', $pattern);
            }))->orderBy('employee_code')->paginate(20, pageName: 'employee_page')->withQueryString();

        $seen = collect(array_column($remote['users'], 'external_employee_id'));
        $claimed = $record->mappings()->whereIn('external_employee_id', $seen)->pluck('external_employee_id');

        return view('hr.devices.people', [
            'device' => $record, 'remote' => $remote, 'offset' => $offset, 'search' => $search,
            'mappings' => $mappings, 'employees' => $employees, 'readFailed' => $readFailed, 'claimed' => $claimed,
        ]);
    }

    public function synchronize(Request $request, int $device): RedirectResponse
    {
        $record = $this->device($request, $device);
        $data = $request->validate([
            'employee_id' => ['required', 'integer'],
            'external_id' => ['nullable', 'string', 'regex:/\A[A-Za-z0-9_-]{1,32}\z/D', 'not_in:888888'],
        ]);
        $employee = $this->people->employees($record, $request->user())->withTrashed()->findOrFail($data['employee_id']);

        try {
            $this->people->synchronize($record, $employee, $request->user(), $data['external_id'] ?? null);
        } catch (DeviceAccessPlanException) {
            return back()->withErrors(['device' => __('hr-device.access_plan_unconfirmed')]);
        } catch (Throwable) {
            return back()->withErrors(['device' => __('hr-device.employee_sync_failed')]);
        }

        return back()->with('hr_status', __('hr-device.operation_complete'));
    }

    public function bulk(Request $request, int $device): RedirectResponse
    {
        $record = $this->device($request, $device);
        $data = $request->validate([
            'employee_ids' => ['required', 'array', 'min:1', 'max:20'],
            'employee_ids.*' => ['required', 'integer', 'distinct'],
        ]);
        $ids = $this->people->employees($record, $request->user())->whereKey($data['employee_ids'])->pluck('id');
        abort_unless($ids->count() === count($data['employee_ids']), 404);

        foreach ($ids as $id) {
            SynchronizeDeviceEmployee::dispatch($record->id, $id, $request->user()->id);
        }

        return back()->with('hr_status', __('hr-device.bulk_started', ['count' => $ids->count()]));
    }

    public function link(Request $request, int $device): RedirectResponse
    {
        $record = $this->device($request, $device);
        $data = $request->validate([
            'employee_id' => ['required', 'integer'],
            'external_id' => ['required', 'string', 'regex:/\A[A-Za-z0-9_-]{1,32}\z/D', 'not_in:888888'],
        ]);
        $employee = $this->people->employees($record, $request->user())->findOrFail($data['employee_id']);

        try {
            $this->people->link($record, $request->user(), $data['external_id'], $employee);
        } catch (Throwable) {
            return back()->withErrors(['device' => __('hr-device.device_link_failed')]);
        }

        return back()->with('hr_status', __('hr-device.operation_complete'));
    }

    public function import(Request $request, int $device): RedirectResponse
    {
        $record = $this->device($request, $device);
        $data = $request->validate([
            'external_id' => ['required', 'string', 'regex:/\A[A-Za-z0-9_-]{1,32}\z/D', 'not_in:888888'],
            'employee_code' => [
                'required', 'string', 'max:64', Rule::unique('hr_employees')->where('company_id', $record->company_id),
            ],
            'first_name_en' => ['required', 'string', 'max:100'],
            'last_name_en' => ['required', 'string', 'max:100'],
            'first_name_th' => ['nullable', 'string', 'max:100'],
            'last_name_th' => ['nullable', 'string', 'max:100'],
            'employment_start_date' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $externalId = $data['external_id'];
        unset($data['external_id']);

        try {
            $this->people->link($record, $request->user(), $externalId, null, $data);
        } catch (Throwable) {
            return back()->withErrors(['device' => __('hr-device.device_link_failed')]);
        }

        return back()->with('hr_status', __('hr-device.operation_complete'));
    }

    public function enrollment(Request $request, int $device, int $mapping): View
    {
        $record = $this->device($request, $device);
        $link = $this->mapping($request, $record, $mapping);

        return view('hr.devices.enrollment', ['device' => $record, 'mapping' => $link, 'employee' => $link->employee]);
    }

    public function enroll(Request $request, int $device, int $mapping): RedirectResponse
    {
        $record = $this->device($request, $device);
        $link = $this->mapping($request, $record, $mapping);
        $data = $request->validate([
            'operation' => ['required', 'in:face_upload,face_capture,finger_capture,card_enroll,card_capture,enrollment_status'],
            'photo' => ['required_if:operation,face_upload', 'nullable', 'image', 'mimetypes:image/jpeg', 'max:200'],
            'card_number' => ['required_if:operation,card_enroll', 'nullable', 'string', 'regex:/\A[0-9]{1,32}\z/D'],
            'finger_id' => ['required_if:operation,finger_capture', 'nullable', 'integer', 'between:1,10'],
        ]);

        $sample = match ($data['operation']) {
            'face_upload' => $request->file('photo')->get(),
            'card_enroll' => $data['card_number'],
            'finger_capture' => (int) $data['finger_id'],
            default => null,
        };

        try {
            $status = $this->people->enrollment($record, $link->employee, $request->user(), $data['operation'], $sample);
        } catch (Throwable) {
            return back()->withErrors(['device' => __('hr-device.enrollment_failed')]);
        }

        return back()->with('hr_status', __('hr-device.operation_complete'))->with('enrollment_status', [
            'face' => $this->count($status['face'] ?? null),
            'fingerprint' => $this->count($status['fingerprint'] ?? null),
            'card' => $this->count($status['card'] ?? null),
        ]);
    }

    private function device(Request $request, int $device): Device
    {
        return $this->scope->forBranches(Device::query()->where('active', true), $request->user())->findOrFail($device);
    }

    private function mapping(Request $request, Device $device, int $mapping): DeviceEmployee
    {
        return $device->mappings()->whereIn('employee_id', $this->people->employees($device, $request->user())->select('hr_employees.id'))
            ->with('employee')->findOrFail($mapping);
    }

    private function count(mixed $value): ?int
    {
        return is_int($value) && $value >= 0 ? $value : null;
    }
}
