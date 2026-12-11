<?php

namespace App\Services\Hr;

use App\Models\Hr\Device;
use App\Models\Hr\DeviceEmployee;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;

class AttendanceIngestor
{
    /**
     * @param  iterable<array{external_employee_id:string,occurred_at:DateTimeInterface,direction:?string,method:string}>  $events
     * @return array{received:int,inserted:int}
     */
    public function ingest(Device $device, iterable $events, string $source): array
    {
        $received = 0;
        $inserted = 0;
        $rows = [];
        $ranges = [];
        $now = now('UTC')->format('Y-m-d H:i:s');

        foreach ($events as $event) {
            $identity = trim($event['external_employee_id']);
            $method = $event['method'];

            if ($identity === '' || mb_strlen($identity) > 64 || $identity === '888888' ||
                ! in_array($method, ['face', 'fingerprint', 'card'], true)) {
                continue;
            }

            $occurredAt = CarbonImmutable::instance($event['occurred_at'])->utc()->format('Y-m-d H:i:s');
            $direction = in_array($event['direction'], ['in', 'out'], true) ? $event['direction'] : null;
            $range = $ranges[$identity] ?? [$occurredAt, $occurredAt];
            $ranges[$identity] = [min($range[0], $occurredAt), max($range[1], $occurredAt)];
            $safe = array_filter([
                'vendor_event_id' => isset($event['vendor_event_id']) && preg_match('/\A[0-9]{1,24}\z/D', $event['vendor_event_id'])
                    ? $event['vendor_event_id'] : null,
                'major' => $this->eventNumber($event['safe_metadata']['major'] ?? null),
                'minor' => $this->eventNumber($event['safe_metadata']['minor'] ?? null),
                'card_reader' => $this->eventNumber($event['safe_metadata']['cardReaderNo'] ?? null),
            ], fn ($value) => $value !== null);
            $rows[] = [
                'device_id' => $device->id,
                'company_id' => $device->company_id,
                'branch_id' => $device->branch_id,
                'external_employee_id' => $identity,
                'event_key' => hash('sha256', json_encode([$identity, $occurredAt, $method], JSON_THROW_ON_ERROR)),
                'occurred_at' => $occurredAt,
                'direction' => $direction,
                'method' => $method,
                'source' => $source,
                'safe_metadata' => $safe === [] ? null : json_encode($safe, JSON_THROW_ON_ERROR),
                'created_at' => $now,
            ];
            $received++;

            if (count($rows) === 100) {
                $inserted += DB::table('hr_attendance_events')->insertOrIgnore($rows);
                $rows = [];
            }
        }

        if ($rows !== []) {
            $inserted += DB::table('hr_attendance_events')->insertOrIgnore($rows);
        }

        foreach (array_chunk(array_keys($ranges), 100) as $identities) {
            $links = DeviceEmployee::query()->where('device_id', $device->id)
                ->whereIn('external_employee_id', $identities)->get(['external_employee_id', 'employee_id']);

            foreach ($links as $link) {
                [$from, $to] = $ranges[$link->external_employee_id];
                app(AttendanceProjector::class)->rebuildEmployeeBetween(
                    $link->employee_id,
                    CarbonImmutable::parse($from, 'UTC'),
                    CarbonImmutable::parse($to, 'UTC'),
                );
            }
        }

        return ['received' => $received, 'inserted' => $inserted];
    }

    private function eventNumber(mixed $value): ?int
    {
        return is_int($value) && $value >= 0 && $value <= 65535 ? $value : null;
    }
}
