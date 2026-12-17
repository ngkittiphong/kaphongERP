<?php

namespace Tests\Feature;

use App\Livewire\Branch\BranchDetail;
use App\Livewire\Branch\BranchList;
use App\Models\Branch;
use App\Models\BranchStatus;
use App\Models\Company;
use App\Models\WarehouseStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class BranchDetailTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs($this->createTestUser([
            'user_status_id' => $this->createTestUserStatus()->id,
            'user_type_id' => $this->createTestUserType()->id,
        ]));

        $this->company = Company::create([
            'company_name_th' => 'บริษัททดสอบ',
            'company_name_en' => 'Test Company',
            'tax_no' => '0000000000001',
        ]);

        $active = ['name' => 'Active', 'sign' => 'ACT', 'color' => 'green'];
        BranchStatus::create($active);
        BranchStatus::create(['name' => 'Inactive', 'sign' => 'INA', 'color' => 'grey']);
        WarehouseStatus::create($active);
    }

    public function test_branch_can_be_created_edited_and_deactivated_with_its_main_warehouse_intact(): void
    {
        Livewire::test(BranchDetail::class)
            ->call('displayAddBranchForm')
            ->set('branch_code', 'BR-TEST')
            ->set('name_th', 'สาขาทดสอบ')
            ->set('email', 'branch@example.test')
            ->call('saveBranch')
            ->assertHasNoErrors();

        $branch = Branch::where('branch_code', 'BR-TEST')->sole();
        $this->assertEquals(1, $branch->branch_status_id);
        $mainWarehouse = $branch->warehouses()->sole();
        $this->assertTrue($mainWarehouse->main_warehouse);

        Livewire::test(BranchDetail::class)
            ->call('loadBranch', $branch->id)
            ->call('displayEditBranchForm')
            ->set('name_th', 'สาขาที่แก้ไข')
            ->call('updateBranch')
            ->assertHasNoErrors();

        $this->assertSame('สาขาที่แก้ไข', $branch->fresh()->name_th);

        Livewire::test(BranchDetail::class)
            ->call('loadBranch', $branch->id)
            ->call('displayEditBranchForm')
            ->set('branch_status_id', '2')
            ->call('updateBranch')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('branches', [
            'id' => $branch->id,
            'name_th' => 'สาขาที่แก้ไข',
            'branch_status_id' => 2,
            'deleted_at' => null,
        ]);
        $this->assertSame($mainWarehouse->getAttributes(), $branch->warehouses()->sole()->getAttributes());
    }

    public function test_branch_saves_still_validate_branch_fields(): void
    {
        $branch = $this->createBranch();

        Livewire::test(BranchDetail::class)
            ->call('displayAddBranchForm')
            ->set('branch_code', $branch->branch_code)
            ->call('saveBranch')
            ->assertHasErrors(['branch_code' => 'unique', 'name_th' => 'required']);

        $this->assertDatabaseCount('branches', 1);

        Livewire::test(BranchDetail::class)
            ->call('loadBranch', $branch->id)
            ->call('displayEditBranchForm')
            ->set('branch_status_id', '0')
            ->call('updateBranch')
            ->assertHasErrors(['branch_status_id' => 'in']);

        $this->assertEquals(1, $branch->fresh()->branch_status_id);
    }

    public function test_adding_a_warehouse_still_requires_a_warehouse_name(): void
    {
        $branch = $this->createBranch();

        Livewire::test(BranchDetail::class)
            ->call('loadBranch', $branch->id)
            ->call('displayAddWarehouseForm')
            ->call('createWarehouse')
            ->assertHasErrors(['warehouseName' => 'required'])
            ->set('warehouseName', 'Additional Warehouse')
            ->call('createWarehouse')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('warehouses', [
            'branch_id' => $branch->id,
            'name' => 'Additional Warehouse',
            'main_warehouse' => false,
        ]);
    }

    public function test_branch_can_be_deleted_without_a_deleted_status_and_keeps_its_warehouse_history(): void
    {
        $branch = Branch::create([
            'company_id' => $this->company->id,
            'name_th' => 'Branch to delete',
        ]);
        $mainWarehouse = $branch->warehouses()->sole();
        $nextBranchCode = Branch::generateBranchCode($this->company->id);
        $this->assertDatabaseMissing('branch_statuses', ['id' => 0]);

        Livewire::test(BranchList::class)->assertSee($branch->branch_code);
        Livewire::test(BranchDetail::class)
            ->call('loadBranch', $branch->id)
            ->dispatch('deleteBranch', branchId: $branch->id)
            ->assertHasNoErrors()
            ->assertSet('branch', null)
            ->assertDispatched('branchListRefreshRequested');

        $this->assertSoftDeleted($branch);
        Livewire::test(BranchList::class)->assertDontSee($branch->branch_code);
        $this->assertSame($nextBranchCode, Branch::generateBranchCode($this->company->id));
        $this->assertSame($mainWarehouse->getAttributes(), $mainWarehouse->fresh()->getAttributes());
        $this->assertTrue($mainWarehouse->fresh()->branch->is($branch));
    }

    public function test_head_office_cannot_be_deleted(): void
    {
        $branch = $this->createBranch();
        $branch->update(['is_head_office' => true]);

        Livewire::test(BranchDetail::class)
            ->call('loadBranch', $branch->id)
            ->dispatch('deleteBranch', branchId: $branch->id)
            ->assertHasErrors('general')
            ->assertSee('Cannot delete head office branch');

        $this->assertNotSoftDeleted($branch);
    }

    private function createBranch(): Branch
    {
        return Branch::create([
            'company_id' => $this->company->id,
            'branch_code' => 'BR-EXISTING',
            'name_th' => 'สาขาเดิม',
        ]);
    }
}
