<?php

namespace Tests\Feature\Hr;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Hr\AttendanceEvent;
use App\Models\Hr\Device;
use App\Models\Hr\Employee;
use App\Services\Hr\AttendancePuller;
use App\Services\Hr\Devices\DeviceAdapter;
use App\Services\Hr\Devices\DeviceAdapterFactory;
use App\Services\Hr\Devices\DeviceException;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

class AttendanceCheckpointTest extends TestCase
{
    private ?string $databasePath = null;

    private Device $device;

    protected function setUp(): void
    {
        parent::setUp();

        $databasePath = tempnam(sys_get_temp_dir(), 'erp-hr-checkpoint-');
        $this->assertIsString($databasePath);
        $this->databasePath = $databasePath;
        $this->connectToTestDatabase();
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();

        $company = Company::query()->create([
            'company_name_en' => 'Sync Test Company', 'company_name_th' => 'Sync Test Company', 'tax_no' => '1',
        ]);
        DB::table('branch_statuses')->insert(['id' => 1, 'name' => 'Active', 'sign' => 'ACT', 'color' => 'green']);
        $branch = Branch::withoutEvents(fn () => Branch::query()->create([
            'company_id' => $company->id, 'branch_code' => 'TEST-SYNC', 'branch_status_id' => 1,
        ]));
        $this->device = $this->device($branch, '192.0.2.11');
    }

    protected function tearDown(): void
    {
        if ($this->databasePath !== null) {
            DB::purge('sqlite');
            unlink($this->databasePath);
        }

        parent::tearDown();
    }

    public function test_paginated_isapi_pull_records_serial_and_utc_time_without_biometric_payloads(): void
    {
        config(['hr.device_networks' => [$this->device->host]]);
        $this->travelTo($this->instant('2026-12-11T13:00:00Z'));
        $this->device->update(['attendance_cursor_at' => '2026-12-11 12:00:00']);
        $employee = Employee::query()->create([
            'company_id' => $this->device->company_id, 'branch_id' => $this->device->branch_id,
            'employee_code' => 'SYNC01', 'first_name_en' => 'Test', 'last_name_en' => 'Employee',
        ]);
        $this->device->mappings()->create(['employee_id' => $employee->id, 'external_employee_id' => 'SYNC01']);
        $offsets = [];
        $searchId = null;
        $start = $this->isapiRow(301, '2026-12-11T19:10:00+07:00', 'checkIn');
        $denied = array_replace($start, ['minor' => 6, 'serialNo' => 302]);
        $end = $this->isapiRow(303, '2026-12-11T19:58:00+07:00', 'checkOut');

        Http::preventStrayRequests();
        Http::fake(['http://192.0.2.11/ISAPI/AccessControl/AcsEvent*' => function (Request $request) use (&$offsets, &$searchId, $start, $denied, $end) {
            $query = $request['AcsEventCond'];
            $this->assertFalse($query['picEnable']);
            $this->assertSame('2026-12-11T18:45:00+07:00', $query['startTime']);
            $this->assertSame('2026-12-11T20:00:00+07:00', $query['endTime']);
            $offsets[] = $offset = $query['searchResultPosition'];
            $searchId ??= $query['searchID'];
            $this->assertSame($searchId, $query['searchID']);

            return Http::response(['AcsEvent' => [
                'responseStatusStrg' => $offset === 0 ? 'MORE' : 'OK',
                'totalMatches' => 3, 'InfoList' => $offset === 0 ? [$start, $denied] : [$end],
            ]]);
        }]);

        $this->assertSame(['received' => 2, 'inserted' => 2], app(AttendancePuller::class)->run($this->device));
        $this->assertSame([0, 2], $offsets);
        $saved = AttendanceEvent::query()->oldest('occurred_at')->get();
        $this->assertSame('2026-12-11T12:10:00+00:00', $saved[0]->occurred_at->toAtomString());
        $this->assertSame('301', (string) $saved[0]->safe_metadata['vendor_event_id']);
        $this->assertSame(5, $saved[0]->safe_metadata['major']);
        $this->assertSame('303', (string) $saved[1]->safe_metadata['vendor_event_id']);
        $this->assertStringNotContainsString('private-test-media', $saved->toJson());
        $this->assertDatabaseHas('hr_attendance_days', ['employee_id' => $employee->id, 'work_date' => '2026-12-11', 'status' => 'complete']);
        $this->assertSame('2026-12-11 13:00:00', $this->checkpoint());
    }

