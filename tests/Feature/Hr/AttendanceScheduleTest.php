<?php

namespace Tests\Feature\Hr;

use App\Jobs\Hr\CheckAttendanceDeviceHealth;
use App\Jobs\Hr\SynchronizeAttendance;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Hr\Device;
use App\Services\Hr\AttendancePuller;
use App\Services\Hr\Devices\DeviceAdapter;
use App\Services\Hr\Devices\DeviceAdapterFactory;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class AttendanceScheduleTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();

        config(['hr.sync_enabled' => true]);
        $company = Company::query()->create(['company_name_en' => 'Sync Test', 'company_name_th' => 'Sync Test', 'tax_no' => '2222']);
        DB::table('branch_statuses')->insert(['id' => 1, 'name' => 'Active', 'sign' => 'ACT', 'color' => 'green']);
        $this->branch = Branch::withoutEvents(fn () => Branch::query()->create([
            'company_id' => $company->id, 'branch_code' => 'SYNC-TEST', 'branch_status_id' => 1,
        ]));
    }

    public function test_minute_scheduler_queues_due_polls_and_health_for_operational_devices(): void
    {
        Queue::fake();
        $this->travelTo(CarbonImmutable::parse('2026-12-11T18:59:00Z'));
        $due = $this->device(10);
        $future = $this->device(11, ['next_sync_at' => '2026-12-11 19:01:00', 'last_health_checked_at' => '2026-12-11 18:59:00']);
        $manual = $this->device(12, ['automatic_sync_enabled' => false]);
        $this->device(13, ['active' => false]);

        $scheduled = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains($event->command ?? '', 'hr:attendance:dispatch'));
        $this->assertNotNull($scheduled);
        $this->assertSame('* * * * *', $scheduled->expression);
        $this->assertSame(5, $due->sync_interval_minutes);

        $this->artisan('hr:attendance:dispatch')->assertSuccessful();

        Queue::assertPushed(SynchronizeAttendance::class, fn ($job) => $job->deviceId === $due->id && $job->scheduled && $job->from === null);
        Queue::assertPushed(SynchronizeAttendance::class, 1);
        Queue::assertPushed(CheckAttendanceDeviceHealth::class, fn ($job) => $job->deviceId === $due->id);
        Queue::assertPushed(CheckAttendanceDeviceHealth::class, fn ($job) => $job->deviceId === $manual->id);
        Queue::assertPushed(CheckAttendanceDeviceHealth::class, 2);
        Queue::assertNotPushed(CheckAttendanceDeviceHealth::class, fn ($job) => $job->deviceId === $future->id);
    }

    public function test_global_scheduler_switch_disables_automatic_dispatch(): void
    {
        Queue::fake();
        $this->device(10);
        config(['hr.sync_enabled' => false]);

        $this->artisan('hr:attendance:dispatch')->assertSuccessful();
        Queue::assertNothingPushed();
    }

    public function test_reconciliation_starts_at_two_in_bangkok_and_recovers_missed_days(): void
    {
        Queue::fake();
        config(['hr.timezone' => 'UTC']);
        $this->travelTo(CarbonImmutable::parse('2026-12-11T19:00:00Z'));
        $new = $this->device(10, ['next_sync_at' => '2026-12-11 19:02:00']);
        $behind = $this->device(11, ['last_reconciled_on' => '2026-12-09', 'next_sync_at' => '2026-12-11 19:02:00']);
        $this->device(12, ['last_reconciled_on' => '2026-12-11', 'next_sync_at' => '2026-12-11 19:02:00']);

        $this->artisan('hr:attendance:dispatch')->assertSuccessful();

        Queue::assertPushed(SynchronizeAttendance::class, fn ($job) => $job->deviceId === $new->id
            && $job->from === '2026-12-11T00:00:00+07:00' && $job->to === '2026-12-11T23:59:59+07:00');
        Queue::assertPushed(SynchronizeAttendance::class, fn ($job) => $job->deviceId === $behind->id && $job->reconcileDate === '2026-12-10');
        Queue::assertPushed(SynchronizeAttendance::class, 2);
        $this->assertSame('2026-12-09', $behind->fresh()->last_reconciled_on->toDateString());
    }

    public function test_successful_job_updates_the_poll_interval_or_reconciliation_completion(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-11T19:00:12Z'));
        $device = $this->device(10, ['sync_interval_minutes' => 12]);
        $this->mock(AttendancePuller::class, fn ($mock) => $mock->shouldReceive('run')->twice()
            ->withArgs(fn (Device $input) => $input->id === $device->id)
            ->andReturn(['received' => 3, 'inserted' => 2]));

        app()->call([new SynchronizeAttendance($device->id, scheduled: true), 'handle']);
        $this->assertSame('2026-12-11 19:12:00', $device->fresh()->getRawOriginal('next_sync_at'));

        $history = new SynchronizeAttendance($device->id, from: '2026-12-11T00:00:00+07:00', to: '2026-12-11T23:59:59+07:00',
            scheduled: true, reconcileDate: '2026-12-11');
        app()->call([$history, 'handle']);
        $this->assertSame('2026-12-11', $device->fresh()->getRawOriginal('last_reconciled_on'));
        app()->call([$history, 'handle']);
    }

    public function test_queued_automatic_work_honors_the_latest_device_settings(): void
    {
        $device = $this->device(10, ['automatic_sync_enabled' => false]);
        $this->mock(AttendancePuller::class)->shouldNotReceive('run');

        app()->call([new SynchronizeAttendance($device->id, scheduled: true), 'handle']);
        $this->assertNull($device->fresh()->next_sync_at);
    }

    public function test_one_device_health_failure_leaves_other_devices_online_and_rechecks_next_minute(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-11T18:59:00Z'));
        $offline = $this->device(10, ['last_seen_at' => '2026-12-11 18:58:00']);
        $online = $this->device(11, ['serial_number' => 'clock-11']);
        $failingAdapter = Mockery::mock(DeviceAdapter::class);
        $failingAdapter->shouldReceive('deviceInfo')->once()->andThrow(new RuntimeException('test transport outage'));
        $healthyAdapter = Mockery::mock(DeviceAdapter::class);
        $healthyAdapter->shouldReceive('deviceInfo')->once()->andReturn(['serial_number' => 'clock-11']);
        $factory = $this->mock(DeviceAdapterFactory::class);
        $factory->shouldReceive('for')->once()->with(Mockery::on(fn ($device) => $device->id === $offline->id))->andReturn($failingAdapter);
        $factory->shouldReceive('for')->once()->with(Mockery::on(fn ($device) => $device->id === $online->id))->andReturn($healthyAdapter);

        (new CheckAttendanceDeviceHealth($offline->id))->handle($factory);
        (new CheckAttendanceDeviceHealth($online->id))->handle($factory);

        $this->assertFalse($offline->fresh()->online());
        $this->assertSame('offline', $offline->fresh()->health_status);
        $this->assertTrue($online->fresh()->online());
        $this->assertSame('2026-12-11 18:59:00', $online->fresh()->getRawOriginal('last_health_checked_at'));

        Queue::fake();
        $this->artisan('hr:attendance:dispatch')->assertSuccessful();
        Queue::assertNotPushed(CheckAttendanceDeviceHealth::class);
        $this->travel(1)->minutes();
        $this->artisan('hr:attendance:dispatch')->assertSuccessful();
        Queue::assertPushed(CheckAttendanceDeviceHealth::class, 2);
    }

    public function test_actual_database_queue_deduplicates_due_jobs_per_device_and_keeps_health_independent(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-11T18:59:00Z'));
        $device = $this->device(10);
        $this->device(11);

        $this->artisan('hr:attendance:dispatch')->assertSuccessful();
        $this->artisan('hr:attendance:dispatch')->assertSuccessful();

        $this->assertSame(2, DB::table('jobs')->where('queue', 'hr-attendance')->count());
        $this->assertSame(2, DB::table('jobs')->where('queue', 'hr-health')->count());
        $this->assertGreaterThan((new SynchronizeAttendance(1))->timeout, config('queue.connections.hr-attendance.retry_after'));

        SynchronizeAttendance::dispatch($device->id, actorId: 1);
        SynchronizeAttendance::dispatch($device->id, actorId: 1);
        SynchronizeAttendance::dispatch($device->id, actorId: 2);
        $this->assertSame(4, DB::table('jobs')->where('queue', 'hr-attendance')->count());
    }

    private function device(int $address, array $attributes = []): Device
    {
        return Device::query()->create($attributes + [
            'company_id' => $this->branch->company_id, 'branch_id' => $this->branch->id,
            'name' => 'Clock '.$address, 'host' => '192.0.2.'.$address, 'port' => 80, 'scheme' => 'http',
            'username' => 'demo', 'password' => 'isolated-test', 'timezone' => 'Asia/Bangkok',
        ]);
    }
}
