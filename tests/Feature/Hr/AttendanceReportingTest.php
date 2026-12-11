<?php

namespace Tests\Feature\Hr;

use App\Livewire\Hr\AttendanceRegister;
use App\Livewire\Hr\AttendanceReports;
use App\Models\Hr\AttendanceDay;
use App\Models\Hr\AttendanceEvent;
use App\Models\Hr\Department;
use App\Models\Hr\Device;
use App\Models\Hr\DeviceEmployee;
use App\Models\Hr\Employee;
use App\Models\User;
use App\Services\Hr\AttendanceIngestor;
use App\Services\Hr\AttendanceQueries;
use Carbon\CarbonImmutable;
use Database\Seeders\HrPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class AttendanceReportingTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private int $companyId;

    private int $branch;

    private int $otherBranch;

    protected function beforeRefreshingDatabase(): void
    {
        if (config('database.default') === 'sqlite') {
            $this->assertSame(':memory:', config('database.connections.sqlite.database'));

            return;
        }

        $this->assertSame('mysql', config('database.default'));
        $this->assertTrue((bool) env('HR_TEST_MYSQL', false), 'Opt in to the disposable MySQL fixture.');
        $this->assertSame('127.0.0.1', config('database.connections.mysql.host'));
        $this->assertStringStartsWith('kaphongerp_hr_verify_', config('database.connections.mysql.database'));
    }

    protected function setUp(): void
    {
        parent::setUp();

        config(['hr.timezone' => 'Asia/Bangkok']);
        $this->seed(HrPermissionSeeder::class);
        $this->manager = $this->createTestUser([
            'user_type_id' => $this->createTestUserType()->id,
            'user_status_id' => $this->createTestUserStatus()->id,
        ])->assignRole('hr_manager');
        $this->companyId = DB::table('companies')->insertGetId([
            'company_name_en' => 'Example Company', 'company_name_th' => 'บริษัททดสอบ', 'tax_no' => 'TEST001',
        ]);
        DB::table('branch_statuses')->insert(['id' => 1, 'name' => 'Active', 'sign' => 'ACT', 'color' => 'green']);
        $this->branch = $this->addBranch('B01');
        $this->otherBranch = $this->addBranch('B02');
        $this->grantBranch($this->branch);
    }

    public function test_bounded_replay_matches_overnight_events_and_scopes_all_source_branches(): void
    {
        $employee = $this->employee('NIGHT-01', $this->branch);
        $first = $this->device($this->branch, '192.0.2.1');
        $second = $this->device($this->otherBranch, '192.0.2.2');
        $this->map($first, $employee);
        $this->map($second, $employee);

        $this->event($second, '2026-12-12T06:00:00+07:00', 'out');
        $this->assertSame('missing_in', AttendanceDay::query()->sole()->status);
        $this->event($first, '2026-12-11T22:00:00+07:00', 'in');
        $this->event($second, '2026-12-12T06:00:00+07:00', 'out');

        $day = AttendanceDay::query()->sole();
        $this->assertSame('2026-12-11', $day->work_date);
        $this->assertSame(28800, $day->elapsed_seconds);
        $this->assertSame(2, AttendanceEvent::query()->count());
        $this->assertDatabaseCount('hr_attendance_day_sources', 2);

        $this->actingAs($this->manager);
        $query = ['period' => 'daily', 'from' => '2026-12-11'];
        $this->get(route('hr.reports.print', $query))->assertOk()->assertDontSee('NIGHT-01');
        Livewire::test(AttendanceRegister::class)->call('edit', $day->id)->assertStatus(404);

        $this->grantBranch($this->otherBranch);
        $this->get(route('hr.reports.print', $query))->assertOk()->assertSee('NIGHT-01')->assertSee('08:00:00');
        $employee->update(['branch_id' => $this->otherBranch]);
        DB::table('hr_branch_access')->where('user_id', $this->manager->id)->where('branch_id', $this->otherBranch)->delete();
        $this->get(route('hr.reports.print', $query))->assertOk()->assertDontSee('NIGHT-01');
    }

    public function test_correction_is_validated_audited_and_retained_after_raw_event_replay(): void
    {
        $this->actingAs($this->manager);
        $employee = $this->employee('EMP-01', $this->branch);
        $device = $this->device($this->branch, '192.0.2.1');
        $this->map($device, $employee);
        $this->event($device, '2026-12-11T08:00:07+07:00', 'in');
        $day = AttendanceDay::query()->sole();

        Livewire::test(AttendanceRegister::class)
            ->call('edit', $day->id)
            ->assertSet('arrival', '2026-12-11T08:00:07')
            ->set('departure', '2026-12-11T06:00')
            ->set('reason', 'Operator confirmed checkout')
            ->call('save')->assertHasErrors('departure')
            ->set('departure', '2026-12-12T01:00')
            ->set('reason', '')
            ->call('save')->assertHasErrors('reason')
            ->set('reason', 'Operator confirmed checkout')
            ->call('save')->assertHasNoErrors()
            ->assertSee('Operator confirmed checkout');

        $day->refresh();
        $audit = $day->corrections()->sole();
        $this->assertSame('confirmed', $day->check_in_origin);
        $this->assertSame('manual', $day->check_out_origin);
        $this->assertSame('missing_out', $audit->before['status']);
        $this->assertSame('complete', $audit->after['status']);
        $this->assertSame($this->manager->id, $audit->corrected_by);

        $this->event($device, '2026-12-11T18:00:00+07:00', 'out');
        $beforeReplay = $audit->after;
        $afterReplay = $day->fresh()->snapshot();
        ksort($beforeReplay);
        ksort($afterReplay);
        $this->assertSame($beforeReplay, $afterReplay);
        $this->assertSame(2, AttendanceEvent::query()->count());
        $this->assertDatabaseCount('hr_attendance_corrections', 1);
    }

    public function test_dashboard_reports_and_csv_use_local_dates_and_tenant_filters(): void
    {
        $department = Department::query()->create(['company_id' => $this->companyId, 'name_en' => 'Operations']);
        $employee = $this->employee('=1+2', $this->branch, $department->id);
        $device = $this->device($this->branch, '192.0.2.1');
        $this->map($device, $employee);
        $this->event($device, '2026-12-11T08:00:00+07:00', null);
        $this->event($device, '2026-12-11T17:00:00+07:00', null);
        $this->event($device, '2026-12-11T18:00:00+07:00', null, 'UNKNOWN');

        $this->actingAs($this->manager)->get(route('hr.dashboard'))->assertOk()
            ->assertSee('class="material-menu" id="top"', false)
            ->assertSee('Unmapped employee')->assertDontSee('UNKNOWN');

        Livewire::test(AttendanceReports::class)
            ->set('filters.period', 'monthly')
            ->set('filters.from', '2026-12-20')
            ->set('filters.employee', $employee->id)
            ->set('filters.department', $department->id)
            ->set('filters.branch', $this->branch)
            ->set('filters.device', $device->id)
            ->set('filters.status', 'complete')
            ->call('applyFilters')
            ->assertHasNoErrors()->assertSee('2026-12-11 08:00:00')
            ->assertSee('Inferred');

        $query = ['period' => 'monthly', 'from' => '2026-12-11', 'device' => $device->id];
        $csv = $this->withSession(['locale' => 'th'])->get(route('hr.reports.export', $query))->assertOk()->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('สมชาย', $csv);
        $this->assertStringContainsString("'=1+2", $csv);
        $this->assertStringContainsString('2026-12-11 08:00:00', $csv);
        $this->assertStringNotContainsString('UNKNOWN', $csv);

        $reporter = $this->createTestUser([
            'username' => 'reports-user', 'email' => 'reports@example.test',
            'user_type_id' => $this->manager->user_type_id, 'user_status_id' => $this->manager->user_status_id,
        ])
            ->givePermissionTo('hr.reports.view');
        $this->actingAs($reporter)->get(route('hr.reports.export', $query))->assertForbidden();
        $this->get(route('hr.dashboard'))->assertForbidden();
        $this->assertSame(0, app(AttendanceQueries::class)->days($reporter)->count());
    }

    private function addBranch(string $code): int
    {
        return DB::table('branches')->insertGetId([
            'company_id' => $this->companyId, 'branch_code' => $code, 'name_en' => $code, 'branch_status_id' => 1,
        ]);
    }

    private function grantBranch(int $branch): void
    {
        DB::table('hr_branch_access')->insert(['user_id' => $this->manager->id, 'branch_id' => $branch]);
    }

    private function employee(string $code, int $branch, ?int $department = null): Employee
    {
        return Employee::query()->create([
            'company_id' => $this->companyId, 'branch_id' => $branch, 'department_id' => $department,
            'employee_code' => $code, 'first_name_en' => 'Sam', 'last_name_en' => 'Employee',
            'first_name_th' => 'สมชาย', 'last_name_th' => 'ทดสอบ',
        ]);
    }

    private function device(int $branch, string $host): Device
    {
        return Device::query()->create([
            'company_id' => $this->companyId, 'branch_id' => $branch,
            'name' => 'Clock '.$branch, 'scheme' => 'http', 'host' => $host,
            'port' => 80, 'username' => 'terminal-user', 'password' => 'test-only',
        ]);
    }

    private function map(Device $device, Employee $employee): void
    {
        DeviceEmployee::query()->create([
            'device_id' => $device->id, 'employee_id' => $employee->id, 'external_employee_id' => 'SCAN-1',
        ]);
    }

    private function event(Device $device, string $at, ?string $direction, string $identity = 'SCAN-1'): void
    {
        app(AttendanceIngestor::class)->ingest($device, [[
            'external_employee_id' => $identity, 'occurred_at' => CarbonImmutable::parse($at),
            'direction' => $direction, 'method' => 'card',
        ]], 'pull');
    }
}
