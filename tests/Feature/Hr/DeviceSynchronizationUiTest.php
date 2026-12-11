<?php

namespace Tests\Feature\Hr;

use App\Jobs\Hr\SynchronizeAttendance;
use App\Livewire\Hr\DeviceSynchronization;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Hr\Device;
use App\Models\User;
use Database\Seeders\HrPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class DeviceSynchronizationUiTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private Device $device;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(HrPermissionSeeder::class);
        $this->manager = $this->createTestUser([
            'user_type_id' => $this->createTestUserType()->id,
            'user_status_id' => $this->createTestUserStatus()->id,
        ])->assignRole('hr_manager');
        $company = Company::query()->create(['company_name_th' => 'บริษัท', 'company_name_en' => 'Company', 'tax_no' => 'erp-sync']);
        DB::table('branch_statuses')->insert(['id' => 1, 'name' => 'Active', 'sign' => 'ACT', 'color' => 'green']);
        $branch = Branch::withoutEvents(fn () => Branch::query()->create([
            'company_id' => $company->id, 'branch_code' => 'CLOCK-BRANCH', 'branch_status_id' => 1,
            'name_th' => 'สาขา', 'name_en' => 'Clock Branch',
        ]));
        $this->device = Device::query()->create([
            'name' => 'Fixture Clock', 'company_id' => $company->id, 'branch_id' => $branch->id,
            'host' => '192.0.2.58', 'scheme' => 'http', 'port' => 80, 'username' => 'clock-user', 'password' => 'fixture-only',
            'timezone' => 'Asia/Bangkok', 'active' => true,
        ]);
        DB::table('hr_branch_access')->insert(['branch_id' => $branch->id, 'user_id' => $this->manager->id]);
    }

    public function test_manual_and_historical_requests_enqueue_scoped_jobs(): void
    {
        Queue::fake();
        config(['hr.sync_manual_history_days' => 2]);
        $url = route('hr.devices.attendance-sync', $this->device);
        $detail = route('hr.devices.show', $this->device);

        $this->actingAs($this->manager)->from($detail)->post($url)
            ->assertRedirect($detail)->assertSessionHas('hr_status', __('hr-device.sync_queued'));
        Queue::assertPushed(SynchronizeAttendance::class, fn (SynchronizeAttendance $job) => $job->deviceId === $this->device->id
            && $job->actorId === $this->manager->id && $job->from === null && $job->to === null && ! $job->scheduled);

        $this->from($detail)->post($url, ['historical' => '1', 'from' => '2026-12-10', 'to' => '2026-12-11'])->assertRedirect($detail);
        Queue::assertPushed(SynchronizeAttendance::class, fn (SynchronizeAttendance $job) => $job->deviceId === $this->device->id
            && $job->actorId === $this->manager->id && ! $job->scheduled
            && $job->from === '2026-12-10T00:00:00+07:00' && $job->to === '2026-12-11T23:59:59+07:00');

        $this->postJson($url, ['historical' => '1'])->assertUnprocessable()->assertJsonValidationErrors(['from', 'to']);
        $this->postJson($url, ['from' => '2026-12-11', 'to' => '2026-12-10'])->assertUnprocessable()->assertJsonValidationErrors('to');
        $this->postJson($url, ['from' => '2026-12-10', 'to' => '2026-12-12'])->assertUnprocessable()->assertJsonValidationErrors('to');

        $this->device->update(['active' => false]);
        $this->from($detail)->post($url)->assertRedirect($detail)->assertSessionHasErrors('device');
        $this->device->update(['active' => true]);

        DB::table('hr_branch_access')->where('user_id', $this->manager->id)->delete();
        $this->post($url)->assertNotFound();
        Queue::assertPushed(SynchronizeAttendance::class, 2);
    }

    public function test_device_edit_persists_polling_preferences_and_clears_old_schedule(): void
    {
        $this->assertTrue($this->device->automatic_sync_enabled);
        $this->assertSame(5, $this->device->sync_interval_minutes);
        $this->device->update(['next_sync_at' => '2026-12-11 10:00:00']);
        $input = $this->device->only(['name', 'branch_id', 'scheme', 'host', 'port', 'timezone', 'active']) + [
            'automatic_sync_enabled' => false, 'sync_interval_minutes' => 15,
        ];
        $url = route('hr.devices.update', $this->device);

        $this->actingAs($this->manager)->putJson($url, array_replace($input, ['sync_interval_minutes' => 0]))
            ->assertUnprocessable()->assertJsonValidationErrors('sync_interval_minutes');
        $this->put($url, $input)->assertRedirect(route('hr.devices.show', $this->device));
        $this->assertDatabaseHas('hr_devices', [
            'id' => $this->device->id, 'automatic_sync_enabled' => false, 'sync_interval_minutes' => 15, 'next_sync_at' => null,
        ]);
    }

    public function test_device_status_shows_progress_and_attendance_error_history(): void
    {
        config(['hr.sync_enabled' => true, 'app.timezone' => 'Asia/Bangkok']);
        $originalTimezone = date_default_timezone_get();
        date_default_timezone_set('Asia/Bangkok');
        try {
            $this->assertSynchronizationProgress();
        } finally {
            date_default_timezone_set($originalTimezone);
        }
    }

    private function assertSynchronizationProgress(): void
    {
        $this->device->update(['next_sync_at' => '2026-12-11 07:04:00']);
        $this->device->syncRuns()->create([
            'operation' => 'pull', 'status' => 'running', 'started_at' => '2026-12-11 07:01:00', 'inserted' => 12, 'received' => 18,
        ]);
        $this->device->syncRuns()->create([
            'operation' => 'reconcile', 'status' => 'failed', 'started_at' => '2026-12-11 07:00:00', 'failure_code' => 'pull_failed',
        ]);
        $this->device->syncRuns()->create([
            'operation' => 'probe', 'status' => 'failed', 'started_at' => '2026-12-11 06:58:00', 'failure_code' => 'probe_failed',
        ]);

        $this->actingAs($this->manager)->get(route('hr.devices.show', $this->device))->assertOk()
            ->assertSee('Synchronization progress')->assertSee('2026-12-11 14:04:00')->assertSee('Running')
            ->assertSeeHtml('<dt>Received</dt><dd>18</dd>')
            ->assertSeeHtml('<dt>Newly imported events</dt><dd>12</dd>');

        $progress = Livewire::actingAs($this->manager)->test(DeviceSynchronization::class, ['deviceId' => $this->device->id])
            ->assertSee('probe_failed')->set('failuresOnly', true)->assertSee('pull_failed')->assertDontSee('probe_failed');

        DB::table('hr_branch_access')->where('user_id', $this->manager->id)->delete();
        $progress->call('$refresh')->assertNotFound();
    }
}
