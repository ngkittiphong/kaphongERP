<?php

namespace App\Services\Hr\Devices;

use Carbon\CarbonImmutable;
use DateTimeZone;
use DOMDocument;
use Illuminate\Support\Str;
use SimpleXMLElement;

final class HikvisionDeviceAdapter implements DeviceAdapter
{
    use HikvisionEnrollment;

    private const ACCESS = '/ISAPI/AccessControl/';

    private const FACE = '/ISAPI/Intelligent/FDLib/';

    private const MODE = self::ACCESS.'Configuration/attendanceMode';

    private const TIME = '/ISAPI/System/time';

    private const NOTIFICATIONS = '/ISAPI/Event/notification/httpHosts/';

    private const XML_NAMESPACE = 'http://www.isapi.org/ver20/XMLSchema';

    private HikvisionEvents $events;

    private ?string $attendanceSearch = null;

    private ?string $userSearch = null;

    public function __construct(
        private readonly DigestTransport $transport,
        private readonly DateTimeZone $timezone,
        private readonly ?array $defaultAccessPlan = null,
    ) {
        $this->events = new HikvisionEvents($timezone);
    }

    public function deviceInfo(): array
    {
        $info = $this->readXml('/ISAPI/System/deviceInfo');
        $firmware = trim((string) $info->firmwareVersion.' '.(string) $info->firmwareReleasedDate);

        if ((string) $info->model === '') {
            throw new DeviceException('The device did not return its model information.');
        }

        return [
            'model' => mb_substr((string) $info->model, 0, 120),
            'firmware' => mb_substr($firmware, 0, 120),
            'serial_number' => mb_substr((string) $info->serialNumber, 0, 120),
        ];
    }

    public function capabilities(): array
    {
        $capabilities = $this->readXml(self::ACCESS.'capabilities');
        $map = [];
        foreach ($capabilities->xpath('//*') ?: [] as $node) {
            $name = $node->getName();
            if (str_starts_with($name, 'isSupport')
                && in_array(strtolower((string) $node), ['true', 'false', '1', '0'], true)) {
                $map[substr($name, 9)] = filter_var((string) $node, FILTER_VALIDATE_BOOL);
            }
        }

        return $map;
    }

    public function userCount(): int
    {
        $count = $this->json('GET', self::ACCESS.'UserInfo/Count')['UserInfoCount']['userNumber'] ?? null;

        if (filter_var($count, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]) === false) {
            throw new DeviceException('The device did not return a valid employee count.');
        }

