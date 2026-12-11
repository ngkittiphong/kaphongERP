<?php

namespace Tests\Unit\Hr;

use App\Services\Hr\AttendanceCalculator;
use App\Services\Hr\AttendancePresentation;
use PHPUnit\Framework\TestCase;

class AttendanceCalculatorTest extends TestCase
{
    public function test_single_unclassified_scan_and_same_timestamp_duplicates_only_supply_check_in(): void
    {
        $days = (new AttendanceCalculator)->calculate([
            $this->event('2026-12-11 01:00:02'),
            $this->event('2026-12-11 01:00:02', device: 2),
        ], 'Asia/Bangkok');

        $day = $days['2026-12-11'];
        $this->assertSame('2026-12-11 01:00:02', $day['check_in_at']);
        $this->assertSame('inferred', $day['check_in_origin']);
        $this->assertNull($day['check_out_at']);
        $this->assertNull($day['elapsed_seconds']);
        $this->assertSame('missing_out', $day['status']);
        $this->assertSame([1, 2], array_column($day['sources'], 'device_id'));
    }

    public function test_it_infers_first_and_last_distinct_scan_in_chronological_order(): void
    {
        $days = (new AttendanceCalculator)->calculate([
            $this->event('2026-12-11 10:00:00'),
            $this->event('2026-12-11 05:00:00'),
            $this->event('2026-12-11 01:00:00'),
        ], 'Asia/Bangkok');

        $day = $days['2026-12-11'];
        $this->assertSame('2026-12-11 01:00:00', $day['check_in_at']);
        $this->assertSame('2026-12-11 10:00:00', $day['check_out_at']);
        $this->assertSame('inferred', $day['check_out_origin']);
        $this->assertSame(9 * 3600, $day['elapsed_seconds']);
        $this->assertSame('complete', $day['status']);
    }

    public function test_explicit_directions_are_respected_at_midnight_and_have_separate_business_days(): void
    {
        $days = (new AttendanceCalculator)->calculate([
            $this->event('2026-12-12 10:00:00', 'out'),
            $this->event('2026-12-11 23:00:00', 'out'),
            $this->event('2026-12-11 15:00:00', 'in'),
            $this->event('2026-12-12 02:00:00', 'in'),
            $this->event('2026-12-11 23:01:00', 'out'),
        ], 'Asia/Bangkok');

        $night = $days['2026-12-11'];
        $this->assertSame('2026-12-11 23:01:00', $night['check_out_at']);
        $this->assertSame('confirmed', $night['check_out_origin']);
        $this->assertSame(8 * 3600 + 60, $night['elapsed_seconds']);
        $this->assertSame('2026-12-12 02:00:00', $days['2026-12-12']['check_in_at']);
        $this->assertSame('2026-12-12 10:00:00', $days['2026-12-12']['check_out_at']);
    }

    public function test_an_unclassified_next_day_scan_and_a_late_explicit_out_do_not_close_a_previous_day(): void
    {
        $calculator = new AttendanceCalculator;
        $days = $calculator->calculate([
            $this->event('2026-12-11 15:00:00', 'in'),
            $this->event('2026-12-11 23:00:00'),
        ], 'Asia/Bangkok');

        $this->assertSame('missing_out', $days['2026-12-11']['status']);
        $this->assertSame('missing_out', $days['2026-12-12']['status']);

        $days = $calculator->calculate([
            $this->event('2026-12-11 15:00:00', 'in'),
            $this->event('2026-12-12 12:00:00', 'out'),
        ], 'Asia/Bangkok');

        $this->assertSame('missing_out', $days['2026-12-11']['status']);
        $this->assertSame('missing_in', $days['2026-12-12']['status']);
        $this->assertNull($days['2026-12-12']['check_in_at']);
    }

    public function test_rapid_repeated_scans_do_not_supply_a_second_inferred_endpoint(): void
    {
        $calculator = new AttendanceCalculator;
        $ambiguous = [
            $this->event('2026-12-11 01:00:00'),
            $this->event('2026-12-11 01:00:03', device: 2),
        ];
        $confirmed = [
            $this->event('2026-12-11 01:00:00', 'in'),
            $this->event('2026-12-11 01:00:03', 'out'),
        ];

        $this->assertSame('missing_out', $calculator->calculate($ambiguous, 'Asia/Bangkok')['2026-12-11']['status']);
        $this->assertSame('complete', $calculator->calculate($confirmed, 'Asia/Bangkok')['2026-12-11']['status']);
    }

    public function test_csv_prefix_keeps_thai_and_neutralizes_formula_control_characters(): void
    {
        $this->assertSame('กะพง', AttendancePresentation::csvCell('กะพง'));
        $this->assertSame("'=1+2", AttendancePresentation::csvCell('=1+2'));
        $this->assertSame("'  @A1", AttendancePresentation::csvCell('  @A1'));
        $this->assertSame("'\tcell", AttendancePresentation::csvCell("\tcell"));
        $this->assertSame('E123', AttendancePresentation::csvCell('E123'));
    }

    private function event(string $utc, ?string $direction = null, int $device = 1): object
    {
        return (object) [
            'occurred_at' => $utc,
            'direction' => $direction,
            'device_id' => $device,
            'company_id' => 1,
            'branch_id' => 1,
        ];
    }
}
