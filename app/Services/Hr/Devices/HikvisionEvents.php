<?php

namespace App\Services\Hr\Devices;

use Carbon\CarbonImmutable;
use DateTimeZone;
use SimpleXMLElement;
use Throwable;

final class HikvisionEvents
{
    private const SUCCESS = [
        0x01 => 'card',
        0x02 => 'card',
        0x26 => 'fingerprint',
        0x28 => 'fingerprint',
        0x2B => 'fingerprint',
        0x2E => 'fingerprint',
        0x36 => 'face',
        0x39 => 'face',
        0x3C => 'face',
        0x3F => 'face',
        0x42 => 'face',
        0x45 => 'fingerprint',
        0x48 => 'fingerprint',
        0x4B => 'face',
        0x4D => 'face',
    ];

    public function __construct(private readonly DateTimeZone $timezone) {}

    public function normalize(array $row, ?string $envelopeTime = null): ?array
    {
        $major = $this->integer($row['major'] ?? $row['majorEventType'] ?? null);
        $minor = $this->integer($row['minor'] ?? $row['subEventType'] ?? null);
        if ($major !== 5 || ! isset(self::SUCCESS[$minor])) {
            return null;
        }

        $employee = $row['employeeNoString'] ?? $row['employeeNo'] ?? null;
        if ((! is_string($employee) && ! is_int($employee))
            || ! preg_match('/^[A-Za-z0-9_-]{1,64}$/D', (string) $employee)
            || (string) $employee === '0') {
            return null;
        }

        $instant = $this->timestamp($row['time'] ?? $row['dateTime'] ?? $envelopeTime);
        if ($instant === null) {
            return null;
        }

        $serial = $this->integer($row['serialNo'] ?? null);
        $attendanceStatus = $row['attendanceStatus'] ?? null;
        $direction = match (is_string($attendanceStatus) ? strtolower($attendanceStatus) : '') {
            'checkin', 'duty-on', 'overtimein' => 'in',
            'checkout', 'duty-off', 'overtimeout' => 'out',
            default => null,
        };

        return [
            'external_employee_id' => (string) $employee,
            'occurred_at' => $instant->utc(),
            'method' => self::SUCCESS[$minor],
            'direction' => $direction,
            'vendor_event_id' => ($serial > 0) ? (string) $serial : null,
            'metadata' => array_filter([
                'major' => $major,
                'minor' => $minor,
                'card_reader_no' => $this->integer($row['cardReaderNo'] ?? null),
            ], static fn ($value) => $value !== null),
        ];
    }

    public function notification(string $payload): iterable
    {
        $payload = ltrim($payload, "\xEF\xBB\xBF \t\r\n");
        if (str_starts_with($payload, '--')
            && preg_match('/^--([A-Za-z0-9_.=+-]{1,100})\r?\n/', $payload, $boundary)) {
            $decoder = new MultipartDecoder($boundary[1]);
            foreach ($decoder->feed($payload, true) as [$contentType, $part]) {
                if (str_contains($contentType, 'json') || str_contains($contentType, 'xml')) {
                    yield from $this->singleNotification(ltrim($part, "\xEF\xBB\xBF \t\r\n"));
                }
            }

            return;
        }

        yield from $this->singleNotification($payload);
    }

    private function singleNotification(string $payload): iterable
    {
        $event = null;
        if (str_starts_with($payload, '{')) {
            $data = json_decode($payload, true, 64);
            if (! is_array($data)) {
                return;
            }
            $event = $data['AccessControllerEvent'] ?? null;
            $time = $data['dateTime'] ?? null;
            $type = $data['eventType'] ?? null;
        } elseif (str_starts_with($payload, '<')) {
            try {
                $xml = self::xml($payload);
            } catch (DeviceException) {
                return;
            }
            $eventNode = $xml->AccessControllerEvent;
            if (! count($eventNode)) {
                return;
            }
            $event = [];
            foreach ($eventNode->children() as $key => $value) {
                $event[$key] = (string) $value;
            }
            $time = (string) $xml->dateTime;
            $type = (string) $xml->eventType;
        } else {
            return;
        }

        if ($type !== 'AccessControllerEvent' || ! is_array($event)) {
            return;
        }

        $normalized = $this->normalize($event, is_string($time) ? $time : null);
        if ($normalized !== null) {
            yield $normalized;
        }
    }

    public function timestamp(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || ! preg_match(
            '/^(\d{4})-(\d\d)-(\d\d)T(?:[01]\d|2[0-3]):[0-5]\d:[0-5]\d(?:\.\d{1,6})?(?:Z|[+-](?:[01]\d|2[0-3]):[0-5]\d)?$/D',
            $value, $matches,
        ) || ! checkdate((int) $matches[2], (int) $matches[3], (int) $matches[1])) {
            return null;
        }

        try {
            return CarbonImmutable::parse($value, $this->timezone);
        } catch (Throwable) {
            return null;
        }
    }

    public static function xml(string $body): SimpleXMLElement
    {
        if (stripos($body, '<!DOCTYPE') !== false || stripos($body, '<!ENTITY') !== false) {
            throw new DeviceException('The device returned an unsupported XML document.');
        }

        $value = simplexml_load_string($body, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        if ($value === false) {
            throw new DeviceException('The device returned malformed XML.');
        }

        return $value;
    }

    private function integer(mixed $value): ?int
    {
        if (is_string($value) && preg_match('/^0x[0-9a-f]{1,8}$/iD', $value)) {
            return (int) hexdec(substr($value, 2));
        }

        return is_int($value) || (is_string($value) && ctype_digit($value)) ? (int) $value : null;
    }
}
