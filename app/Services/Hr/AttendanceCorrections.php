<?php

namespace App\Services\Hr;

use App\Models\Hr\AttendanceDay;
use App\Models\Hr\Employee;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class AttendanceCorrections
{
    public function __construct(private AttendanceQueries $queries, private AttendanceCalculator $calculator) {}

    public function correct(User $user, int $dayId, ?string $arrival, ?string $departure, string $reason): AttendanceDay
    {
        Gate::forUser($user)->authorize('hr.attendance.correct');

        return DB::transaction(function () use ($user, $dayId, $arrival, $departure, $reason) {
            $candidate = $this->queries->days($user)->find($dayId) ?? abort(404);
            Employee::withTrashed()->lockForUpdate()->findOrFail($candidate->employee_id);
            $day = $this->queries->days($user)->lockForUpdate()->find($dayId) ?? abort(404);
            $timezone = config('hr.timezone', 'Asia/Bangkok');
            $in = $this->localTimestamp($arrival, $timezone, 'arrival');
            $out = $this->localTimestamp($departure, $timezone, 'departure');
            $nextDate = CarbonImmutable::parse($day->work_date, $timezone)->addDay()->toDateString();

            if (trim($reason) === '' || mb_strlen($reason) > 1000) {
                throw ValidationException::withMessages(['reason' => __('hr_attendance.reason_required')]);
            }

            if ($in === null && $out === null) {
                throw ValidationException::withMessages(['arrival' => __('hr_attendance.one_timestamp_required')]);
            }

            if ($in !== null && substr($arrival, 0, 10) !== $day->work_date) {
                throw ValidationException::withMessages(['arrival' => __('hr_attendance.arrival_same_date')]);
            }

            if ($out !== null && (! in_array(substr($departure, 0, 10), [$day->work_date, $nextDate], true)
                || ($in !== null && ($out <= $in || $this->calculator->elapsed($in, $out) > 86400)))) {
                throw ValidationException::withMessages(['departure' => __('hr_attendance.departure_date_range')]);
            }

            $before = $day->snapshot();
            $day->fill([
                'check_in_at' => $in,
                'check_out_at' => $out,
                'check_in_origin' => $in === $day->check_in_at ? $day->check_in_origin : ($in === null ? null : 'manual'),
                'check_out_origin' => $out === $day->check_out_at ? $day->check_out_origin : ($out === null ? null : 'manual'),
                'elapsed_seconds' => $this->calculator->elapsed($in, $out),
                'status' => $this->calculator->status($in, $out),
            ]);

            if ($day->isDirty()) {
                $day->has_correction = true;
                $day->save();
                $day->corrections()->create([
                    'corrected_by' => $user->getKey(),
                    'reason' => trim($reason),
                    'before' => $before,
                    'after' => $day->snapshot(),
                    'created_at' => CarbonImmutable::now('UTC')->toDateTimeString(),
                ]);
            }

            return $day;
        }, 3);
    }

    private function localTimestamp(?string $value, string $timezone, string $field): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        // HTML datetime-local can include seconds when a scanner recorded them.
        foreach (['Y-m-d\TH:i:s', 'Y-m-d\TH:i'] as $format) {
            try {
                $date = CarbonImmutable::createFromFormat('!'.$format, $value, $timezone);
                if ($date && $date->format($format) === $value) {
                    return $date->utc()->toDateTimeString();
                }
            } catch (\InvalidArgumentException) {
                continue;
            }
        }

        throw ValidationException::withMessages([$field => __('hr_attendance.invalid_local_time')]);
    }
}
