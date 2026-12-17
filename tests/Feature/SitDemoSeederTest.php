<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Hr\AttendanceDay;
use App\Models\Hr\Device;
use App\Models\Hr\Employee;
use App\Models\User;
use App\Models\WarehouseProduct;
use App\Services\Hr\AttendanceQueries;
use Database\Seeders\SitDemoSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SitDemoSeederTest extends TestCase
{
    use RefreshDatabase;

    private User $operator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-17 11:00:00', 'Asia/Bangkok'));
        Http::preventStrayRequests();
        Queue::fake();
        $this->operator = $this->createTestUser([
            'username' => 'sit.admin',
            'user_status_id' => $this->createTestUserStatus()->id,
            'user_type_id' => $this->createTestUserType()->id,
        ]);
    }

    public function test_sit_data_survives_a_repeat_run_with_balanced_inventory_and_no_hardware(): void
    {
        $role = Role::findOrCreate('super_admin');
        foreach (['menu.products', 'menu.branch', 'menu.warehouse'] as $name) {
            $role->givePermissionTo(Permission::findOrCreate($name));
        }
        $this->operator->assignRole($role);
        $this->operator->givePermissionTo(Permission::findOrCreate('menu.dashboard'));
        $original = $this->operator->fresh()->getAttributes();
        $this->seed(SitDemoSeeder::class);
        $this->travel(1)->day();
        $this->seed(SitDemoSeeder::class);

        foreach ([
            'companies' => 1, 'branches' => 2, 'warehouses' => 2, 'products' => 8,
            'warehouses_products' => 16, 'inventories' => 34, 'transfer_slips' => 2,
            'transfer_slip_details' => 2, 'check_stock_reports' => 2, 'check_stock_details' => 16,
            'hr_departments' => 3, 'hr_positions' => 3, 'hr_employees' => 6, 'hr_devices' => 2,
            'hr_device_employees' => 6, 'hr_attendance_events' => 64, 'hr_attendance_days' => 36,
            'users' => 1, 'model_has_roles' => 1, 'model_has_permissions' => 1, 'hr_branch_access' => 0,
        ] as $table => $count) {
            $this->assertDatabaseCount($table, $count);
        }
        $this->assertSame($original, $this->operator->fresh()->getAttributes());
        $this->assertSame(0, Employee::whereNotNull('user_id')->count());
        $this->assertSame(0, Device::where('active', true)->orWhere('automatic_sync_enabled', true)->count());
        $this->assertSame(64, DB::table('hr_attendance_events')->where('source', 'demo')->count());
        $this->assertSame(28, AttendanceDay::where('status', 'complete')->count());
        $this->assertSame(8, AttendanceDay::where('status', 'missing_out')->count());
        $this->assertSame(36, app(AttendanceQueries::class)->days($this->operator)->count());
        $this->assertSame(2, WarehouseProduct::where('balance', '<=', 10)->count());
        foreach (WarehouseProduct::all() as $item) {
            $balance = 0;
            $moves = DB::table('inventories')->where('warehouse_id', $item->warehouse_id)
                ->where('product_id', $item->product_id)->orderBy('date_activity')->orderBy('id')->get();
            foreach ($moves as $move) {
                $balance += $move->quantity_move;
                $this->assertSame($balance, $move->remaining);
            }
            $this->assertSame($balance, $item->balance);
        }
        $this->actingAs($this->operator)->withSession(['locale' => 'th'])
            ->get('/hr')->assertOk()->assertSee('ข้อมูลจำลอง')->assertSee('SIT Offline');
        $this->get('/')->assertOk()->assertSee('SIT-TF-002');
        foreach (['/hr/employees', '/hr/reports', '/menu/menu_product', '/menu/menu_branch',
            '/menu/menu_warehouse', '/menu/menu_warehouse_transfer', '/menu/menu_warehouse_checkstock'] as $page) {
            $this->get($page)->assertOk();
        }
        $this->withSession(['locale' => 'en'])->get('/hr')->assertOk()->assertSee('Demo data');
        Queue::assertNothingPushed();
    }

    public function test_conflicting_device_rolls_back_even_the_stock_and_transfer_records(): void
    {
        $company = Company::create(['company_name_en' => 'Other', 'company_name_th' => 'อื่น', 'tax_no' => 'other']);
        DB::table('branch_statuses')->insert(['id' => 1, 'name' => 'Active', 'sign' => 'ALT', 'color' => 'green']);
        $branch = DB::table('branches')->insertGetId(['branch_code' => 'OTHER', 'company_id' => $company->id, 'branch_status_id' => 1]);
        Device::create([
            'name' => 'Existing', 'company_id' => $company->id, 'branch_id' => $branch,
            'host' => '192.0.2.202', 'username' => 'example', 'password' => fake()->password(), 'active' => false,
        ]);
        try {
            (new SitDemoSeeder)->run();
            $this->fail('A conflicting address must abort the fixture.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('hr_devices.host', $e->getMessage());
        }
        $this->assertDatabaseCount('companies', 1);
        $this->assertDatabaseCount('hr_devices', 1);
        $this->assertDatabaseHas('branch_statuses', ['id' => 1, 'sign' => 'ALT']);
        foreach (['products', 'warehouses', 'transfer_slips', 'inventories', 'hr_employees', 'hr_attendance_events'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }

    public function test_refuses_an_unapproved_environment(): void
    {
        app()->detectEnvironment(fn () => 'production');
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('restricted to KaphongERP SIT');
        (new SitDemoSeeder)->run();
    }
}
