<?php

namespace App\Services\Hr;

use App\Models\Hr\Employee;
use Carbon\CarbonImmutable;

final class AttendancePresentation
{
    public static function employeeName(Employee $employee): string
    {
        return self::localized(
            trim($employee->first_name_en.' '.$employee->last_name_en),
            trim($employee->first_name_th.' '.$employee->last_name_th),
        );
    }

    public static function localized(?string $english, ?string $thai): string
    {
        return app()->getLocale() === 'th' ? ($thai ?: ($english ?? '')) : ($english ?: ($thai ?? ''));
    }

    public static function localTime(?string $utc, string $format = 'Y-m-d H:i:s', ?string $timezone = null): string
    {
        if ($utc === null) {
            return '';
        }

        return CarbonImmutable::parse($utc, 'UTC')->setTimezone($timezone ?? config('hr.timezone', 'Asia/Bangkok'))->format($format);
    }

    public static function elapsed(?int $seconds): string
    {
        return $seconds === null ? '' : sprintf('%02d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60);
    }

    public static function csvCell(string $value): string
    {
        return preg_match('/^(?:\p{Z}|\s)*[=+\-@]|^[\t\r\n]/u', $value) ? "'".$value : $value;
    }
}
