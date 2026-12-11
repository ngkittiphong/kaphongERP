<?php

namespace App\Http\Controllers\Hr;

use App\Models\Hr\Device;
use App\Services\Hr\DeviceHost;
use App\Services\Hr\HrAudit;
use App\Services\Hr\HrScope;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class DeviceController
{
    public function __construct(private readonly HrScope $scope, private readonly HrAudit $audit) {}

    public function index(Request $request): View
    {
        $retired = $request->boolean('retired');
        abort_if($retired && ! $request->user()->can('hr.devices.manage'), 403);

        return view('hr.devices.index', [
            'devices' => $this->scope->forBranches(Device::query(), $request->user())
                ->when($retired, fn ($query) => $query->onlyTrashed())
                ->with('branch')->orderBy('name')->paginate(20)->withQueryString(),
            'retired' => $retired,
        ]);
    }

    public function create(Request $request): View
    {
        return $this->form($request, new Device([
            'scheme' => 'https', 'port' => 443, 'timezone' => config('hr.timezone'), 'active' => true,
        ]));
    }

    public function store(Request $request): RedirectResponse
    {
        $device = $this->save($request, new Device);

        return to_route('hr.devices.show', $device)->with('hr_status', __('hr-device.saved'));
    }

    public function show(Request $request, int $device): View
    {
        $device = $this->find($request, $device);

        return view('hr.devices.show', [
            'device' => $device->load('branch'),
        ]);
    }

    public function edit(Request $request, int $device): View
    {
        return $this->form($request, $this->find($request, $device));
    }

    public function update(Request $request, int $device): RedirectResponse
    {
        $device = $this->save($request, $this->find($request, $device));

        return to_route('hr.devices.show', $device)->with('hr_status', __('hr-device.saved'));
    }

    public function updateDefaultAccess(Request $request, int $device): RedirectResponse
    {
        abort_unless($request->user()->hasRole('super_admin'), 403);
        $data = $request->validate([
            'door' => ['present', 'nullable', 'required_with:template', 'integer', 'min:1', 'max:65535'],
            'template' => ['present', 'nullable', 'required_with:door', 'integer', 'min:1', 'max:65535'],
        ], [], ['door' => __('hr-device.access_door'), 'template' => __('hr-device.access_template')]);
        $plan = $data['door'] === null ? null : ['door' => (int) $data['door'], 'template' => (int) $data['template']];

        try {
            Cache::lock('hr:device-people:'.$device, 150)->block(3, fn () => DB::transaction(function () use ($request, $device, $plan) {
                $record = $this->scope->forBranches(Device::query(), $request->user())->lockForUpdate()->findOrFail($device);
                $record->update(['default_access_plan' => $plan]);
                $this->audit->write($request->user(), 'device.default_access', 'device', $record->id, $record->company_id,
                    $record->branch_id, ['plan' => $plan]);
            }));
        } catch (LockTimeoutException) {
            return back()->withInput($data)->withErrors(['door' => __('hr-device.access_sync_busy')]);
        }

        return to_route('hr.devices.edit', $device)->with('hr_status', __('hr-device.access_saved'));
    }

    public function destroy(Request $request, int $device): RedirectResponse
    {
        $device = $this->find($request, $device);

        Cache::lock('hr:push-config:'.$device->id, 60)->block(3, fn () => DB::transaction(function () use ($device, $request) {
            $device = $this->scope->forBranches(Device::query(), $request->user())->lockForUpdate()->findOrFail($device->id);
            $this->ensurePushCanChange($device);
            $device->update(['active' => false, 'push_token_hash' => null]);
            $device->delete();
            $this->audit->write($request->user(), 'device.retire', 'device', $device->id, $device->company_id, $device->branch_id);
        }));

        return to_route('hr.devices')->with('hr_status', __('hr-device.retired'));
    }

    public function restore(Request $request, int $device): RedirectResponse
    {
        $record = DB::transaction(function () use ($request, $device) {
            $record = $this->scope->forBranches(Device::onlyTrashed(), $request->user())
                ->lockForUpdate()->findOrFail($device);
            $record->fill(['active' => false, 'push_token_hash' => null])->restore();
            $this->audit->write($request->user(), 'device.restore', 'device', $record->id, $record->company_id, $record->branch_id);

            return $record;
        });

        return to_route('hr.devices.edit', $record)->with('hr_status', __('hr-device.restored'));
    }

    public function rotatePushToken(Request $request, int $device): Response
    {
        $device = $this->find($request, $device);
        $token = Str::random(48);

        Cache::lock('hr:push-config:'.$device->id, 60)->block(3, fn () => DB::transaction(function () use ($request, $device, $token) {
            $device = $this->scope->forBranches(Device::query(), $request->user())->lockForUpdate()->findOrFail($device->id);
            $this->ensurePushCanChange($device);
            $device->update(['push_token_hash' => hash('sha256', $token)]);
            $this->audit->write($request->user(), 'device.rotate_push_token', 'device', $device->id, $device->company_id, $device->branch_id);
        }));

        return response()->view('hr.devices.token', compact('device', 'token'))
            ->header('Cache-Control', 'no-store, private')
            ->header('Referrer-Policy', 'no-referrer');
    }

    private function find(Request $request, int $device): Device
    {
        return $this->scope->forBranches(Device::query(), $request->user())->findOrFail($device);
    }

    private function form(Request $request, Device $device): View
    {
        return view('hr.devices.form', [
            'device' => $device,
            'branches' => $this->scope->branches($request->user())->with('company')->orderBy('company_id')->orderBy('name_th')->get(),
        ]);
    }

    private function save(Request $request, Device $device): Device
    {
        if (is_string($request->input('host'))) {
            $request->merge(['host' => DeviceHost::normalize($request->input('host'))]);
        }

        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'name' => ['required', 'string', 'max:120'],
            'location' => ['nullable', 'string', 'max:180'],
            'scheme' => ['required', 'in:http,https'],
            'host' => [
                'required', 'string', 'max:253',
                Rule::unique('hr_devices')->where('port', $request->integer('port'))->ignore($device->id),
            ],
            'port' => ['required', 'integer', 'min:1', 'max:65535'],
            'device_username' => [$device->exists ? 'nullable' : 'required', 'string', 'max:120'],
            'password' => [$device->exists ? 'nullable' : 'required', 'string', 'max:512'],
            'active' => ['required', 'boolean'],
            'timezone' => ['required', 'timezone:all', 'max:80'],
            'automatic_sync_enabled' => ['sometimes', 'required', 'boolean'],
            'sync_interval_minutes' => ['sometimes', 'required', 'integer', 'min:1', 'max:1440'],
        ], ['host.unique' => __('hr-device.endpoint_taken')]);
        $data['branch_id'] = (int) $data['branch_id'];
        $data['port'] = (int) $data['port'];
        $branch = $this->scope->branches($request->user())->findOrFail($data['branch_id']);
        $data['company_id'] = $branch->company_id;

        if (($data['device_username'] ?? null) !== null) {
            $data['username'] = $data['device_username'];
        }
        unset($data['device_username']);

        if (($data['password'] ?? null) === null) {
            unset($data['password']);
        }

        try {
            return DB::transaction(function () use ($request, $device, $data) {
                $record = $device->exists
                    ? $this->scope->forBranches(Device::query(), $request->user())->lockForUpdate()->findOrFail($device->id)
                    : $device;

                if (! $data['active'] || ($record->exists && $record->branch_id !== $data['branch_id'])) {
                    $this->ensurePushCanChange($record);
                }

                if ($record->exists && $record->branch_id !== $data['branch_id'] &&
                    ($record->mappings()->exists() || DB::table('hr_attendance_events')->where('device_id', $record->id)->exists())) {
                    throw ValidationException::withMessages(['branch_id' => __('hr-device.branch_locked')]);
                }

                if ($record->serial_number !== null && ($record->host !== $data['host'] ||
                    $record->port !== $data['port'] || $record->scheme !== $data['scheme'])) {
                    throw ValidationException::withMessages(['host' => __('hr-device.endpoint_locked')]);
                }

                $record->fill($data);
                if ($record->default_access_plan !== null && $record->isDirty(['branch_id', 'host', 'port', 'scheme'])) {
                    throw ValidationException::withMessages(['device' => __('hr-device.access_endpoint_locked')]);
                }
                if ($record->isDirty(['username', 'password', 'host', 'port', 'scheme', 'active'])) {
                    $record->last_seen_at = null;
                    $record->last_health_checked_at = null;
                    $record->health_status = null;
                }
                if ($record->isDirty(['automatic_sync_enabled', 'sync_interval_minutes', 'active'])) {
                    $record->next_sync_at = null;
                }

                $create = ! $record->exists;
                $record->save();
                $this->audit->write($request->user(), $create ? 'device.create' : 'device.update', 'device',
                    $record->id, $record->company_id, $record->branch_id);

                return $record;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['host' => __('hr-device.endpoint_taken')]);
        }
    }

    private function ensurePushCanChange(Device $device): void
    {
        if ($device->notification_slot !== null) {
            throw ValidationException::withMessages(['device' => __('hr-device.restore_push_first')]);
        }
    }
}
