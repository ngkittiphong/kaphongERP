<?php

namespace App\Console\Commands\Hr;

use App\Services\Hr\Devices\DeviceException;
use App\Services\Hr\Devices\DigestTransport;
use App\Services\Hr\Devices\HikvisionDeviceAdapter;
use App\Services\Hr\Devices\HikvisionEvents;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Dotenv\Dotenv;
use Illuminate\Console\Command;
use Symfony\Component\HttpFoundation\IpUtils;
use Throwable;

class HikvisionProbe extends Command
{
    protected $signature = 'hr:hikvision-probe
        {--physical : Opt in to testing the configured development terminal}
        {--write-test : Create, update, deactivate, reactivate and clean up a dedicated test employee}
        {--card-association : Verify enrollment using a randomized synthetic card number}
        {--face-jpeg= : Explicitly approved local JPEG for upload to the test employee}
        {--operator : Guide a present operator through face, fingerprint and card capture}
        {--capture= : Run only face, fingerprint or card capture during an operator session}
        {--capabilities : Read enrollment and notification capability descriptions}
        {--verify-settings-write : Write the current attendance mode and manual clock back and verify them}
        {--verify-cleanup= : Check that the specified temporary test employee is absent}
        {--stream=0 : Observe the stream for up to 120 seconds}';

    protected $description = 'Verify Hikvision ISAPI on the opted-in development terminal';

    public function handle(): int
    {
        try {
            return $this->runProbe();
        } catch (DeviceException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }

    private function runProbe(): int
    {
        try {
            $settings = Dotenv::createArrayBacked(base_path())->safeLoad();
        } catch (Throwable) {
            throw new DeviceException('The local hardware probe configuration could not be read.');
        }
        if (! $this->option('physical') || ! filter_var($settings['HIKVISION_TEST_ENABLED'] ?? false, FILTER_VALIDATE_BOOL)) {
            throw new DeviceException('The physical probe requires --physical and HIKVISION_TEST_ENABLED in the local environment file.');
        }
        if (($this->option('operator') || $this->option('face-jpeg') || $this->option('card-association')) && ! $this->option('write-test')) {
            throw new DeviceException('Enrollment probes require --write-test to isolate the employee identity.');
        }
        if ($this->option('operator') && ! $this->input->isInteractive()) {
            throw new DeviceException('The capture probe requires an interactive operator.');
        }

        $host = $settings['HIKVISION_TEST_HOST'] ?? '';
        $port = (int) ($settings['HIKVISION_TEST_PORT'] ?? 0);
        $username = $settings['HIKVISION_TEST_USERNAME'] ?? '';
        $password = $settings['HIKVISION_TEST_PASSWORD'] ?? '';
        if (! filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)
            || ! IpUtils::checkIp($host, ['10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16'])
            || $port < 1 || $port > 65535 || $username === '' || $password === '') {
            throw new DeviceException('Configure the authorized private IPv4 development terminal and its credentials in the local environment file.');
        }

        $transport = new DigestTransport(
            $settings['HIKVISION_TEST_PROTOCOL'] ?? 'http', $host, $port, $username, $password, [$host],
        );
        $device = new HikvisionDeviceAdapter($transport, new DateTimeZone((string) config('hr.timezone', 'Asia/Bangkok')));

        $info = $device->deviceInfo();
        if ($info['model'] !== 'DS-K1T320MFWX') {
            throw new DeviceException('The configured development terminal did not identify as the expected DS-K1T320MFWX.');
        }
        $this->info('Connected to '.$info['model'].' '.$info['firmware']);
        if (is_string($cleanupId = $this->option('verify-cleanup'))) {
            $prefix = $settings['HIKVISION_TEST_EMPLOYEE_PREFIX'] ?? '';
            if ($prefix === '' || ! preg_match('/^'.preg_quote($prefix, '/').'\d{6}$/D', $cleanupId)) {
                throw new DeviceException('Provide a generated hardware test employee ID for this terminal.');
            }
            if ($device->findUser($cleanupId) !== null) {
                throw new DeviceException('The hardware test employee remains on the terminal.');
            }
            $this->info('Verified hardware test employee '.$cleanupId.' is absent.');
        }
        $page = $device->users(0, 2);
        $this->info('Employee search verified. Terminal count '.$device->userCount().', first page size '.count($page['users']).'.');
        $this->info('Advertised access capabilities '.count(array_filter($device->capabilities())).'.');
        if ($this->option('capabilities')) {
            $this->readCapabilities($transport);
        }
        $this->info('Device clock '.$device->deviceTime()->toAtomString().'.');
        $device->notificationHost(1);
        $this->info('Notification slot 1 can be read.');

        try {
            $modes = $device->attendanceModes();
            $this->info('Attendance mode '.$device->attendanceMode().'. Allowed modes '.implode(', ', $modes).'.');
        } catch (DeviceException $exception) {
            $this->warn('Attendance mode read failed. '.$exception->getMessage());
        }

        if ($this->option('verify-settings-write')) {
            $this->verifySettingsWrite($device, $transport);
        }

        $now = CarbonImmutable::now('UTC');
        $page = $device->attendanceEvents($now->subDays(7), $now, 0, 10);
        $this->info('Historical event search verified. Normalized successful events on first page '.count($page['events']).'.');
        if ($page['next_offset'] !== null) {
            $next = $device->attendanceEvents($now->subDays(7), $now, $page['next_offset'], 10);
            $this->info('Second historical page read. Normalized successful events '.count($next['events']).'.');
        }

        if ($this->option('write-test')) {
            $device->withTestEmployee($settings['HIKVISION_TEST_EMPLOYEE_PREFIX'] ?? '', function (string $id, string $name) use ($device): void {
                $this->info('Created and verified hardware test employee '.$id.'.');
                $device->upsertUser($id, $name.' updated', true);
                $this->info('Verified hardware test employee rename.');
                $device->upsertUser($id, $name.' updated', false);
                $this->info('Verified hardware test employee deactivation.');
                $device->upsertUser($id, $name.' updated', true);
                $this->info('Verified hardware test employee reactivation.');
                try {
                    $this->exerciseEnrollment($device, $id);
                } finally {
                    $this->exerciseStream($device, $id);
                }
            });
            $this->info('Verified hardware test employee cleanup.');
        } else {
            $this->exerciseStream($device);
        }

        return self::SUCCESS;
    }

