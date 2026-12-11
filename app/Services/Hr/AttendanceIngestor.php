<?php

namespace App\Services\Hr;

use App\Models\Hr\Device;
use App\Models\Hr\DeviceEmployee;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\UniqueConstraintViolationException;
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
            $serial = $this->serial($event['vendor_event_id'] ?? null);
            $metadata = $event['metadata'] ?? $event['safe_metadata'] ?? [];
            $safe = array_filter([
                'vendor_event_id' => $serial,
                'major' => $this->eventNumber($metadata['major'] ?? null),
                'minor' => $this->eventNumber($metadata['minor'] ?? null),
                'card_reader' => $this->eventNumber($metadata['card_reader_no'] ?? $metadata['cardReaderNo'] ?? null),
            ], fn ($value) => $value !== null);
            $key = [$identity, $occurredAt, $method];
            $row = [
                'device_id' => $device->id,
                'company_id' => $device->company_id,
                'branch_id' => $device->branch_id,
                'external_employee_id' => $identity,
                'event_key' => $this->eventKey($key),
                'occurred_at' => $occurredAt,
                'direction' => $direction,
                'method' => $method,
                'source' => $source,
                'safe_metadata' => $safe === [] ? null : json_encode($safe, JSON_THROW_ON_ERROR),
                'created_at' => $now,
            ];
            $received++;
            $inserted += (int) $this->persist($row, $key, $serial);
        }

        foreach (array_chunk(array_keys($ranges), 100) as $identities) {
            $links = DeviceEmployee::query()->where('device_id', $device->id)
                ->whereIn('external_employee_id', $identities)->orderBy('employee_id')->get(['external_employee_id', 'employee_id']);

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

    private function persist(array $row, array $key, ?string $serial): bool
    {
        if ($this->insert($row)) {
            return true;
        }
        // Push and older rows can omit a serial. Keep their natural key for replay compatibility.
        if ($serial === null) {
            return false;
        }
        $stored = DB::table('hr_attendance_events')->where('device_id', $row['device_id'])
            ->where('event_key', $row['event_key'])->lockForUpdate()->value('safe_metadata');
        $previous = $this->serial(json_decode((string) $stored, true)['vendor_event_id'] ?? null);
        if ($previous === null || $previous === $serial) {
            return false;
        }

        // A device can emit two successful scans in the same second, distinguished by serial.
        $row['event_key'] = $this->eventKey([...$key, $serial]);

        return $this->insert($row);
    }

    private function insert(array $row): bool
    {
        try {
            DB::table('hr_attendance_events')->insert($row);

            return true;
        } catch (UniqueConstraintViolationException $exception) {
            if (! DB::table('hr_attendance_events')->where('device_id', $row['device_id'])
                ->where('event_key', $row['event_key'])->lockForUpdate()->first(['id'])) {
                throw $exception;
            }

            return false;
        }
    }

    private function eventKey(array $parts): string
    {
        return hash('sha256', json_encode($parts, JSON_THROW_ON_ERROR));
    }

    private function serial(mixed $value): ?string
    {
        if ((! is_int($value) && ! is_string($value)) || ! preg_match('/\A[0-9]{1,24}\z/D', (string) $value)) {
            return null;
        }
        $serial = ltrim((string) $value, '0');

        return $serial === '' ? null : $serial;
    }

    private function eventNumber(mixed $value): ?int
    {
        return is_int($value) && $value >= 0 && $value <= 65535 ? $value : null;
    }
}