        return (int) $count;
    }

    public function users(int $offset = 0, int $limit = 50): array
    {
        if ($offset === 0 || $this->userSearch === null) {
            $this->userSearch = str_replace('-', '', (string) Str::uuid());
        }

        return $this->userPage([
            'searchID' => $this->userSearch,
            'searchResultPosition' => $offset,
            'maxResults' => $this->pageSize($offset, $limit),
        ]);
    }

    public function findUser(string $externalId): ?array
    {
        $this->validateEmployeeId($externalId);
        $page = $this->userPage([
            'searchID' => str_replace('-', '', (string) Str::uuid()),
            'searchResultPosition' => 0,
            'maxResults' => 1,
            'EmployeeNoList' => [['employeeNo' => $externalId]],
        ]);

        $employee = $page['users'][0] ?? null;
        if ($employee !== null && $employee['external_employee_id'] !== $externalId) {
            throw new DeviceException('The terminal returned a different employee identity.');
        }

        return $employee;
    }

    public function upsertUser(string $externalId, string $name, bool $active): void
    {
        $this->assertWritableEmployee($externalId);
        $name = trim($name);
        if ($name === '' || strlen($name) > 128 || preg_match('/[\x00-\x1f]/', $name)) {
            throw new DeviceException('The device employee name is invalid.');
        }

        $existing = $this->findUser($externalId);
        if ($existing['protected'] ?? false) {
            throw new DeviceException('The terminal employee is protected.');
        }
        $access = $active && $this->defaultAccessPlan !== null ? $this->accessForSync($existing) : null;
        $this->writeUser($externalId, $name, $active, $existing !== null, $access);
    }

    public function createUser(string $externalId, string $name, bool $active): void
    {
        $this->assertWritableEmployee($externalId);
        if ($this->findUser($externalId) !== null) {
            throw new DeviceException('The requested employee identity already exists on the device.');
        }

        $this->writeUser($externalId, $name, $active, false);
    }

    public function withTestEmployee(string $prefix, callable $exercise): void
    {
        if (! preg_match('/^[A-Za-z0-9_-]{1,14}$/D', $prefix)) {
            throw new DeviceException('Configure a valid hardware test employee prefix.');
        }
        $suffix = (string) random_int(100000, 999999);
        $identity = $prefix.$suffix;
        $name = 'ERP HR test '.$suffix;
        if ($this->findUser($identity) !== null) {
            throw new DeviceException('The generated hardware test identity is already in use. Run again to generate a new identity.');
        }

        try {
            $this->createUser($identity, $name, true);
            $exercise($identity, $name);
        } finally {
            try {
                $this->cleanupTestEmployee($identity, $name);
            } catch (DeviceException) {
                throw new DeviceException('The terminal did not verify cleanup of hardware test employee '.$identity.'.');
            }
        }
    }

    private function cleanupTestEmployee(string $identity, string $name): void
    {
        $employee = $this->findUser($identity);
        if ($employee === null) {
            return;
        }
        if (! in_array($employee['name'], [$name, $name.' updated'], true) || $employee['protected']) {
            throw new DeviceException('The temporary record no longer matches the identity created by this test.');
        }

        $this->writeJson('PUT', self::ACCESS.'UserInfoDetail/Delete', ['UserInfoDetail' => [
            'mode' => 'byEmployeeNo',
            'EmployeeNoList' => [['employeeNo' => $identity]],
        ]]);
        for ($attempt = 0; $attempt < 8; $attempt++) {
            if ($this->findUser($identity) === null) {
                return;
            }
            usleep(250_000);
        }

        throw new DeviceException('The temporary record remained after the terminal acknowledged deletion.');
    }

    private function writeUser(string $externalId, string $name, bool $active, bool $exists, ?array $access = null): void
    {
        $user = [
            'employeeNo' => $externalId,
            'name' => $name,
            'userType' => $active ? 'normal' : 'blackList',
        ];
        if (! $exists) {
            $user += [
                'localUIRight' => false,
                'Valid' => [
                    'enable' => true,
                    'beginTime' => CarbonImmutable::now($this->timezone)->subDay()->format('Y-m-d\TH:i:s'),
                    'endTime' => '2037-12-31T23:59:59',
                    'timeType' => 'local',
                ],
            ];
        }

        if ($access !== null && $access['apply']) {
            $door = $this->defaultAccessPlan['door'];
            $user['doorRight'] = (string) $door;
            $user['RightPlan'] = [['doorNo' => $door, 'planTemplateNo' => (string) $this->defaultAccessPlan['template']]];
        }

        try {
            $this->writeJson(
                $exists ? 'PUT' : 'POST',
                self::ACCESS.($exists ? 'UserInfo/Modify' : 'UserInfo/Record'),
                ['UserInfo' => $user],
            );
        } catch (DeviceException $exception) {
            if (! ($access['apply'] ?? false)) {
                throw $exception;
            }

            throw new DeviceAccessPlanException('The terminal rejected the employee update with the default access plan.', previous: $exception);
        }
        $employee = $this->findUser($externalId);
        if ($employee === null || $employee['name'] !== $name || $employee['active'] !== $active) {
            throw new DeviceException('The terminal did not verify the employee update.');
        }
        if ($access !== null && $employee['access'] !== $access['expected']) {
            throw new DeviceAccessPlanException('The terminal did not verify the employee access plan.');
        }
    }

    private function accessForSync(?array $existing): array
    {
        $door = $this->defaultAccessPlan['door'];
        $template = $this->defaultAccessPlan['template'];
        $expected = ['doors' => [$door], 'plans' => [$door => [$template]]];

        if ($existing !== null) {
            $current = $existing['access'];
            if ($current === null) {
                throw new DeviceAccessPlanException('The terminal did not report the employee access plan.');
            }
            if (array_intersect($current['doors'], array_keys($current['plans'])) !== []) {
                return ['apply' => false, 'expected' => $current];
            }
            if (array_diff($current['doors'], [$door]) !== [] || array_diff_key($current['plans'], $expected['plans']) !== []
                || array_diff($current['plans'][$door] ?? [], [$template]) !== []) {
                throw new DeviceAccessPlanException('The employee has a different incomplete access plan.');
            }
        }

        try {
            $config = $this->json('GET', self::ACCESS.'UserRightPlanTemplate/'.$template)['UserRightPlanTemplate'] ?? [];
        } catch (DeviceException $exception) {
            throw new DeviceAccessPlanException('The terminal could not read the default access template.', previous: $exception);
        }
        if (! filter_var($config['enable'] ?? false, FILTER_VALIDATE_BOOL)) {
            throw new DeviceAccessPlanException('The selected access template is disabled or unavailable.');
        }

        return ['apply' => true, 'expected' => $expected];
    }

    private function userAccess(array $user): ?array
    {
        if (! is_string($user['doorRight'] ?? null) || ! is_array($user['RightPlan'] ?? null)) {
            return null;
        }

        $plans = [];
        foreach ($user['RightPlan'] as $row) {
            if (! is_array($row) || ! is_string($row['planTemplateNo'] ?? '')) {
                return null;
            }
            $door = filter_var($row['doorNo'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $templates = $this->accessNumbers($row['planTemplateNo'] ?? '');
            if ($door !== false && $templates !== []) {
                $plans[$door] = array_values(array_unique(array_merge($plans[$door] ?? [], $templates)));
                sort($plans[$door]);
            }
        }
        ksort($plans);

        return ['doors' => $this->accessNumbers($user['doorRight']), 'plans' => $plans];
    }

    private function accessNumbers(string $values): array
    {
        $numbers = array_filter(array_map(static fn (string $value) => filter_var(trim($value), FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]), explode(',', $values)));
        $numbers = array_values(array_unique($numbers));
        sort($numbers);

        return $numbers;
    }

    public function deviceTime(): CarbonImmutable
    {
        $time = $this->readXml(self::TIME);

        return $this->events->timestamp((string) $time->localTime)
            ?? throw new DeviceException('The terminal did not return a valid clock value.');
    }

    public function setDeviceTime(CarbonImmutable $instant): void
    {
        $xml = $this->readXml(self::TIME);
        if (strcasecmp((string) $xml->timeMode, 'manual') !== 0) {
            throw new DeviceException('The terminal is configured to manage its clock automatically.');
        }

        $xml->localTime = $instant->setTimezone($this->timezone)->toAtomString();
        $this->writeXml('PUT', self::TIME, $xml->asXML());
        if (abs($instant->diffInSeconds($this->deviceTime())) > 15) {
            throw new DeviceException('The terminal did not verify the clock change.');
        }
    }

    public function attendanceMode(): string
    {
        $mode = $this->json('GET', self::MODE)['AttendanceMode']['mode'] ?? null;

        return is_string($mode) ? $mode : throw new DeviceException('The device did not return its attendance mode.');
    }

    public function attendanceModes(): array
    {
        $modes = $this->json('GET', self::MODE.'/capabilities')['AttendanceMode']['mode']['@opt'] ?? [];
        $available = is_string($modes)
            ? array_map('trim', explode(',', $modes))
            : (is_array($modes) ? array_filter($modes, 'is_string') : []);

        return array_values(array_intersect(['disable', 'manual', 'auto', 'manualAndAuto'], $available));
    }

    public function setAttendanceMode(string $mode): void
    {
        if (! in_array($mode, $this->attendanceModes(), true)) {
            throw new DeviceException('The requested attendance mode is unavailable on this device.');
        }

        $current = $this->json('GET', self::MODE)['AttendanceMode'] ?? [];
        if (! is_array($current) || ! is_string($current['mode'] ?? null)) {
            throw new DeviceException('The terminal did not return current attendance settings.');
        }
        $settings = array_intersect_key($current, array_flip(['attendanceStatusTime', 'reqAttendanceStatus']));
        $this->writeJson('PUT', self::MODE, ['AttendanceMode' => ['mode' => $mode] + $settings]);
        if ($this->attendanceMode() !== $mode) {
            throw new DeviceException('The terminal did not verify the attendance mode change.');
        }
    }

    public function notificationHost(int $slot): string
    {
        $path = $this->notificationSlot($slot);
        $xml = $this->readXml($path);
        if ($xml->getName() !== 'HttpHostNotification' || (int) $xml->id !== $slot) {
            throw new DeviceException('The terminal did not return the requested notification slot.');
        }

        return $xml->asXML();
    }

    public function setNotificationHost(int $slot, string $xml): void
    {
        $document = HikvisionEvents::xml($xml);
        if ($document->getName() !== 'HttpHostNotification' || (int) $document->id !== $slot) {
            throw new DeviceException('The notification document does not match the selected slot.');
        }

        $this->writeXml('PUT', $this->notificationSlot($slot), $xml);
    }

    public function testNotificationHost(int $slot): void
    {
        $path = $this->notificationSlot($slot).'/test';
        try {
            [$body] = $this->transport->request('POST', $path);
        } catch (DeviceException $exception) {
            if ($exception->getCode() !== 400) {
                throw $exception;
            }

            $configured = HikvisionEvents::xml($this->notificationHost($slot));
            if (strcasecmp((string) $configured->httpAuthenticationMethod, 'none') !== 0) {
                throw new DeviceException('The terminal requires authenticated listener settings for the test.');
            }
            unset($configured->password);

            $document = new DOMDocument('1.0', 'UTF-8');
            $namespace = $configured->getDocNamespaces()[''] ?? self::XML_NAMESPACE;
            $list = $document->createElementNS($namespace, 'HttpHostNotificationList');
            $list->setAttribute('version', '2.0');
            $document->appendChild($list);
            $list->appendChild($document->importNode(dom_import_simplexml($configured), true));
            $headers = ['Content-Type' => 'application/xml'];
            try {
                [$body] = $this->transport->request('POST', $path, ['body' => $document->saveXML(), 'headers' => $headers]);
            } catch (DeviceException $wrapped) {
                if ($wrapped->getCode() !== 400) {
                    throw $wrapped;
                }

                [$body] = $this->transport->request('POST', $path, ['body' => $configured->asXML(), 'headers' => $headers]);
            }
        }

        if (str_starts_with(ltrim($body), '<')) {
            $answer = HikvisionEvents::xml($body);
            if ($answer->getName() === 'HttpHostTestResult') {
                if (strcasecmp(trim((string) $answer->errorDescription), 'ok') !== 0) {
                    throw new DeviceException('The terminal could not reach the configured notification listener.');
                }

                return;
            }
        }
        $this->assertWriteSuccess($body);
    }

    public function attendanceEvents(CarbonImmutable $from, CarbonImmutable $to, int $offset, int $limit): array
    {
        if ($from->greaterThan($to)) {
            throw new DeviceException('The attendance search dates are reversed.');
        }
        if ($offset === 0 || $this->attendanceSearch === null) {
            $this->attendanceSearch = str_replace('-', '', (string) Str::uuid());
        }

        $data = $this->json('POST', self::ACCESS.'AcsEvent', ['AcsEventCond' => [
            'searchID' => $this->attendanceSearch,
            'searchResultPosition' => $offset,
            'maxResults' => $this->pageSize($offset, $limit),
            'major' => 5,
            'minor' => 0,
            'startTime' => $from->setTimezone($this->timezone)->toAtomString(),
            'endTime' => $to->setTimezone($this->timezone)->toAtomString(),
            'picEnable' => false,
        ]])['AcsEvent'] ?? null;
        $rows = $this->pageRows($data, 'InfoList');
        $events = [];
        foreach ($rows as $row) {
            $event = $this->events->normalize($row);
            if ($event !== null) {
                $events[] = $event;
            }
        }

        return ['events' => $events, 'next_offset' => $this->nextOffset($data, $rows, $offset)];
    }

    public function parseNotification(string $payload): iterable
    {
        yield from $this->events->notification($payload);
    }

    public function streamNotifications(int $seconds = 30): iterable
    {
        $decoder = null;
        foreach ($this->transport->stream('/ISAPI/Event/notification/alertStream', $seconds) as [$chunk, $type]) {
            if ($decoder === null) {
                if (! preg_match('/\bboundary\s*=\s*"?([A-Za-z0-9_.=+-]{1,100})/i', $type, $boundary)) {
                    throw new DeviceException('The terminal stream did not return multipart events.');
                }
                $decoder = new MultipartDecoder($boundary[1]);
            }

            foreach ($decoder->feed($chunk) as [$partType, $part]) {
                if (str_contains($partType, 'json') || str_contains($partType, 'xml')) {
                    yield from $this->parseNotification($part);
                }
            }
        }

        if ($decoder !== null) {
            foreach ($decoder->feed('', true) as [$type, $part]) {
                if (str_contains($type, 'json') || str_contains($type, 'xml')) {
                    yield from $this->parseNotification($part);
                }
            }
        }
    }

    private function userPage(array $conditions): array
    {
        $data = $this->json('POST', self::ACCESS.'UserInfo/Search', ['UserInfoSearchCond' => $conditions])['UserInfoSearch'] ?? null;
        $rows = $this->pageRows($data, 'UserInfo');
        $users = [];
        foreach ($rows as $row) {
            $employeeId = (string) ($row['employeeNo'] ?? '');
            $this->validateEmployeeId($employeeId);
            $type = (string) ($row['userType'] ?? '');
            $users[] = [
                'external_employee_id' => $employeeId,
                'name' => (string) ($row['name'] ?? ''),
                'active' => strtolower($type) !== 'blacklist',
                'type' => $type,
                'protected' => $employeeId === '888888' || filter_var($row['localUIRight'] ?? false, FILTER_VALIDATE_BOOL)
                    || ! in_array(strtolower($type), ['normal', 'blacklist'], true),
                'access' => $this->userAccess($row),
                'enrollment' => [
                    'face' => isset($row['numOfFace']) ? (int) $row['numOfFace'] : null,
                    'fingerprint' => isset($row['numOfFP']) ? (int) $row['numOfFP'] : null,
                    'card' => isset($row['numOfCard']) ? (int) $row['numOfCard'] : null,
                ],
            ];
        }

        return ['users' => $users, 'next_offset' => $this->nextOffset($data, $rows, $conditions['searchResultPosition'])];
    }

    private function pageRows(?array $page, string $key): array
    {
        if ($page === null || ! isset($page['totalMatches']) || ! is_numeric($page['totalMatches'])) {
            throw new DeviceException('The terminal did not return a recognizable search page.');
        }

        $rows = $page[$key] ?? [];
        if (! is_array($rows) || ! array_is_list($rows)) {
            throw new DeviceException('The terminal returned an invalid search result list.');
        }

        foreach ($rows as $row) {
            if (! is_array($row)) {
                throw new DeviceException('The terminal returned an invalid search result.');
            }
        }

        return $rows;
    }

    private function nextOffset(array $page, array $rows, int $offset): ?int
    {
        $next = $offset + count($rows);
        $hasMore = $page['responseStatusStrg'] ?? $page['responseStatusStr'] ?? '';
        if ($hasMore === 'MORE' || $next < (int) $page['totalMatches']) {
            if ($next === $offset) {
                throw new DeviceException('The terminal did not advance the search cursor.');
            }

            return $next;
        }

        return null;
    }

    private function pageSize(int $offset, int $limit): int
    {
        if ($offset < 0 || $limit < 1) {
            throw new DeviceException('The device search page parameters are invalid.');
        }

        return min($limit, 50);
    }

    private function validateEmployeeId(string $employeeId): void
    {
        if (! preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $employeeId)) {
            throw new DeviceException('The device employee identity is invalid.');
        }
    }

    private function assertWritableEmployee(string $employeeId): void
    {
        $this->validateEmployeeId($employeeId);
        if ($employeeId === '888888') {
            throw new DeviceException('The terminal administrator is protected.');
        }
    }

    private function notificationSlot(int $slot): string
    {
        if ($slot < 1 || $slot > 64) {
            throw new DeviceException('The notification slot is invalid.');
        }

        return self::NOTIFICATIONS.$slot;
    }

    private function json(string $method, string $path, ?array $data = null, int $timeout = 7): array
    {
        [$body] = $this->transport->request(
            $method, $path.(str_contains($path, '?') ? '&' : '?').'format=json',
            $data === null ? [] : ['json' => $data], $timeout,
        );
        $result = json_decode($body, true, 64);
        if (! is_array($result)) {
            throw new DeviceException('The device did not return a valid JSON response.');
        }
        if (isset($result['statusCode'])) {
            $this->assertStatus($result['statusCode'], $result['subStatusCode'] ?? null);
        }

        return $result;
    }

    private function writeJson(string $method, string $path, array $data): void
    {
        $result = $this->json($method, $path, $data);
        $this->assertStatus($result['statusCode'] ?? null, $result['subStatusCode'] ?? null);

    }

    private function readXml(string $path): SimpleXMLElement
    {
        [$body] = $this->transport->request('GET', $path);
        $xml = HikvisionEvents::xml($body);
        if ($xml->getName() === 'ResponseStatus') {
            $this->assertStatus((int) $xml->statusCode, (string) $xml->subStatusCode);
        }

        return $xml;
    }

    private function writeXml(string $method, string $path, string $xml): void
    {
        [$body] = $this->transport->request($method, $path, [
            'body' => $xml,
            'headers' => ['Content-Type' => 'application/xml'],
        ]);
        $this->assertWriteSuccess($body);
    }

    private function assertWriteSuccess(string $body): void
    {
        if (str_starts_with(ltrim($body), '{')) {
            $status = json_decode($body, true, 64);
            $this->assertStatus($status['statusCode'] ?? null, $status['subStatusCode'] ?? null);

            return;
        }

        $status = HikvisionEvents::xml($body);
        $this->assertStatus((string) $status->statusCode, (string) $status->subStatusCode);
    }

    private function assertStatus(mixed $code, mixed $subStatus): void
    {
        if (in_array($code, [1, '1'], true)) {
            return;
        }

        $reason = match ($subStatus) {
            'notSupport' => 'The device does not support this operation.',
            'deviceBusy' => 'The device is busy. Retry after the active capture finishes.',
            default => 'The terminal did not confirm the requested operation.',
        };

        throw new DeviceException($reason);
    }
}