    private function exerciseEnrollment(HikvisionDeviceAdapter $device, string $id): void
    {
        if ($this->option('card-association')) {
            $device->enrollCard($id, (string) random_int(1_000_000_000, 2_000_000_000));
            $this->info('Verified synthetic card association to the hardware test employee.');
        }

        $file = $this->option('face-jpeg');
        if (is_string($file)) {
            $sample = is_file($file) ? @file_get_contents($file, false, null, 0, 2_097_153) : false;
            if ($sample === false) {
                throw new DeviceException('The approved JPEG could not be read.');
            }
            $device->uploadFace($id, $sample);
            unset($sample);
            $this->info('Verified approved JPEG face enrollment.');
        }

        if (! $this->option('operator')) {
            return;
        }

        $operations = [
            'face' => ['stand in front of the camera for face capture', fn () => $device->captureFace($id)],
            'fingerprint' => ['present a finger to the fingerprint sensor for slot 1', fn () => $device->captureFingerprint($id, 1)],
            'card' => ['tap an unassigned RFID test card on the reader', fn () => $device->captureCard($id)],
        ];
        $capture = $this->option('capture');
        if ($capture !== null) {
            if (! isset($operations[$capture])) {
                throw new DeviceException('Choose face, fingerprint or card.');
            }
            $operations = [$operations[$capture]];
        }
        $failed = false;
        foreach ($operations as [$description, $operation]) {
            if ($this->confirm('Ready to '.$description.'?')) {
                try {
                    $operation();
                    $this->info('Verified '.$description.'.');
                } catch (DeviceException $exception) {
                    $this->warn($exception->getMessage());
                    $failed = true;
                }
            } else {
                $this->warn('WAITING_FOR_PHYSICAL_INTERACTION to '.$description.'.');
                $failed = true;
            }
        }
        if ($failed) {
            throw new DeviceException('One or more physical enrollment checks remain unresolved.');
        }
    }

    private function exerciseStream(HikvisionDeviceAdapter $device, ?string $employeeId = null): void
    {
        $seconds = max(0, min(120, (int) $this->option('stream')));
        if ($seconds === 0) {
            return;
        }
        if ($this->option('operator') && ! $this->confirm('Ready to start the live attendance listener?')) {
            throw new DeviceException('WAITING_FOR_PHYSICAL_INTERACTION for a successful attendance scan.');
        }

        $count = 0;
        $matches = 0;
        $this->info('Listening for attendance scans.');
        foreach ($device->streamNotifications($seconds) as $event) {
            $count++;
            if ($employeeId !== null && $event['external_employee_id'] === $employeeId) {
                $matches++;
            }
        }
        $this->info('Authenticated stream connection observed. Successful attendance events '.$count.'.');
        if ($employeeId !== null) {
            $this->info('Successful stream events for the dedicated test employee '.$matches.'.');
        }
        if ($employeeId !== null && $this->option('operator') && $matches === 0) {
            throw new DeviceException('No successful stream event matched the dedicated test employee.');
        }
    }

