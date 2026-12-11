<?php

namespace App\Services\Hr;

use Carbon\CarbonImmutable;
use DateTimeInterface;

final class AttendanceCalculator
{
    public function calculate(
        iterable $events,
        string $timezone,
        int $maxOvernightHours = 16,
        int $minimumInferredSeconds = 15,
    ): array {
        $scansByDate = [];

        foreach ($events as $event) {
            $at = $event->occurred_at instanceof DateTimeInterface
                ? CarbonImmutable::instance($event->occurred_at)->utc()
                : CarbonImmutable::parse($event->occurred_at, 'UTC')->utc();
            $date = $at->setTimezone($timezone)->toDateString();
            $time = $at->toDateTimeString();
            $direction = in_array($event->direction, ['in', 'out'], true) ? $event->direction : null;
            $previousDirection = $scansByDate[$date][$time]['direction'] ?? null;

            // One timestamp represents one opportunity to scan, including when several devices report it.
            $scansByDate[$date][$time]['direction'] = $previousDirection === 'in' ? 'in' : ($direction ?? $previousDirection);
            $scansByDate[$date][$time]['sources'][] = [
                'device_id' => (int) $event->device_id,
                'company_id' => (int) $event->company_id,
                'branch_id' => (int) $event->branch_id,
            ];
        }

        ksort($scansByDate);
        $assigned = [];

        foreach ($scansByDate as $date => $scans) {
            ksort($scans);
            $previousDate = CarbonImmutable::parse($date, $timezone)->subDay()->toDateString();
            $currentHasArrival = false;

            foreach ($scans as $time => $scan) {
                if ($scan['direction'] === 'out' && ! $currentHasArrival && isset($assigned[$previousDate])) {
                    $previous = $this->summarize($assigned[$previousDate], $minimumInferredSeconds);
                    $in = $previous['check_in_at'];
                    $out = $previous['check_out_at'];
                    $hasSameDayDeparture = $out !== null
                        && CarbonImmutable::parse($out, 'UTC')->setTimezone($timezone)->toDateString() === $previousDate;

                    if ($in !== null && ! $hasSameDayDeparture && $time > $in
                        && $time <= CarbonImmutable::parse($in, 'UTC')->addHours($maxOvernightHours)->toDateTimeString()) {
                        $assigned[$previousDate][$time] = $scan;

                        continue;
                    }
                }

                $assigned[$date][$time] = $scan;
                $currentHasArrival = $currentHasArrival || $scan['direction'] !== 'out';
            }
        }

        $days = [];

        foreach ($assigned as $date => $scans) {
            $days[$date] = $this->summarize($scans, $minimumInferredSeconds);
        }

        return $days;
    }

    public function status(?string $checkIn, ?string $checkOut): string
    {
        return match (true) {
            $checkIn === null => 'missing_in',
            $checkOut === null => 'missing_out',
            default => 'complete',
        };
    }

    public function elapsed(?string $checkIn, ?string $checkOut): ?int
    {
        if ($checkIn === null || $checkOut === null) {
            return null;
        }

        return CarbonImmutable::parse($checkOut, 'UTC')->getTimestamp() - CarbonImmutable::parse($checkIn, 'UTC')->getTimestamp();
    }

    private function summarize(array $scans, int $minimumInferredSeconds): array
    {
        $confirmedIn = $confirmedOut = $firstUnclassified = $lastUnclassified = null;
        $sources = [];

        foreach ($scans as $time => $scan) {
            if ($scan['direction'] === 'in') {
                $confirmedIn ??= $time;
            } elseif ($scan['direction'] === 'out') {
                $confirmedOut = $time;
            } else {
                $firstUnclassified ??= $time;
                $lastUnclassified = $time;
            }

            foreach ($scan['sources'] as $source) {
                $sources[implode(':', $source)] = $source;
            }
        }

        $canInferIn = $confirmedOut === null || $this->elapsed($firstUnclassified, $confirmedOut) >= $minimumInferredSeconds;
        $in = $confirmedIn ?? ($canInferIn ? $firstUnclassified : null);
        $out = $confirmedOut;

        if ($in !== null && ($out === null || $out <= $in)) {
            $out = $this->elapsed($in, $lastUnclassified) >= $minimumInferredSeconds ? $lastUnclassified : null;
        }

        return [
            'check_in_at' => $in,
            'check_out_at' => $out,
            'check_in_origin' => $in === null ? null : ($in === $confirmedIn ? 'confirmed' : 'inferred'),
            'check_out_origin' => $out === null ? null : ($out === $confirmedOut ? 'confirmed' : 'inferred'),
            'elapsed_seconds' => $this->elapsed($in, $out),
            'status' => $this->status($in, $out),
            'sources' => array_values($sources),
        ];
    }
}
