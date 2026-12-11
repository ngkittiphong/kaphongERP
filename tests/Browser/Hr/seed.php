<?php

use App\Models\Branch;
use App\Models\Company;
use App\Models\Hr\Device;
use App\Models\Hr\DeviceEmployee;
use App\Models\Hr\Employee;
use App\Models\User;
use App\Models\UserProfile;
use App\Services\Hr\AttendanceIngestor;
use Carbon\CarbonImmutable;
use Database\Seeders\HrPermissionSeeder;
use Database\Seeders\UserStatusesSeeder;
use Database\Seeders\UserTypesSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

require __DIR__.'/../../../vendor/autoload.php';

$app = require __DIR__.'/../../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$database = realpath((string) config('database.connections.sqlite.database'));
$temporaryDirectory = realpath(sys_get_temp_dir());
$password = getenv('HR_BROWSER_PASSWORD');

if (! app()->environment('testing') || config('database.default') !== 'sqlite'
    || $database === false || $temporaryDirectory === false
    || ! str_starts_with(strtolower($database), strtolower($temporaryDirectory.DIRECTORY_SEPARATOR))
    || basename($database) !== 'hr-browser.sqlite' || ! $password) {
    throw new RuntimeException('Use a temporary hr-browser.sqlite database and an isolated test password.');
}

$app->make(Kernel::class)->call('migrate', ['--force' => true]);

if (User::query()->exists()) {
    throw new RuntimeException('The smoke fixture requires a fresh database.');
}

app(UserTypesSeeder::class)->run();
app(UserStatusesSeeder::class)->run();
app(HrPermissionSeeder::class)->run();

$admin = User::query()->create([
    'username' => 'hr-browser-admin',
    'email' => 'hr-browser-admin@example.test',
    'password' => $password,
    'user_status_id' => 1,
    'user_type_id' => 1,
]);
$rootRole = Role::findOrCreate('super_admin', 'web');
$dashboardPermission = Permission::findOrCreate('menu.dashboard', 'web');
$userManagementPermission = Permission::findOrCreate('menu.user_management', 'web');
$rootRole->givePermissionTo($dashboardPermission);
$admin->givePermissionTo($userManagementPermission);
$admin->assignRole($rootRole);
UserProfile::query()->create([
    'user_id' => $admin->id,
    'fullname_th' => 'ผู้ดูแลทดสอบ',
    'fullname_en' => 'Browser Administrator',
    'nickname' => 'Browser Admin',
]);

$company = Company::query()->create([
    'company_name_en' => 'HR Browser Company', 'company_name_th' => 'บริษัททดสอบ', 'tax_no' => 'browser-test',
]);
DB::table('branch_statuses')->insert(['id' => 1, 'name' => 'Active', 'sign' => 'ACT', 'color' => 'green']);
$branch = Branch::withoutEvents(fn () => Branch::query()->create([
    'company_id' => $company->id, 'branch_code' => 'TEST-BROWSER',
    'name_en' => 'Browser Branch', 'name_th' => 'สาขาทดสอบ', 'branch_status_id' => 1,
]));

$viewer = User::query()->create([
    'username' => 'hr-browser-viewer',
    'email' => 'hr-browser-viewer@example.test',
    'password' => $password,
    'user_status_id' => 1,
    'user_type_id' => 1,
]);
$viewer->givePermissionTo($dashboardPermission, 'hr.attendance.view', 'hr.reports.view');
DB::table('hr_branch_access')->insert(['user_id' => $viewer->id, 'branch_id' => $branch->id]);

$employeeViewer = User::query()->create([
    'username' => 'hr-browser-employee-viewer',
    'email' => 'hr-browser-employee-viewer@example.test',
    'password' => $password,
    'user_status_id' => 1,
    'user_type_id' => 1,
]);
$employeeViewer->givePermissionTo(
    Permission::findOrCreate('menu.dashboard', 'web'),
    Permission::findOrCreate('hr.employees.view', 'web'),
);
DB::table('hr_branch_access')->insert(['user_id' => $employeeViewer->id, 'branch_id' => $branch->id]);

$employee = Employee::query()->create([
    'company_id' => $company->id, 'branch_id' => $branch->id, 'employee_code' => 'BROWSER-EMP-01',
    'first_name_en' => 'Browser', 'last_name_en' => 'Employee',
]);
$clock = Device::query()->create([
    'company_id' => $company->id, 'branch_id' => $branch->id,
    'name' => 'Attendance fixture clock', 'host' => '192.0.2.41', 'scheme' => 'http', 'port' => 80,
    'username' => 'fixture-device', 'password' => 'test-only-no-terminal',
]);
DeviceEmployee::query()->create([
    'device_id' => $clock->id, 'employee_id' => $employee->id, 'external_employee_id' => 'BROWSER-01',
]);
app(AttendanceIngestor::class)->ingest($clock, [[
    'external_employee_id' => 'BROWSER-01', 'occurred_at' => CarbonImmutable::parse('2026-12-10T08:00:00+07:00'),
    'direction' => 'in', 'method' => 'card',
]], 'pull');