    private function readCapabilities(DigestTransport $transport): void
    {
        $paths = [
            '/ISAPI/Intelligent/FDLib/capabilities?format=json',
            '/ISAPI/AccessControl/CaptureFaceData/capabilities',
            '/ISAPI/AccessControl/FingerPrintCfg/capabilities?format=json',
            '/ISAPI/AccessControl/CaptureFingerPrint/capabilities',
            '/ISAPI/AccessControl/CardInfo/capabilities?format=json',
            '/ISAPI/AccessControl/CaptureCardInfo/capabilities?format=json',
            '/ISAPI/Event/notification/httpHosts/capabilities',
            '/ISAPI/Event/notification/subscribeEventCap',
        ];

        foreach ($paths as $path) {
            try {
                [$body] = $transport->request('GET', $path);
                $this->info('Capability endpoint verified '.$path);
                if (str_starts_with($path, '/ISAPI/Event/notification/')) {
                    $this->describeNotificationCapabilities($body);
                }
            } catch (DeviceException $exception) {
                $this->warn($path.' '.$exception->getMessage());
            }
        }
    }

    private function describeNotificationCapabilities(string $body): void
    {
        $xml = HikvisionEvents::xml($body);
        if (! in_array($xml->getName(), ['HttpHostNotificationCap', 'SubscribeEventCap'], true)) {
            throw new DeviceException('The terminal did not return a recognized notification capability document.');
        }
        $options = [
            'eventMode' => ['all', 'list'],
            'parameterFormatType' => ['XML', 'JSON'],
            'httpAuthenticationMethod' => ['none', 'MD5digest'],
            'uploadImagesDataType' => ['URL', 'binary'],
            'type' => ['AccessControllerEvent'],
            'eventType' => ['AccessControllerEvent'],
        ];
        $advertised = [];

        foreach ($options as $field => $allowed) {
            foreach ($xml->xpath('//*[local-name()="'.$field.'"]') ?: [] as $entry) {
                $values = preg_split('/[,\s]+/', (string) $entry.' '.(string) $entry['opt']);
                foreach ($allowed as $value) {
                    if (in_array(strtolower($value), array_map('strtolower', $values), true)) {
                        $advertised[$field][$value] = $value;
                    }
                }
            }
        }

        $this->info('Notification capability document '.$xml->getName().'.');
        foreach ($advertised as $field => $values) {
            $this->info('Advertised '.$field.' '.implode(', ', $values).'.');
        }
        if (! isset($advertised['type']) && ! isset($advertised['eventType'])) {
            $this->info('This description did not list AccessControllerEvent.');
        }
    }

    private function verifySettingsWrite(HikvisionDeviceAdapter $device, DigestTransport $transport): void
    {
        $modePath = '/ISAPI/AccessControl/Configuration/attendanceMode?format=json';
        [$previousModeBody] = $transport->request('GET', $modePath);
        $previousMode = json_decode($previousModeBody, true, 32)['AttendanceMode'] ?? null;
        if (! is_array($previousMode) || ! is_string($previousMode['mode'] ?? null)) {
            throw new DeviceException('The terminal did not return its original attendance settings.');
        }
        $device->setAttendanceMode($previousMode['mode']);
        [$confirmedModeBody] = $transport->request('GET', $modePath);
        if ((json_decode($confirmedModeBody, true, 32)['AttendanceMode'] ?? null) != $previousMode) {
            $transport->request('PUT', $modePath, ['body' => $previousModeBody, 'headers' => ['Content-Type' => 'application/json']]);
            [$restored] = $transport->request('GET', $modePath);
            throw new DeviceException((json_decode($restored, true, 32)['AttendanceMode'] ?? null) == $previousMode
                ? 'Additional attendance settings changed and were restored.'
                : 'Additional attendance settings changed. Restoration could not be confirmed.');
        }
        $this->info('Same-value attendance mode write verified with all settings preserved.');

        [$previousClockBody] = $transport->request('GET', '/ISAPI/System/time');
        $previousClock = HikvisionEvents::xml($previousClockBody);
        if (strcasecmp((string) $previousClock->timeMode, 'manual') !== 0) {
            $this->warn('Manual clock write was skipped because automatic clock management is active.');

            return;
        }
        $device->setDeviceTime($device->deviceTime());
        [$newClockBody] = $transport->request('GET', '/ISAPI/System/time');
        $newClock = HikvisionEvents::xml($newClockBody);
        if ((string) $previousClock->timeMode !== (string) $newClock->timeMode
            || (string) $previousClock->timeZone !== (string) $newClock->timeZone) {
            throw new DeviceException('The terminal did not preserve its clock mode and timezone.');
        }
        $this->info('Fresh manual clock write verified with clock mode and timezone preserved.');
    }
}
