<?php

namespace App\Services\Hr;

class HrPermissions
{
    public const ALL = [
        'hr.organization.view',
        'hr.organization.manage',
        'hr.employees.view',
        'hr.employees.manage',
        'hr.employees.sync',
        'hr.devices.view',
        'hr.devices.manage',
        'hr.enrollment.manage',
        'hr.attendance.view',
        'hr.attendance.correct',
        'hr.reports.view',
        'hr.reports.export',
        'hr.access.manage',
    ];
}
