<?php

namespace Tests\Feature\Hr;

use App\Livewire\Hr\EmployeeDetail;
use App\Livewire\Hr\EmployeeDirectory;
use App\Livewire\Hr\OrganizationDirectory;
use App\Models\Hr\Department;
use App\Models\Hr\Employee;
use App\Models\User;
use Database\Seeders\HrPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class OrganizationEmployeeTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private int $companyId;

    private int $branchOneId;

    private int $branchTwoId;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $typeId = DB::table('user_types')->insertGetId(['name' => 'Admin', 'sign' => 'admin', 'created_at' => now(), 'updated_at' => now()]);
        $statusId = DB::table('user_statuses')->insertGetId(['name' => 'Active', 'sign' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        $this->companyId = DB::table('companies')->insertGetId([
            'company_name_th' => 'บริษัททดสอบ', 'company_name_en' => 'Test Company', 'tax_no' => 'test',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('branch_statuses')->insert(['id' => 1, 'name' => 'Active', 'sign' => 'ACT', 'color' => 'green', 'created_at' => now(), 'updated_at' => now()]);
        $this->branchOneId = $this->insertBranch('B001', 'Head Office');
        $this->branchTwoId = $this->insertBranch('B002', 'Other Branch');
        $this->seed(HrPermissionSeeder::class);
        $this->manager = User::create([
            'username' => 'hr-manager', 'email' => 'hr@example.test', 'password' => 'test-password',
            'user_type_id' => $typeId, 'user_status_id' => $statusId,
        ]);
        $role = Role::findOrCreate('hr_manager', 'web');
        $this->manager->assignRole($role);
        DB::table('hr_branch_access')->insert([
            ['user_id' => $this->manager->id, 'branch_id' => $this->branchOneId],
            ['user_id' => $this->manager->id, 'branch_id' => $this->branchTwoId],
        ]);
        $this->actingAs($this->manager);
    }

    public function test_manager_can_create_company_department_and_employee_with_audit_trail(): void
    {
        $directory = Livewire::test(OrganizationDirectory::class)
            ->set('companyId', $this->companyId)
            ->call('startCreate', 'department')
            ->set('nameEn', 'Operations')
            ->set('nameTh', 'ปฏิบัติการ')
            ->set('code', 'OPS')
            ->call('save')
            ->assertHasNoErrors();
        $directory->assertSet('companyId', $this->companyId);

        $department = Department::query()->where('company_id', $this->companyId)->firstOrFail();
        $this->assertSame('Operations', $department->name_en);
        $this->assertDatabaseHas('hr_audit_entries', [
            'action' => 'department.create', 'subject_type' => 'department', 'subject_id' => $department->id,
        ]);
        Livewire::test(OrganizationDirectory::class)
            ->call('edit', 'department', $department->id)
            ->set('nameEn', 'Operations and Support')
            ->set('active', false)
            ->call('save')
            ->assertHasNoErrors();
        $this->assertDatabaseHas('hr_departments', ['id' => $department->id, 'name_en' => 'Operations and Support', 'active' => false]);

        Livewire::test(EmployeeDirectory::class)
            ->call('startCreate')
            ->set('branchId', $this->branchOneId)
            ->set('departmentId', $department->id)
            ->set('employeeCode', 'EMP-001')
            ->set('firstNameEn', 'Test')
            ->set('lastNameEn', 'Employee')
            ->set('firstNameTh', 'ทดสอบ')
            ->set('lastNameTh', 'พนักงาน')
            ->set('userId', $this->manager->id)
            ->set('employmentStartDate', '2026-01-15')
            ->call('save')
            ->assertHasNoErrors();

        $employee = Employee::query()->where('employee_code', 'EMP-001')->firstOrFail();
        $this->assertSame($this->companyId, $employee->company_id);
        $this->assertSame($this->branchOneId, $employee->branch_id);
        $this->assertSame($this->manager->id, $employee->user_id);
        $this->assertSame('active', $employee->employment_status);
        $this->assertDatabaseHas('hr_audit_entries', [
            'action' => 'employee.create', 'subject_type' => 'employee', 'subject_id' => $employee->id,
        ]);

        Livewire::test(EmployeeDirectory::class)
            ->call('edit', $employee->id)
            ->set('lastNameEn', 'Updated')
            ->set('employmentStatus', 'inactive')
            ->call('save')
            ->assertHasNoErrors();
        $this->assertDatabaseHas('hr_employees', ['id' => $employee->id, 'last_name_en' => 'Updated', 'employment_status' => 'inactive']);
        $this->assertFalse(Employee::active()->whereKey($employee->id)->exists());
        $this->assertDatabaseHas('hr_audit_entries', ['action' => 'employee.update', 'subject_id' => $employee->id]);

        Livewire::test(EmployeeDirectory::class)
            ->call('delete', $employee->id)
            ->assertHasNoErrors();
        $this->assertSoftDeleted('hr_employees', ['id' => $employee->id]);
        $this->assertDatabaseHas('hr_audit_entries', ['action' => 'employee.delete', 'subject_id' => $employee->id]);
    }

    public function test_user_can_only_list_and_open_employees_in_granted_branches(): void
    {
        DB::table('hr_branch_access')->where('user_id', $this->manager->id)
            ->where('branch_id', $this->branchTwoId)->delete();
        $allowed = $this->employee('EMP-ALLOWED', $this->branchOneId, ['photo_path' => 'hr/employees/allowed.jpg']);
        $restricted = $this->employee('EMP-RESTRICTED', $this->branchTwoId, ['photo_path' => 'hr/employees/restricted.jpg']);
        Storage::disk('local')->put('hr/employees/allowed.jpg', 'private-photo');
        Storage::disk('local')->put('hr/employees/restricted.jpg', 'private-photo');

        $this->get(route('hr.employees'))->assertOk();
        Livewire::test(EmployeeDirectory::class)
            ->assertSee('EMP-ALLOWED')
            ->assertDontSee('EMP-RESTRICTED');

        $this->get(route('hr.employees.show', $allowed))->assertOk();
        $photoResponse = $this->get(route('hr.employees.photo', $allowed));
        $photoResponse->assertOk();
        $this->assertStringContainsString('no-store', $photoResponse->headers->get('Cache-Control'));
        Livewire::test(EmployeeDetail::class, ['employee' => $allowed->id])->assertSee('EMP-ALLOWED');
        $this->get(route('hr.employees.show', $restricted))->assertNotFound();
        $this->get(route('hr.employees.photo', $restricted))->assertNotFound();
    }

    public function test_branch_revocation_applies_to_open_detail_and_edit_forms(): void
    {
        $employee = $this->employee('EMP-REVOKED', $this->branchOneId);
        $detail = Livewire::test(EmployeeDetail::class, ['employee' => $employee->id]);
        $directory = Livewire::test(EmployeeDirectory::class)->call('edit', $employee->id);

        DB::table('hr_branch_access')->where('user_id', $this->manager->id)
            ->where('branch_id', $this->branchOneId)->delete();

        $detail->call('$refresh')->assertNotFound();
        $directory->call('save')->assertNotFound();
        Livewire::test(EmployeeDirectory::class)->call('delete', $employee->id)->assertNotFound();
        $this->assertSame($this->branchOneId, $employee->fresh()->branch_id);
        $this->assertNotSoftDeleted($employee);
    }

    public function test_employee_photo_must_be_an_image_and_is_stored_privately(): void
    {
        $employee = $this->employee('EMP-PHOTO', $this->branchOneId);
        $editor = Livewire::test(EmployeeDirectory::class)->call('edit', $employee->id);
        $editor->set('photo', UploadedFile::fake()->createWithContent('photo.jpg', 'plain text'))
            ->call('save')->assertHasErrors('photo');
        $this->assertNull($employee->fresh()->photo_path);
        $editor->set('photo', UploadedFile::fake()->image('photo.jpg'))
            ->call('save')->assertHasNoErrors();
        Storage::disk('local')->assertExists($employee->fresh()->photo_path);
        $this->get(route('hr.employees.photo', $employee))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_employee_photo_path_is_hidden_from_serialized_employee_data(): void
    {
        $employee = $this->employee('EMP-PRIVATE', $this->branchOneId, ['photo_path' => 'hr/employees/private.jpg']);

        $this->assertArrayNotHasKey('photo_path', $employee->toArray());
    }

    private function insertBranch(string $code, string $name): int
    {
        return DB::table('branches')->insertGetId([
            'company_id' => $this->companyId, 'branch_code' => $code, 'name_en' => $name,
            'branch_status_id' => 1, 'is_head_office' => $code === 'B001', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function employee(string $code, int $branchId, array $attributes = []): Employee
    {
        return Employee::create(array_merge([
            'company_id' => $this->companyId, 'branch_id' => $branchId, 'employee_code' => $code,
            'first_name_en' => 'Test', 'last_name_en' => $code,
        ], $attributes));
    }
}