    public function test_interrupted_incremental_pull_resumes_after_restart_from_the_verified_checkpoint(): void
    {
        $this->travelTo($now = $this->instant('2026-12-11T09:00:00Z'));
        $this->device->update(['attendance_cursor_at' => '2026-12-11 01:00:00']);
        $startedAt = $this->matchesInstant('2026-12-11T00:45:00Z');
        $endedAt = $this->matchesInstant('2026-12-11T09:00:00Z');
        $firstPage = ['events' => [$this->event('2026-12-11T01:30:00Z', '411')], 'next_offset' => 30];
        $adapter = $this->fakeAdapter($this->device);
        $adapter->shouldReceive('attendanceEvents')->once()->ordered()->with($startedAt, $endedAt, 0, 30)->andReturn($firstPage);
        $adapter->shouldReceive('attendanceEvents')->once()->ordered()->with($startedAt, $endedAt, 30, 30)
            ->andReturnUsing(function () {
                $this->assertDatabaseHas('hr_device_sync_runs', [
                    'device_id' => $this->device->id, 'status' => 'running', 'received' => 1, 'inserted' => 1,
                ]);

                throw new DeviceException('Simulated disconnect');
            });

        try {
            app(AttendancePuller::class)->run($this->device);
            $this->fail('An interrupted page must fail the pull.');
        } catch (DeviceException $exception) {
            $this->assertSame('Simulated disconnect', $exception->getMessage());
        }

        $this->assertSame('2026-12-11 01:00:00', $this->checkpoint());
        $this->assertDatabaseHas('hr_device_sync_runs', [
            'device_id' => $this->device->id, 'status' => 'failed', 'received' => 1, 'inserted' => 1,
        ]);
        $abandonedRun = $this->device->syncRuns()->create([
            'operation' => 'pull', 'status' => 'running', 'started_at' => $now,
        ]);
        $deviceId = $this->device->id;
        DB::purge('sqlite');
        $this->refreshApplication();
        $this->connectToTestDatabase();
        $this->travelTo($now);
        $this->device = Device::query()->findOrFail($deviceId);
        $this->assertSame('2026-12-11 01:00:00', $this->checkpoint());

        $adapter = $this->fakeAdapter($this->device);
        $adapter->shouldReceive('attendanceEvents')->once()->ordered()->with($startedAt, $endedAt, 0, 30)->andReturn($firstPage);
        $adapter->shouldReceive('attendanceEvents')->once()->ordered()->with($startedAt, $endedAt, 30, 30)->andReturn([
            'events' => [$this->event('2026-12-11T04:30:00Z', '412')], 'next_offset' => null,
        ]);

        $this->assertSame(['received' => 2, 'inserted' => 1], app(AttendancePuller::class)->run($this->device));
        $this->assertDatabaseCount('hr_attendance_events', 2);
        $this->assertSame('2026-12-11 09:00:00', $this->checkpoint());
        $this->assertDatabaseHas('hr_device_sync_runs', [
            'id' => $abandonedRun->id, 'status' => 'failed', 'failure_code' => 'interrupted',
        ]);
    }

    public function test_delayed_first_poll_uses_provisioning_time_for_the_initial_lookback(): void
    {
        $this->device->forceFill(['created_at' => $this->instant('2026-12-02T08:00:00Z')])->save();
        $this->travelTo($this->instant('2026-12-11T13:00:00Z'));
        config(['hr.sync_initial_days' => 1, 'hr.sync_window_days' => 14]);
        $this->fakeAdapter($this->device)->shouldReceive('attendanceEvents')->once()
            ->with($this->matchesInstant('2026-12-01T08:00:00Z'), $this->matchesInstant('2026-12-11T13:00:00Z'), 0, 30)
            ->andReturn(['events' => [$this->event('2026-12-07T04:00:00Z', '451')], 'next_offset' => null]);

        $this->assertSame(['received' => 1, 'inserted' => 1], app(AttendancePuller::class)->run($this->device));
        $this->assertSame('2026-12-11 13:00:00', $this->checkpoint());
    }

    public function test_historical_sync_recovers_old_events_idempotently_without_moving_the_live_checkpoint(): void
    {
        $this->device->update(['attendance_cursor_at' => '2026-12-11 12:00:00']);
        $from = $this->instant('2026-12-08T00:00:00Z');
        $to = $this->instant('2026-12-08T23:59:59Z');
        $adapter = $this->fakeAdapter($this->device);
        $adapter->shouldReceive('attendanceEvents')->twice()->with($from, $to, 0, 30)->andReturn([
            'events' => [
                $this->event('2026-12-08T04:30:00Z', '501'),
                $this->event('2026-12-08T04:30:00Z', '502'),
                $this->event('2026-12-08T04:30:00+00:00', '501'),
                $this->event('2026-12-08T04:30:00Z', null),
                $this->event('2026-12-08T04:35:00Z', null),
                $this->event('2026-12-08T04:35:00Z', '503'),
            ],
            'next_offset' => null,
        ]);

        $puller = app(AttendancePuller::class);
        $this->assertSame(['received' => 6, 'inserted' => 3], $puller->run($this->device, null, $from, $to));
        $this->assertSame(['received' => 6, 'inserted' => 0], $puller->run($this->device, null, $from, $to));
        $this->assertSame('2026-12-11 12:00:00', $this->checkpoint());
        $this->assertDatabaseCount('hr_attendance_events', 3);
    }

