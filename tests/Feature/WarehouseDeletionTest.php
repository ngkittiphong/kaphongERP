<?php

namespace Tests\Feature;

use App\Livewire\Warehouse\WarehouseDetail;
use App\Livewire\Warehouse\WarehouseList;
use App\Models\Branch;
use App\Models\BranchStatus;
use App\Models\Company;
use App\Models\Product;
use App\Models\ProductGroup;
use App\Models\ProductStatus;
use App\Models\ProductType;
use App\Models\Warehouse;
use App\Models\WarehouseStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class WarehouseDeletionTest extends TestCase
{
    use RefreshDatabase;

    public function test_deleting_a_warehouse_preserves_its_stock_and_hides_it_from_the_list(): void
    {
        $warehouse = $this->createWarehouse();
        $product = Product::create([
            'product_type_id' => ProductType::create(['name' => 'Test Type'])->id,
            'product_group_id' => ProductGroup::create(['name' => 'Test Group'])->id,
            'product_status_id' => ProductStatus::create(['name' => 'Active'])->id,
            'name' => 'Stock history fixture',
        ]);
        $stock = $warehouse->warehouseProducts()->create(['product_id' => $product->id, 'balance' => 5]);
        $this->assertDatabaseHas('warehouse_statuses', ['id' => 0, 'name' => 'Delete']);
        Livewire::test(WarehouseList::class)->assertSee($warehouse->name);

        Livewire::test(WarehouseDetail::class)
            ->call('loadWarehouse', $warehouse->id)
            ->dispatch('deleteWarehouse', warehouseId: $warehouse->id)
            ->assertHasNoErrors()
            ->assertDispatched('warehouseDeleted')
            ->assertDispatched('warehouseListUpdated')
            ->assertSet('warehouse', null);

        Livewire::test(WarehouseList::class)->assertDontSee($warehouse->name);
        $this->assertDatabaseHas('warehouses', ['id' => $warehouse->id, 'warehouse_status_id' => 0]);
        $this->assertDatabaseHas('warehouses_products', ['id' => $stock->id, 'balance' => 5]);
    }

    public function test_a_failed_delete_shows_a_message_and_keeps_the_warehouse(): void
    {
        $warehouse = $this->createWarehouse();
        WarehouseStatus::whereKey(0)->delete();

        Livewire::test(WarehouseDetail::class)
            ->call('loadWarehouse', $warehouse->id)
            ->dispatch('deleteWarehouse', warehouseId: $warehouse->id)
            ->assertHasErrors('general')
            ->assertSee('Failed to delete warehouse. Please try again.')
            ->assertDontSee('SQLSTATE')
            ->assertNotDispatched('warehouseDeleted');

        $this->assertDatabaseHas('warehouses', ['id' => $warehouse->id, 'warehouse_status_id' => 1]);
    }

    private function createWarehouse(): Warehouse
    {
        $this->actingAs($this->createTestUser([
            'user_status_id' => $this->createTestUserStatus()->id,
            'user_type_id' => $this->createTestUserType()->id,
        ]));
        $company = Company::create([
            'company_name_th' => 'Test Company',
            'company_name_en' => 'Test Company',
            'tax_no' => '0000000000001',
        ]);
        $active = ['name' => 'Active', 'sign' => 'ACT', 'color' => 'green'];
        BranchStatus::create($active);
        WarehouseStatus::create($active);
        $branch = Branch::create([
            'company_id' => $company->id,
            'branch_code' => 'BR-TEST',
            'name_th' => 'Warehouse Test Branch',
        ]);

        return $branch->warehouses()->sole();
    }
}
