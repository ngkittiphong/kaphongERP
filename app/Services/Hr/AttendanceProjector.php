<?php

namespace App\Services\Hr;

use App\Models\Hr\AttendanceDay;
use App\Models\Hr\Employee;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class AttendanceProjector
{
    public function __construct(private AttendanceCalculator $calculator) {}

    public function rebuildEmployee(int $employeeId): void
    {
        $this->rebuild($employeeId, null, null);
    }

    public function rebuildEmployeeBetween(int $employeeId, CarbonImmutable $from, CarbonImmutable $to): void
    {
        $timezone = config('hr.timezone', 'Asia/Bangkok');
        $this->rebuild(
            $employeeId,
            $from->setTimezone($timezone)->startOfDay()->subDay(),
            $to->setTimezone($timezone)->startOfDay()->addDay(),
        );
    }

    private function rebuild(int $employeeId, ?CarbonImmutable $start, ?CarbonImmutable $end): void
    {
        DB::transaction(function () use ($employeeId, $start, $end) {
            $employee = Employee::withTrashed()->lockForUpdate()->findOrFail($employeeId);
            $events = DB::table('hr_attendance_events as events')
                ->join('hr_device_employees as identities', function ($join) {
                    $join->on('events.device_id', '=', 'identities.device_id')
                        ->on('events.external_employee_id', '=', 'identities.external_employee_id');
                })
                ->where('identities.employee_id', $employeeId)
                ->where('events.company_id', $employee->company_id)
                ->orderBy('events.occurred_at')
                ->select(['events.occurred_at', 'events.direction', 'events.device_id', 'events.company_id', 'events.branch_id']);

            // Read a day beyond each end so overnight classification is consistent at range boundaries.
            if ($start !== null && $end !== null) {
                $events->where('events.occurred_at', '>=', $start->subDay()->utc()->toDateTimeString())
                    ->where('events.occurred_at', '<', $end->addDays(2)->utc()->toDateTimeString());
            }

            $days = $this->calculator->calculate(
                $events->cursor(),
                config('hr.timezone', 'Asia/Bangkok'),
                max(1, min(24, (int) config('hr.overnight_max_hours', 16))),
                max(1, (int) config('hr.minimum_inferred_seconds', 15)),
            );

            $stored = AttendanceDay::query()->where('employee_id', $employeeId);
            if ($start !== null && $end !== null) {
                $stored->whereBetween('work_date', [$start->toDateString(), $end->toDateString()]);
                $days = array_filter(
                    $days,
                    fn (string $date): bool => $date >= $start->toDateString() && $date <= $end->toDateString(),
                    ARRAY_FILTER_USE_KEY,
                );
            }

            $existing = $stored->get()->keyBy('work_date');
            foreach ($days as $date => $values) {
                $sources = $values['sources'];
                unset($values['sources']);
                $record = $existing->pull($date) ?? new AttendanceDay(['employee_id' => $employeeId, 'work_date' => $date]);

                if (! $record->has_correction) {
                    $record->fill($values);
                    if ($record->isDirty()) {
                        $record->save();
                    }
                }

                $this->recordSources($record, $sources);
            }

            foreach ($existing as $record) {
                if (! $record->has_correction) {
                    $record->delete();
                }
            }
        }, 3);
    }

    private function recordSources(AttendanceDay $day, array $sources): void
    {
        $query = DB::table('hr_attendance_day_sources')->where('attendance_day_id', $day->id);
        $stored = $query->get(['device_id', 'company_id', 'branch_id'])
            ->keyBy(fn (object $source): string => implode(':', (array) $source));
        $current = collect($sources)->keyBy(fn (array $source): string => implode(':', $source));

        // Before-and-after correction snapshots remain subject to their historical source restrictions.
        if (! $day->has_correction) {
            foreach ($stored->diffKeys($current) as $obsolete) {
                (clone $query)->where((array) $obsolete)->delete();
            }
        }

        $new = $current->diffKeys($stored)
            ->map(fn (array $source): array => $source + ['attendance_day_id' => $day->id])->values()->all();
        if ($new !== []) {
            DB::table('hr_attendance_day_sources')->insert($new);
        }
    }
}
