<?php

namespace App\Http\Controllers\Hr;

use App\Models\Hr\AttendanceDay;
use App\Services\Hr\AttendancePresentation as Display;
use App\Services\Hr\AttendanceQueries;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AttendanceReportController
{
    public function export(Request $request, AttendanceQueries $queries)
    {
        Gate::authorize('hr.reports.view');
        Gate::authorize('hr.reports.export');
        $filters = $queries->filters($request->query());
        $report = $queries->report($request->user(), $filters);

        return response()->streamDownload(function () use ($report) {
            $output = fopen('php://output', 'wb');
            fwrite($output, "\xEF\xBB\xBF");
            $headers = ['date', 'employee_code', 'employee', 'department', 'branch', 'arrival', 'arrival_origin',
                'departure', 'departure_origin', 'elapsed', 'status', 'corrected'];
            fputcsv($output, array_map(fn (string $key): string => __('hr_attendance.'.$key), $headers), escape: '');

            foreach ($report->lazyById(500) as $day) {
                fputcsv($output, array_map([Display::class, 'csvCell'], $this->exportRow($day)), escape: '');
            }

            fclose($output);
        }, 'attendance-'.$filters['from'].'-'.$filters['to'].'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function print(Request $request, AttendanceQueries $queries)
    {
        Gate::authorize('hr.reports.view');
        $filters = $queries->filters($request->query());

        return response()->view('hr.attendance-print', [
            'rows' => $queries->report($request->user(), $filters)->orderBy('work_date')->orderBy('id')->lazy(250),
            'filters' => $filters,
        ])->header('Cache-Control', 'private, no-store');
    }

    private function exportRow(AttendanceDay $day): array
    {
        return [
            $day->work_date,
            $day->employee->employee_code,
            Display::employeeName($day->employee),
            Display::localized($day->employee->department?->name_en, $day->employee->department?->name_th),
            Display::localized($day->employee->branch?->name_en, $day->employee->branch?->name_th),
            Display::localTime($day->check_in_at),
            $day->check_in_origin === null ? '' : __('hr_attendance.'.$day->check_in_origin),
            Display::localTime($day->check_out_at),
            $day->check_out_origin === null ? '' : __('hr_attendance.'.$day->check_out_origin),
            Display::elapsed($day->elapsed_seconds),
            __('hr_attendance.'.$day->status),
            __('hr_attendance.'.($day->has_correction ? 'yes' : 'no')),
        ];
    }
}
