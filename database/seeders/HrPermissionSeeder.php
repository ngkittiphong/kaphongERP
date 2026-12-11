<?php

namespace Database\Seeders;

use App\Services\Hr\HrPermissions;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class HrPermissionSeeder extends Seeder
{
    public function run(): void
    {
        foreach (HrPermissions::ALL as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        Role::findOrCreate('hr_manager', 'web')->givePermissionTo(
            array_diff(HrPermissions::ALL, ['hr.access.manage'])
        );

        Role::findOrCreate('hr_viewer', 'web')->givePermissionTo([
            'hr.organization.view', 'hr.employees.view', 'hr.devices.view', 'hr.attendance.view', 'hr.reports.view',
        ]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
