<?php

namespace Tests\Feature\Hr;

use App\Jobs\Hr\SynchronizeAttendance;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Hr\Device;
use App\Services\Hr\Devices\DeviceAdapter;
use App\Services\Hr\Devices\DeviceAdapterFactory;
use App\Services\Hr\Devices\DeviceException;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

class AttendanceQueueWorkerTest extends TestCase
{
    use RefreshDatabase;

    public function test_failed_device_retries_after_backoff_without_delaying_another_device(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-11T06:00:00Z'));
        config(['hr.sync_enabled' => true]);
        $company = Company::query()->create(['company_name_en' => 'Queue Company', 'company_name_th' => 'Queue Company', 'tax_no' => '0999900012223']);
        DB::table('branch_statuses')->insert(['id' => 1, 'name' => 'Active', 'sign' => 'ACT', 'color' => 'green']);
        $branch = Branch::withoutEvents(fn () => Branch::query()->create([
            'company_id' => $company->id, 'branch_code' => 'QUEUE-TEST', 'branch_status_id' => 1,
        ]));
        $attributes = [
            'company_id' => $company->id, 'branch_id' => $branch->id, 'scheme' => 'http', 'port' => 80,
            'username' => 'fixture', 'password' => 'fixture-only', 'attendance_cursor_at' => '2026-12-11 05:10:00',
        ];
        $offline = Device::query()->create($attributes + ['name' => 'Retry clock', 'host' => '192.0.2.10']);
        $online = Device::query()->create($attributes + ['name' => 'Healthy clock', 'host' => '192.0.2.11']);

        $retryAdapter = Mockery::mock(DeviceAdapter::class);
        $replayStart = Mockery::on(fn (CarbonImmutable $from) => $from->toDateTimeString() === '2026-12-11 04:55:00');
        $retryAdapter->shouldReceive('attendanceEvents')->once()->with($replayStart, Mockery::any(), 0, 30)
            ->andThrow(new DeviceException('Synthetic connection loss.'));
        $retryAdapter->shouldReceive('attendanceEvents')->once()->with($replayStart, Mockery::any(), 0, 30)
            ->andReturn($this->page('QUEUE-RETRY'));
        $healthyAdapter = Mockery::mock(DeviceAdapter::class);
        $healthyAdapter->shouldReceive('attendanceEvents')->once()->andReturn($this->page('QUEUE-HEALTHY'));
        $factory = $this->mock(DeviceAdapterFactory::class);
        $factory->shouldReceive('for')->twice()->with(Mockery::on(fn (Device $device) => $device->is($offline)))->andReturn($retryAdapter);
        $factory->shouldReceive('for')->once()->with(Mockery::on(fn (Device $device) => $device->is($online)))->andReturn($healthyAdapter);

        SynchronizeAttendance::dispatch($offline->id, scheduled: true);
        SynchronizeAttendance::dispatch($online->id, scheduled: true);
        $this->assertDatabaseCount('jobs', 2);
        $this->runWorkerOnce();

        $this->assertDatabaseHas('hr_device_sync_runs', ['device_id' => $offline->id, 'status' => 'failed', 'failure_code' => 'pull_failed']);
        $this->assertSame('2026-12-11 05:10:00', $offline->fresh()->getRawOriginal('attendance_cursor_at'));
        $backoff = (new SynchronizeAttendance($offline->id))->backoff;
        $this->assertSame([30, 90, 270], $backoff);
        $this->assertDatabaseHas('jobs', ['attempts' => 1, 'available_at' => now()->timestamp + $backoff[0]]);

        $this->runWorkerOnce();
        $this->assertDatabaseHas('hr_attendance_events', ['device_id' => $online->id, 'external_employee_id' => 'QUEUE-HEALTHY']);
        $this->assertDatabaseMissing('hr_attendance_events', ['device_id' => $offline->id]);
        $this->assertDatabaseCount('jobs', 1);

        $this->travel($backoff[0])->seconds();
        $this->runWorkerOnce();
        $this->assertDatabaseHas('hr_attendance_events', ['device_id' => $offline->id, 'external_employee_id' => 'QUEUE-RETRY']);
        $this->assertDatabaseHas('hr_device_sync_runs', ['device_id' => $offline->id, 'status' => 'succeeded', 'inserted' => 1]);
        $this->assertSame('2026-12-11 06:00:30', $offline->fresh()->getRawOriginal('attendance_cursor_at'));
        $this->assertDatabaseCount('jobs', 0);
    }

    private function runWorkerOnce(): void
    {
        $this->artisan('queue:work', [
            'connection' => 'hr-attendance', '--queue' => 'hr-attendance', '--once' => true, '--sleep' => 0,
        ])->assertSuccessful();
    }

    private function page(string $identity): array
    {
        return ['events' => [[
            'external_employee_id' => $identity, 'occurred_at' => CarbonImmutable::parse('2026-12-11T05:22:00Z'),
            'method' => 'card', 'direction' => 'in', 'vendor_event_id' => '42',
        ]], 'next_offset' => null];
    }
}