    public function test_device_lock_prevents_overlap_without_blocking_another_device(): void
    {
        $this->travelTo($this->instant('2026-12-11T13:00:00Z'));
        $deviceTwo = $this->device($this->device->branch, '192.0.2.12');
        $factory = $this->mock(DeviceAdapterFactory::class);
        $adapter = Mockery::mock(DeviceAdapter::class);
        $factory->shouldReceive('for')->once()->with(Mockery::on(fn (Device $record) => $record->is($deviceTwo)))->andReturn($adapter);
        $adapter->shouldReceive('attendanceEvents')->once()->andReturn([
            'events' => [$this->event('2026-12-11T04:00:00Z', '601')], 'next_offset' => null,
        ]);

        $lock = Cache::lock('hr:device:pull:'.$this->device->id, 600);
        $this->assertTrue($lock->get());
        try {
            $puller = app(AttendancePuller::class);
            $this->assertNull($puller->run($this->device));
            $this->assertSame(['received' => 1, 'inserted' => 1], $puller->run($deviceTwo));
        } finally {
            $lock->release();
        }

        $this->assertNull($this->checkpoint());
        $this->assertSame('2026-12-11 13:00:00', $deviceTwo->fresh()->getRawOriginal('attendance_cursor_at'));
        $this->assertDatabaseHas('hr_attendance_events', ['device_id' => $deviceTwo->id]);
        $this->assertDatabaseMissing('hr_attendance_events', ['device_id' => $this->device->id]);
    }

    public function test_persistence_failure_leaves_the_checkpoint_and_events_uncommitted(): void
    {
        $this->travelTo($this->instant('2026-12-11T13:00:00Z'));
        $this->device->update(['attendance_cursor_at' => '2026-12-11 12:00:00']);
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER fail_event_persistence BEFORE INSERT ON hr_attendance_events
            WHEN NEW.occurred_at = '2026-12-11 12:31:00'
            BEGIN SELECT RAISE(ABORT, 'Simulated persistence error'); END;
            SQL);
        $this->fakeAdapter($this->device)->shouldReceive('attendanceEvents')->once()->andReturn([
            'events' => [
                $this->event('2026-12-11T12:30:00Z', '701'),
                $this->event('2026-12-11T12:31:00Z', '702'),
            ], 'next_offset' => null,
        ]);

        try {
            app(AttendancePuller::class)->run($this->device);
            $this->fail('A persistence error must fail the pull.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('Simulated persistence error', $exception->getMessage());
        }

        $this->assertSame('2026-12-11 12:00:00', $this->checkpoint());
        $this->assertDatabaseCount('hr_attendance_events', 0);
        $this->assertDatabaseHas('hr_device_sync_runs', ['device_id' => $this->device->id, 'status' => 'failed']);
    }

    private function connectToTestDatabase(): void
    {
        config([
            'database.default' => 'sqlite', 'database.connections.sqlite.url' => null,
            'database.connections.sqlite.database' => $this->databasePath,
        ]);
        DB::purge('sqlite');
    }

    private function device(Branch $branch, string $host): Device
    {
        return Device::query()->create([
            'company_id' => $branch->company_id, 'branch_id' => $branch->id,
            'name' => 'Fixture Clock', 'host' => $host, 'port' => 80, 'scheme' => 'http',
            'username' => 'fixture', 'password' => 'test-only', 'timezone' => 'Asia/Bangkok',
        ]);
    }

    private function fakeAdapter(Device $device): DeviceAdapter
    {
        $adapter = Mockery::mock(DeviceAdapter::class);
        $this->mock(DeviceAdapterFactory::class)->shouldReceive('for')
            ->with(Mockery::on(fn (Device $record) => $record->is($device)))->andReturn($adapter);

        return $adapter;
    }

    private function checkpoint(): ?string
    {
        return $this->device->fresh()->getRawOriginal('attendance_cursor_at');
    }

    private function instant(string $time): CarbonImmutable
    {
        return CarbonImmutable::parse($time);
    }

    private function matchesInstant(string $time): mixed
    {
        return Mockery::on(fn (CarbonImmutable $actual) => $actual->equalTo($this->instant($time)));
    }

    private function event(string $time, ?string $serial): array
    {
        return [
            'external_employee_id' => 'SYNC01', 'occurred_at' => $this->instant($time),
            'direction' => 'in', 'method' => 'card', 'vendor_event_id' => $serial,
        ];
    }

    private function isapiRow(int $serial, string $instant, string $status): array
    {
        return [
            'employeeNoString' => 'SYNC01', 'major' => 5, 'minor' => 38, 'serialNo' => $serial,
            'cardReaderNo' => 1, 'time' => $instant, 'attendanceStatus' => $status,
            'picture' => 'private-test-media', 'fingerprintTemplate' => 'private-test-media',
        ];
    }
}
