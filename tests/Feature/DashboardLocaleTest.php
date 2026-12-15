<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\BranchStatus;
use App\Models\CheckStockReport;
use App\Models\Company;
use App\Models\TransferSlip;
use App\Models\TransferSlipStatus;
use App\Models\Warehouse;
use App\Models\WarehouseStatus;
use App\Services\Dashboard\DashboardService;
use App\Services\TranslationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class DashboardLocaleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['cache.default' => 'database', 'cache.stores.database.connection' => config('database.default')]);
        $user = $this->createTestUser([
            'user_status_id' => $this->createTestUserStatus()->id,
            'user_type_id' => $this->createTestUserType()->id,
        ]);
        $user->givePermissionTo(Permission::findOrCreate('menu.dashboard', 'web'));
        $this->actingAs($user);
    }

    public function test_dashboard_can_reload_from_the_database_cache_without_switching_languages(): void
    {
        $this->get('/')->assertOk();
        $this->get('/')->assertOk()->assertSee('testuser · Active');

        $cache = DB::table('cache')->where('key', 'like', '%dashboard:%')->pluck('value');
        $this->assertNotEmpty($cache);
        foreach ($cache as $payload) {
            $this->assertStringNotContainsString(auth()->user()->getAuthPassword(), $payload);
            $this->assertDoesNotMatchRegularExpression('/[OC]:\d+:"/', $payload);
        }
    }

    public function test_dashboard_switches_to_thai_and_back_with_a_warm_database_cache(): void
    {
        $translations = app(TranslationService::class);
        $translations->set('dashboard.title', 'th', 'แดชบอร์ด');
        $translations->set('dashboard.performance.sales', 'th', 'ยอดขาย');

        $this->get('/')->assertOk()->assertSee('Dashboard');
        $this->postJson('/language/switch', ['locale' => 'th'])->assertOk()->assertSessionHas('locale', 'th');
        $this->get('/')->assertOk()->assertSee('แดชบอร์ด')->assertSee('<span class="text-semibold">ยอดขาย</span>', false);
        $this->get('/')->assertOk()->assertSee('แดชบอร์ด');
        $this->postJson('/language/switch', ['locale' => 'en'])->assertOk()->assertSessionHas('locale', 'en');
        $this->get('/')->assertOk()->assertSee('Dashboard')->assertDontSee('ยอดขาย');
    }

    public function test_warm_cache_preserves_transfer_and_stock_check_details(): void
    {
        $user = auth()->user();
        $status = ['name' => 'Active', 'sign' => 'ACT', 'color' => 'green'];
        $branch = Branch::withoutEvents(fn () => Branch::create([
            'company_id' => Company::create(['company_name_en' => 'Test', 'company_name_th' => 'ทดสอบ', 'tax_no' => 'test'])->id,
            'branch_status_id' => BranchStatus::create($status)->id,
            'branch_code' => 'TEST', 'name_en' => 'Test', 'name_th' => 'ทดสอบ',
        ]));
        $warehouse = [
            'branch_id' => $branch->id, 'user_create_id' => $user->id,
            'warehouse_status_id' => WarehouseStatus::create($status)->id,
            'date_create' => now(), 'avr_remain_price' => 0,
        ];
        $from = Warehouse::create($warehouse + ['name' => 'Source', 'main_warehouse' => true]);
        $to = Warehouse::create($warehouse + ['name' => 'Destination', 'main_warehouse' => false]);
        TransferSlip::create([
            'transfer_slip_number' => 'TEST-001', 'company_name' => 'Test',
            'user_request_id' => $user->id, 'user_request_name' => $user->username, 'date_request' => now(),
            'warehouse_origin_id' => $from->id, 'warehouse_origin_name' => $from->name,
            'warehouse_destination_id' => $to->id, 'warehouse_destination_name' => $to->name,
            'total_quantity' => 1, 'transfer_slip_status_id' => TransferSlipStatus::create($status)->id,
        ]);
        CheckStockReport::create([
            'user_create_id' => $user->id, 'warehouse_id' => $to->id, 'datetime_create' => now(), 'closed' => false,
        ]);
        $dashboard = app(DashboardService::class);
        $initial = $dashboard->getActivityStream($user);
        $this->assertSame($initial, $dashboard->getActivityStream($user));
        $this->assertSame('Destination', $initial['stock_checks'][0]['warehouse']);
        $this->get('/')->assertOk()->assertSee('TEST-001')->assertSee('Source → Destination');
    }
}
