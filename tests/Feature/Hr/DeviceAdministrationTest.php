<?php

namespace Tests\Feature\Hr;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Hr\AttendanceEvent;
use App\Models\Hr\Device;
use App\Models\Hr\Employee;
use App\Services\Hr\AttendanceIngestor;
use App\Services\Hr\Devices\DeviceAdapter;
use App\Services\Hr\Devices\DeviceAdapterFactory;
use Carbon\CarbonImmutable;
use Database\Seeders\HrPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use LogicException;
use Mockery;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DeviceAdministrationTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private Branch $otherBranch;

    private array $userForeignKeys;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(HrPermissionSeeder::class);
        $this->userForeignKeys = [
            'user_type_id' => $this->createTestUserType()->id,
            'user_status_id' => $this->createTestUserStatus()->id,
        ];
        DB::table('branch_statuses')->insert(['id' => 1, 'name' => 'Active', 'sign' => 'ACT', 'color' => 'green']);

        $this->branch = $this->makeBranch('One');
        $this->otherBranch = $this->makeBranch('Two');
    }

    public function test_branch_grants_are_required_and_can_only_be_managed_by_super_admins(): void
    {
        $manager = $this->createTestUser($this->userForeignKeys);
        $manager->assignRole('hr_manager');
        $second = $this->branch->id;
        $grant = ['user_id' => $manager->id, 'branch_id' => $second, 'action' => 'grant'];

        $this->actingAs($manager)->post(route('hr.access.update'), $grant)->assertForbidden();
        $this->actingAs($manager)->post(route('hr.devices.store'), $this->deviceInput())->assertNotFound();

        $super = $this->createTestUser($this->userForeignKeys + ['username' => 'admin', 'email' => 'admin@example.test']);
        $super->assignRole(Role::findOrCreate('super_admin', 'web'));
        $this->actingAs($super)->post(route('hr.access.update'), $grant)->assertRedirect(route('hr.access'));
        $this->assertDatabaseHas('hr_audit_entries', ['action' => 'access.grant', 'user_id' => $super->id]);

        $this->actingAs($manager)->post(route('hr.devices.store'), $this->deviceInput())
            ->assertRedirect();
        $device = Device::query()->sole();
        $otherDevice = Device::query()->create([
            'company_id' => $this->otherBranch->company_id, 'branch_id' => $this->otherBranch->id,
            'name' => 'Foreign device', 'scheme' => 'http', 'host' => '192.0.2.3',
            'port' => 80, 'username' => 'other', 'password' => 'test-only',
        ]);

        $this->get(route('hr.devices'))->assertOk()->assertSee('Lobby Clock')->assertDontSee('Foreign device');
        $this->get(route('hr.devices.show', $otherDevice))->assertNotFound();
        $this->delete(route('hr.devices.destroy', $otherDevice))->assertNotFound();
        $otherDevice->delete();
        $this->get(route('hr.devices', ['retired' => 1]))->assertOk()->assertDontSee('Foreign device');
        $this->post(route('hr.devices.restore', $otherDevice))->assertNotFound();

        DB::table('branch_statuses')->insert(['id' => 2, 'name' => 'Inactive', 'sign' => 'INA', 'color' => 'grey']);
        $this->branch->update(['branch_status_id' => 2]);
        $this->get(route('hr.devices.show', $device))->assertNotFound();
        $this->branch->update(['branch_status_id' => 1]);

        $this->actingAs($super)->post(route('hr.access.update'), array_replace($grant, ['action' => 'revoke']))
            ->assertRedirect();
        $this->actingAs($manager)->get(route('hr.devices.show', $device))->assertNotFound();
    }

    public function test_device_credentials_are_encrypted_and_input_values_are_not_echoed(): void
    {
        $manager = $this->createTestUser($this->userForeignKeys);
        $manager->assignRole('hr_manager');
        DB::table('hr_branch_access')->insert(['user_id' => $manager->id, 'branch_id' => $this->branch->id]);

        $this->actingAs($manager)->post(route('hr.devices.store'), $this->deviceInput())->assertRedirect();
        $device = Device::query()->sole();
        $raw = DB::table('hr_devices')->find($device->id);
        $this->assertNotSame('terminal-user', $raw->username);
        $this->assertNotSame('terminal-secret', $raw->password);
        $this->assertSame('terminal-user', $device->username);
        $this->assertSame('terminal-secret', $device->password);
        $this->assertArrayNotHasKey('password', $device->toArray());

        $this->get(route('hr.devices.edit', $device))->assertOk()
            ->assertDontSee('terminal-user')->assertDontSee('terminal-secret');

        $changed = array_replace($this->deviceInput(), ['name' => 'Lobby East', 'device_username' => null, 'password' => null]);
        $this->put(route('hr.devices.update', $device), $changed)->assertRedirect();
        $this->assertSame('terminal-secret', $device->fresh()->password);
        $this->assertSame('Lobby East', $device->fresh()->name);

        $this->postJson(route('hr.devices.store'), array_replace($this->deviceInput(), ['host' => 'https://host/path']))
            ->assertUnprocessable()->assertJsonValidationErrors('host');
        $this->delete(route('hr.devices.destroy', $device))->assertRedirect(route('hr.devices'));
        $this->assertSoftDeleted($device);
    }

    public function test_only_super_admins_can_configure_the_default_access_plan_as_a_pair(): void
    {
        $manager = $this->createTestUser($this->userForeignKeys)->assignRole('hr_manager');
        DB::table('hr_branch_access')->insert(['user_id' => $manager->id, 'branch_id' => $this->branch->id]);
        $this->actingAs($manager)->post(route('hr.devices.store'), $this->deviceInput())->assertRedirect();
        $device = Device::query()->sole();
        $url = route('hr.devices.default-access', $device);
        $this->put($url, ['door' => 1, 'template' => 4])->assertForbidden();

        $super = $this->createTestUser($this->userForeignKeys + ['username' => 'root', 'email' => 'root@example.test']);
        $super->assignRole(Role::findOrCreate('super_admin', 'web'));
        $this->actingAs($super)->putJson($url, ['door' => 1, 'template' => null])->assertUnprocessable()
            ->assertJsonValidationErrors('template');
        $this->put($url, ['door' => 1, 'template' => 4])->assertRedirect(route('hr.devices.edit', $device));
        $this->assertSame(['door' => 1, 'template' => 4], $device->fresh()->default_access_plan);
        $this->assertDatabaseHas('hr_audit_entries', ['action' => 'device.default_access', 'subject_id' => $device->id]);

        $this->actingAs($manager)->putJson(route('hr.devices.update', $device), array_replace($this->deviceInput(), ['port' => 8080]))
            ->assertUnprocessable()->assertJsonValidationErrors('device');
        $this->actingAs($super)->put($url, ['door' => null, 'template' => null])->assertRedirect();
        $this->assertNull($device->fresh()->default_access_plan);
    }

    public function test_ingestion_is_append_only_and_deduplicates_across_transports(): void
    {
        $device = Device::query()->create([
            'company_id' => $this->branch->company_id, 'branch_id' => $this->branch->id,
            'name' => 'Lobby Clock', 'scheme' => 'http', 'host' => '192.0.2.2',
            'port' => 80, 'username' => 'terminal-user', 'password' => 'terminal-secret',
        ]);
        $event = [
            'external_employee_id' => 'unknown-42', 'direction' => 'in', 'method' => 'fingerprint',
            'occurred_at' => CarbonImmutable::parse('2026-10-18T08:00:00+07:00'),
            'fingerprint' => 'never persisted',
        ];
        $sameEvent = array_replace($event, ['occurred_at' => CarbonImmutable::parse('2026-10-18T01:00:00Z')]);
        $ingestor = app(AttendanceIngestor::class);

        $this->assertSame(['received' => 1, 'inserted' => 1], $ingestor->ingest($device, [$event], 'push'));
        $this->assertSame(['received' => 1, 'inserted' => 0], $ingestor->ingest($device, [$sameEvent], 'pull'));
        $this->assertSame(['received' => 0, 'inserted' => 0], $ingestor->ingest(
            $device, [array_replace($event, ['external_employee_id' => '888888'])], 'stream',
        ));

        $stored = AttendanceEvent::query()->sole();
        $this->assertSame('2026-10-18T01:00:00+00:00', $stored->occurred_at->toIso8601String());
        $this->assertSame('unknown-42', $stored->external_employee_id);
        $this->assertSame('push', $stored->source);
        $this->assertNull($stored->safe_metadata);
        $this->expectException(LogicException::class);
        $stored->delete();
    }

    public function test_employee_sync_records_an_unconfirmed_plan_and_can_retry(): void
    {
        $manager = $this->createTestUser($this->userForeignKeys)->assignRole('hr_manager');
        DB::table('hr_branch_access')->insert(['user_id' => $manager->id, 'branch_id' => $this->branch->id]);
        $this->actingAs($manager)->post(route('hr.devices.store'), $this->deviceInput())->assertRedirect();
        $device = Device::query()->sole();
        $device->update(['default_access_plan' => ['door' => 1, 'template' => 4]]);
        $employee = Employee::query()->create([
            'company_id' => $this->branch->company_id, 'branch_id' => $this->branch->id,
            'employee_code' => 'SYNC-01', 'first_name_en' => 'Fixture', 'last_name_en' => 'Employee',
        ]);
        $device->mappings()->create(['employee_id' => $employee->id, 'external_employee_id' => 'SYNC-01', 'sync_status' => 'linked']);

        config(['hr.device_networks' => ['192.0.2.2']]);
        $persist = false;
        $user = ['employeeNo' => 'SYNC-01', 'name' => 'Fixture Employee', 'userType' => 'normal', 'doorRight' => '', 'RightPlan' => []];
        Http::fake(function (Request $request) use (&$persist, &$user) {
            return match (parse_url($request->url(), PHP_URL_PATH)) {
                '/ISAPI/AccessControl/UserInfo/Search' => Http::response(['UserInfoSearch' => ['totalMatches' => 1, 'UserInfo' => [$user]]]),
                '/ISAPI/AccessControl/UserRightPlanTemplate/4' => Http::response(['UserRightPlanTemplate' => ['enable' => true]]),
                '/ISAPI/AccessControl/UserInfo/Modify' => (function () use ($request, $persist, &$user) {
                    $this->assertSame('1', $request['UserInfo']['doorRight']);
                    $this->assertSame([['doorNo' => 1, 'planTemplateNo' => '4']], $request['UserInfo']['RightPlan']);
                    if ($persist) {
                        $user = $request['UserInfo'];
                    }

                    return Http::response(['statusCode' => 1]);
                })(),
            };
        });

        $url = route('hr.devices.people.sync', $device);
        $this->post($url, ['employee_id' => $employee->id])->assertSessionHasErrors(['device' => __('hr-device.access_plan_unconfirmed')]);
        $this->assertDatabaseHas('hr_device_employees', ['employee_id' => $employee->id, 'sync_status' => 'failed', 'last_error' => 'access_plan_unconfirmed']);

        $persist = true;
        $this->post($url, ['employee_id' => $employee->id])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('hr_device_employees', ['employee_id' => $employee->id, 'sync_status' => 'synced', 'last_error' => null]);
    }

    public function test_retired_device_can_be_restored_inactive_with_its_original_history(): void
    {
        $manager = $this->createTestUser($this->userForeignKeys)->assignRole('hr_manager');
        $viewer = $this->createTestUser($this->userForeignKeys + ['username' => 'viewer', 'email' => 'viewer@example.test'])->assignRole('hr_viewer');
        foreach ([$manager, $viewer] as $user) {
            DB::table('hr_branch_access')->insert(['user_id' => $user->id, 'branch_id' => $this->branch->id]);
        }

        $this->actingAs($manager)->post(route('hr.devices.store'), $this->deviceInput())->assertRedirect();
        $device = Device::query()->sole();
        app(AttendanceIngestor::class)->ingest($device, [[
            'external_employee_id' => 'unknown-42', 'direction' => 'in', 'method' => 'card',
            'occurred_at' => CarbonImmutable::parse('2026-12-10T08:00:00+07:00'),
        ]], 'pull');

        $this->delete(route('hr.devices.destroy', $device))->assertRedirect(route('hr.devices'));
        $retired = route('hr.devices', ['retired' => 1]);
        $restore = route('hr.devices.restore', $device);
        $this->actingAs($viewer)->get($retired)->assertForbidden();
        $this->post($restore)->assertForbidden();

        $this->actingAs($manager)->get(route('hr.devices'))->assertOk()->assertDontSee('Lobby Clock');
        $this->get($retired)->assertOk()->assertSee('Lobby Clock');
        $this->postJson(route('hr.devices.store'), $this->deviceInput())->assertUnprocessable()
            ->assertJsonPath('errors.host.0', __('hr-device.endpoint_taken'));

        $this->post($restore)->assertRedirect(route('hr.devices.edit', $device));
        $this->assertDatabaseHas('hr_devices', ['id' => $device->id, 'active' => false, 'deleted_at' => null, 'push_token_hash' => null]);
        $this->assertDatabaseHas('hr_audit_entries', ['action' => 'device.restore', 'subject_id' => $device->id, 'user_id' => $manager->id]);
        $this->assertDatabaseHas('hr_attendance_events', ['device_id' => $device->id, 'external_employee_id' => 'unknown-42']);
        $this->assertDatabaseCount('hr_devices', 1);
        $this->get(route('hr.devices'))->assertOk()->assertSee('Lobby Clock');
        $this->post($restore)->assertNotFound();
    }

    public function test_employee_sync_creates_and_audits_a_mapping_and_blocks_existing_unlinked_users(): void
    {
        $manager = $this->createTestUser($this->userForeignKeys)->assignRole('hr_manager');
        DB::table('hr_branch_access')->insert(['user_id' => $manager->id, 'branch_id' => $this->branch->id]);
        $this->actingAs($manager)->post(route('hr.devices.store'), $this->deviceInput())->assertRedirect();
        $device = Device::query()->sole();

        $employee = Employee::query()->create([
            'company_id' => $this->branch->company_id, 'branch_id' => $this->branch->id,
            'employee_code' => 'TEMP-01', 'first_name_en' => 'Test', 'last_name_en' => 'Employee',
            'employment_status' => 'active',
        ]);
        $other = Employee::query()->create([
            'company_id' => $this->otherBranch->company_id, 'branch_id' => $this->otherBranch->id,
            'employee_code' => 'OTHER-01', 'first_name_en' => 'Other', 'last_name_en' => 'Employee',
            'employment_status' => 'active',
        ]);

        $adapter = Mockery::mock(DeviceAdapter::class);
        $this->mock(DeviceAdapterFactory::class)->shouldReceive('for')->twice()->withArgs(
            fn (Device $scoped) => $device->is($scoped)
        )->andReturn($adapter);
        $adapter->shouldReceive('findUser')->twice()->with('TEMP-01')
            ->andReturn(null, ['type' => 'normal', 'active' => true, 'protected' => false]);
        $adapter->shouldReceive('upsertUser')->once()->with('TEMP-01', 'Test Employee', true);
        $adapter->shouldReceive('findUser')->once()->with('ALREADY-USED')
            ->andReturn(['type' => 'normal', 'active' => true, 'protected' => false]);

        $url = route('hr.devices.people.sync', $device);
        $this->post($url, ['employee_id' => $other->id])->assertNotFound();
        $this->post($url, ['employee_id' => $employee->id, 'external_id' => 'ALREADY-USED'])
            ->assertSessionHasErrors('device');
        $this->assertDatabaseCount('hr_device_employees', 0);
        $this->post($url, ['employee_id' => $employee->id])->assertSessionHas('hr_status');
        $this->assertDatabaseHas('hr_device_employees', [
            'employee_id' => $employee->id, 'external_employee_id' => 'TEMP-01', 'sync_status' => 'synced',
        ]);
        $this->assertDatabaseHas('hr_audit_entries', [
            'action' => 'device.employee_sync', 'subject_id' => $device->id, 'user_id' => $manager->id,
        ]);
    }

    private function deviceInput(): array
    {
        return [
            'branch_id' => $this->branch->id, 'name' => 'Lobby Clock', 'host' => '192.0.2.2',
            'port' => 80, 'scheme' => 'http', 'device_username' => 'terminal-user', 'password' => 'terminal-secret',
            'timezone' => 'Asia/Bangkok', 'active' => true,
        ];
    }

    private function makeBranch(string $name): Branch
    {
        $company = Company::query()->create(['company_name_th' => $name, 'company_name_en' => $name, 'tax_no' => $name]);

        return Branch::withoutEvents(fn () => Branch::query()->create([
            'company_id' => $company->id, 'branch_code' => $name,
            'name_th' => $name, 'name_en' => $name, 'branch_status_id' => 1,
        ]));
    }
}
