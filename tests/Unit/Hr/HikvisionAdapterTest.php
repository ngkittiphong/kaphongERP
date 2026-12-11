<?php

namespace Tests\Unit\Hr;

use App\Services\Hr\Devices\DeviceAccessPlanException;
use App\Services\Hr\Devices\DeviceException;
use App\Services\Hr\Devices\DigestTransport;
use App\Services\Hr\Devices\HikvisionDeviceAdapter;
use App\Services\Hr\Devices\MultipartDecoder;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class HikvisionAdapterTest extends TestCase
{
    public function test_historical_pages_filter_denied_authentication_and_match_push_notifications(): void
    {
        $fixture = json_decode($this->fixture('acs-event-page.json'), true, 64, JSON_THROW_ON_ERROR);
        $searchId = null;
        Http::fake(function (Request $request) use ($fixture, &$searchId) {
            $this->assertSame('/ISAPI/AccessControl/AcsEvent', parse_url($request->url(), PHP_URL_PATH));
            $criteria = $request['AcsEventCond'];
            $this->assertFalse($criteria['picEnable']);
            $this->assertSame('2026-12-11T07:00:00+07:00', $criteria['startTime']);
            $this->assertSame(5, $criteria['major']);
            if ($criteria['searchResultPosition'] === 0) {
                $searchId = $criteria['searchID'];

                return Http::response($fixture);
            }

            $this->assertSame(3, $criteria['searchResultPosition']);
            $this->assertSame($searchId, $criteria['searchID']);

            return Http::response(['AcsEvent' => [
                'responseStatusStrg' => 'OK',
                'totalMatches' => 4,
                'InfoList' => [[
                    'major' => 5,
                    'minor' => 1,
                    'employeeNoString' => 'SAMPLE01',
                    'serialNo' => 103,
                    'time' => '2026-12-11T18:00:00',
                    'attendanceStatus' => 'checkOut',
                ]],
            ]]);
        });

        $adapter = $this->adapter();
        $from = CarbonImmutable::parse('2026-12-11T00:00:00+00:00');
        $page = $adapter->attendanceEvents($from, $from->addDay(), 0, 3);
        $this->assertSame(3, $page['next_offset']);
        $this->assertCount(2, $page['events']);
        $this->assertSame('UNMAPPED', $page['events'][1]['external_employee_id']);
        $this->assertSame('fingerprint', $page['events'][1]['method']);
        $push = iterator_to_array($adapter->parseNotification($this->fixture('notification.json')));
        $this->assertEquals($page['events'][0], $push[0]);

        $last = $adapter->attendanceEvents($from, $from->addDay(), 3, 3);
        $this->assertNull($last['next_offset']);
        $this->assertSame('card', $last['events'][0]['method']);
        $this->assertSame('out', $last['events'][0]['direction']);
        $this->assertSame('2026-12-11T11:00:00+00:00', $last['events'][0]['occurred_at']->toAtomString());
    }

    public function test_multipart_parser_decodes_split_notifications_and_skips_images(): void
    {
        $json = $this->fixture('notification.json');
        $payload = "--separator\r\nContent-Type: application/json\r\n\r\n".$json
            ."\r\n--separator\r\nContent-Type: image/jpeg\r\n\r\n"
            ."SYNTHETIC_IMAGE_BYTES\r\n--separator--\r\n";
        $parts = [];
        $decoder = new MultipartDecoder('separator');
        foreach (str_split($payload, 17) as $piece) {
            array_push($parts, ...iterator_to_array($decoder->feed($piece), preserve_keys: false));
        }

        $this->assertCount(2, $parts);
        $this->assertSame('application/json', $parts[0][0]);
        $this->assertJsonStringEqualsJsonString($json, $parts[0][1]);
        $decoded = iterator_to_array($this->adapter()->parseNotification($payload), preserve_keys: false);
        $this->assertCount(1, $decoded);
        $this->assertSame('SAMPLE01', $decoded[0]['external_employee_id']);
        $this->assertArrayNotHasKey('picture', $decoded[0]);
    }

    public function test_administrator_and_disallowed_destination_are_rejected_before_transport(): void
    {
        Http::fake();
        try {
            $this->adapter()->upsertUser('888888', 'Should stay protected', false);
            $this->fail('Protected administrator must not be writable.');
        } catch (DeviceException $exception) {
            $this->assertStringContainsString('administrator', $exception->getMessage());
        }

        try {
            $this->adapter(['198.51.100.0/24'])->userCount();
            $this->fail('A device outside the configured range must be rejected.');
        } catch (DeviceException $exception) {
            $this->assertStringContainsString('outside', $exception->getMessage());
        }

        Http::assertNothingSent();
    }

    public function test_employee_sync_updates_and_verifies_default_access(): void
    {
        $before = $this->employeeAccessResponse('', [['doorNo' => 1, 'planTemplateNo' => '']]);
        $plan = [['doorNo' => 1, 'planTemplateNo' => '4']];
        Http::fakeSequence()->push($before)->push(['UserRightPlanTemplate' => ['enable' => true]])
            ->push(['statusCode' => 1])->push($this->employeeAccessResponse('1', $plan));

        $this->adapter(defaultAccess: ['door' => 1, 'template' => 4])->upsertUser('SAMPLE01', 'Fixture Person', true);

        Http::assertSent(fn (Request $request) => $request->method() === 'PUT'
            && str_contains($request->url(), '/UserInfo/Modify')
            && $request['UserInfo']['doorRight'] === '1' && $request['UserInfo']['RightPlan'] === $plan);
    }

    public function test_employee_sync_preserves_assigned_access(): void
    {
        $existing = $this->employeeAccessResponse('2', [['doorNo' => 2, 'planTemplateNo' => '3']]);
        Http::fakeSequence()->push($existing)->push(['statusCode' => 1])->push($existing);

        $this->adapter(defaultAccess: ['door' => 1, 'template' => 4])->upsertUser('SAMPLE01', 'Fixture Person', true);

        Http::assertSent(fn (Request $request) => $request->method() === 'PUT'
            && ! array_key_exists('doorRight', $request['UserInfo']) && ! array_key_exists('RightPlan', $request['UserInfo']));
    }

    public function test_employee_sync_detects_when_the_terminal_drops_the_policy(): void
    {
        $before = $this->employeeAccessResponse('', []);
        Http::fakeSequence()->push($before)->push(['UserRightPlanTemplate' => ['enable' => true]])
            ->push(['statusCode' => 1])->push($before);

        $this->expectException(DeviceAccessPlanException::class);
        $this->adapter(defaultAccess: ['door' => 1, 'template' => 4])->upsertUser('SAMPLE01', 'Fixture Person', true);
    }

    public function test_card_enrollment_never_transfers_an_existing_assignment(): void
    {
        $writes = 0;
        $cardOwner = 'OTHER01';
        Http::fake(function (Request $request) use (&$writes, &$cardOwner) {
            return match (parse_url($request->url(), PHP_URL_PATH)) {
                '/ISAPI/AccessControl/UserInfo/Search' => Http::response(['UserInfoSearch' => [
                    'totalMatches' => 1,
                    'UserInfo' => [['employeeNo' => 'SAMPLE01', 'name' => 'Fixture Person', 'userType' => 'normal']],
                ]]),
                '/ISAPI/AccessControl/CardInfo/Search' => Http::response(['CardInfoSearch' => [
                    'totalMatches' => $cardOwner === '' ? 0 : 1,
                    'CardInfo' => $cardOwner === '' ? [] : [['employeeNo' => $cardOwner, 'cardNo' => '12345']],
                ]]),
                '/ISAPI/AccessControl/CardInfo/Record' => (function () use ($request, &$writes, &$cardOwner) {
                    $writes++;
                    $cardOwner = $request['CardInfo']['employeeNo'];

                    return Http::response(['statusCode' => 1]);
                })(),
                default => Http::response([], 404),
            };
        });

        $adapter = $this->adapter();
        try {
            $adapter->enrollCard('SAMPLE01', '12345');
            $this->fail('An existing card cannot be transferred.');
        } catch (DeviceException $exception) {
            $this->assertStringContainsString('another employee', $exception->getMessage());
        }
        $this->assertSame(0, $writes);

        $cardOwner = '';
        $adapter->enrollCard('SAMPLE01', '12345');
        $adapter->enrollCard('SAMPLE01', '12345');
        $this->assertSame(1, $writes);
    }

    public function test_remote_fingerprint_capture_is_confirmed_against_the_exact_target_slot(): void
    {
        $template = base64_encode('SYNTHETIC_FIXTURE_VALUE');
        $captured = "<CaptureFingerPrint><fingerData>{$template}</fingerData><fingerNo>3</fingerNo></CaptureFingerPrint>";
        Http::fake(function (Request $request) use ($captured, $template) {
            return match (parse_url($request->url(), PHP_URL_PATH)) {
                '/ISAPI/AccessControl/UserInfo/Search' => Http::response(['UserInfoSearch' => [
                    'totalMatches' => 1,
                    'UserInfo' => [['employeeNo' => 'SAMPLE01', 'userType' => 'normal']],
                ]]),
                '/ISAPI/AccessControl/CaptureFingerPrint' => Http::response($captured, 200, ['Content-Type' => 'application/xml']),
                '/ISAPI/AccessControl/FingerPrint/SetUp' => (function () use ($request, $template) {
                    $this->assertSame('SAMPLE01', $request['FingerPrintCfg']['employeeNo']);
                    $this->assertSame(3, $request['FingerPrintCfg']['fingerPrintID']);
                    $this->assertSame($template, $request['FingerPrintCfg']['fingerData']);

                    return Http::response(['FingerPrintStatus' => ['StatusList' => [['id' => 1, 'cardReaderRecvStatus' => 1]]]]);
                })(),
                '/ISAPI/AccessControl/FingerPrintUpload' => Http::response(['FingerPrintInfo' => [
                    'status' => 'OK',
                    'FingerPrintList' => [[
                        'employeeNo' => $request['FingerPrintCond']['employeeNo'],
                        'fingerPrintID' => $request['FingerPrintCond']['fingerPrintID'],
                        'cardReaderNo' => 1,
                    ]],
                ]]),
                default => Http::response([], 404),
            };
        });

        $this->adapter()->captureFingerprint('SAMPLE01', 3);
        Http::assertSentCount(4);
    }

    public function test_remote_face_capture_uploads_a_part_and_confirms_the_employee_enrollment(): void
    {
        $singlePixelFixture = hex2bin('ffd8ffc0000b080001000101011100ffd9');
        $faceCount = 0;
        Http::fake(function (Request $request) use ($singlePixelFixture, &$faceCount) {
            return match (parse_url($request->url(), PHP_URL_PATH)) {
                '/ISAPI/AccessControl/UserInfo/Search' => Http::response(['UserInfoSearch' => [
                    'totalMatches' => 1,
                    'UserInfo' => [['employeeNo' => 'SAMPLE01', 'userType' => 'normal', 'numOfFace' => $faceCount]],
                ]]),
                '/ISAPI/AccessControl/CaptureFaceData' => Http::response(
                    $singlePixelFixture, 200, ['Content-Type' => 'image/jpeg'],
                ),
                '/ISAPI/Intelligent/FDLib/FDSetUp' => (function () use ($request, $singlePixelFixture, &$faceCount) {
                    $this->assertSame('PUT', $request->method());
                    $this->assertStringContainsString('name="FaceDataRecord"', $request->body());
                    $this->assertStringContainsString('"FPID":"SAMPLE01"', $request->body());
                    $this->assertStringContainsString($singlePixelFixture, $request->body());
                    $faceCount++;

                    return Http::response(['statusCode' => 1]);
                })(),
                default => Http::response([], 404),
            };
        });

        $this->adapter()->captureFace('SAMPLE01');
        $this->assertSame(1, $faceCount);
        Http::assertSentCount(5);
    }

    public function test_card_capture_selects_reader_then_falls_back_when_firmware_disallows_it(): void
    {
        $attempts = [];
        Http::fake(function (Request $request) use (&$attempts) {
            return match (parse_url($request->url(), PHP_URL_PATH)) {
                '/ISAPI/AccessControl/UserInfo/Search' => Http::response(['UserInfoSearch' => [
                    'totalMatches' => 1,
                    'UserInfo' => [['employeeNo' => 'SAMPLE01', 'userType' => 'normal']],
                ]]),
                '/ISAPI/AccessControl/CaptureCardInfo' => (function () use ($request, &$attempts) {
                    parse_str(parse_url($request->url(), PHP_URL_QUERY), $params);
                    $attempts[] = $params['readerID'] ?? null;

                    return isset($params['readerID'])
                        ? Http::response([], 404)
                        : Http::response(['CardInfo' => ['cardNo' => '12345']]);
                })(),
                '/ISAPI/AccessControl/CardInfo/Search' => Http::response(['CardInfoSearch' => [
                    'totalMatches' => 1,
                    'CardInfo' => [['employeeNo' => 'SAMPLE01', 'cardNo' => '12345']],
                ]]),
                default => Http::response([], 404),
            };
        });

        $this->adapter()->captureCard('SAMPLE01');
        $this->assertSame(['1', null], $attempts);
    }

    public function test_attendance_mode_update_checks_capabilities_and_preserves_other_settings(): void
    {
        $mode = 'manual';
        Http::fake(function (Request $request) use (&$mode) {
            if (str_ends_with(parse_url($request->url(), PHP_URL_PATH), '/capabilities')) {
                return Http::response(['AttendanceMode' => ['mode' => ['@opt' => 'manual, manualAndAuto']]]);
            }

            if ($request->method() === 'PUT') {
                $this->assertSame([
                    'mode' => 'manualAndAuto',
                    'attendanceStatusTime' => 45,
                    'reqAttendanceStatus' => true,
                ], $request['AttendanceMode']);
                $mode = $request['AttendanceMode']['mode'];

                return Http::response(['statusCode' => 1]);
            }

            return Http::response(['AttendanceMode' => [
                'mode' => $mode,
                'attendanceStatusTime' => 45,
                'reqAttendanceStatus' => true,
            ]]);
        });

        $adapter = $this->adapter();
        $adapter->setAttendanceMode('manualAndAuto');
        try {
            $adapter->setAttendanceMode('disable');
            $this->fail('A mode omitted from terminal capabilities cannot be selected.');
        } catch (DeviceException $exception) {
            $this->assertStringContainsString('unavailable', $exception->getMessage());
        }

        Http::assertSentCount(5);
    }

    public function test_clock_update_preserves_timezone_and_checks_readback_or_blocks_ntp(): void
    {
        $timestamp = '2026-12-11T08:00:00+07:00';
        $clockMode = 'manual';
        Http::fake(function (Request $request) use (&$timestamp, &$clockMode) {
            $this->assertSame('/ISAPI/System/time', parse_url($request->url(), PHP_URL_PATH));
            if ($request->method() === 'PUT') {
                $document = simplexml_load_string($request->body());
                $this->assertSame('manual', (string) $document->timeMode);
                $this->assertSame('CST-7:00:00', (string) $document->timeZone);
                $timestamp = (string) $document->localTime;
                $this->assertSame('2026-12-11T09:30:00+07:00', $timestamp);

                return Http::response('<ResponseStatus><statusCode>1</statusCode></ResponseStatus>', 200, [
                    'Content-Type' => 'application/xml',
                ]);
            }

            return Http::response(
                '<Time xmlns="http://www.isapi.org/ver20/XMLSchema">'
                .'<timeMode>'.$clockMode.'</timeMode><localTime>'.$timestamp.'</localTime>'
                .'<timeZone>CST-7:00:00</timeZone></Time>',
                200,
                ['Content-Type' => 'application/xml'],
            );
        });

        $adapter = $this->adapter();
        $target = CarbonImmutable::parse('2026-12-11T02:30:00+00:00');
        $adapter->setDeviceTime($target);
        $this->assertTrue($adapter->deviceTime()->equalTo($target));
        $clockMode = 'NTP';
        try {
            $adapter->setDeviceTime($target);
            $this->fail('The adapter must preserve an active NTP configuration.');
        } catch (DeviceException $exception) {
            $this->assertStringContainsString('automatically', $exception->getMessage());
        }

        Http::assertSentCount(5);
    }

    public function test_xml_event_with_namespace_reports_utc_directions_without_media(): void
    {
        $data = <<<'XML'
            <EventNotificationAlert version="2.0" xmlns="http://www.isapi.org/ver20/XMLSchema">
                <dateTime>2026-12-11T20:15:11+07:00</dateTime>
                <eventType>AccessControllerEvent</eventType>
                <AccessControllerEvent>
                    <majorEventType>0x5</majorEventType>
                    <subEventType>0x26</subEventType>
                    <employeeNoString>UNMAPPED</employeeNoString>
                    <attendanceStatus>checkOut</attendanceStatus>
                    <serialNo>112</serialNo>
                    <cardNo>SYNTHETIC_ID_TO_DISCARD</cardNo>
                    <pictureURL>http://example.invalid/discard.jpg</pictureURL>
                </AccessControllerEvent>
            </EventNotificationAlert>
            XML;
        $adapter = $this->adapter();
        $events = iterator_to_array($adapter->parseNotification($data));

        $this->assertCount(1, $events);
        $this->assertSame('2026-12-11T13:15:11+00:00', $events[0]['occurred_at']->toAtomString());
        $this->assertSame('out', $events[0]['direction']);
        $this->assertSame('fingerprint', $events[0]['method']);
        $this->assertSame('112', $events[0]['vendor_event_id']);
        $this->assertStringNotContainsString('SYNTHETIC_ID_TO_DISCARD', json_encode($events));
        $this->assertStringNotContainsString('example.invalid', json_encode($events));
    }

    public function test_notification_self_test_retries_with_the_existing_host_settings_on_http_400(): void
    {
        Http::fake(function (Request $request) {
            $path = parse_url($request->url(), PHP_URL_PATH);
            if ($request->method() === 'GET') {
                $this->assertSame('/ISAPI/Event/notification/httpHosts/1', $path);

                return Http::response(
                    '<HttpHostNotification version="2.0" xmlns="http://www.hikvision.com/ver20/XMLSchema">'
                    .'<id>1</id><url>/test-attendance</url><protocolType>HTTP</protocolType>'
                    .'<addressingFormatType>ipaddress</addressingFormatType><ipAddress>192.0.2.10</ipAddress>'
                    .'<portNo>8080</portNo><httpAuthenticationMethod>none</httpAuthenticationMethod>'
                    .'</HttpHostNotification>',
                );
            }

            $this->assertSame('POST', $request->method());
            $this->assertSame('/ISAPI/Event/notification/httpHosts/1/test', $path);
            if ($request->body() === '') {
                return Http::response('<ResponseStatus><statusCode>5</statusCode></ResponseStatus>', 400);
            }

            $document = simplexml_load_string($request->body());
            $this->assertSame('HttpHostNotificationList', $document->getName());
            $this->assertSame('http://www.hikvision.com/ver20/XMLSchema', $document->getDocNamespaces()['']);
            $this->assertSame('1', (string) $document->HttpHostNotification->id);
            $this->assertSame('/test-attendance', (string) $document->HttpHostNotification->url);
            $this->assertSame('192.0.2.10', (string) $document->HttpHostNotification->ipAddress);
            $this->assertSame('8080', (string) $document->HttpHostNotification->portNo);

            return Http::response('<HttpHostTestResult><errorDescription>ok</errorDescription></HttpHostTestResult>');
        });

        $this->adapter()->testNotificationHost(1);
        Http::assertSentCount(3);
    }

    public function test_notification_self_test_accepts_firmware_that_requires_a_single_host_document(): void
    {
        $host = '<HttpHostNotification><id>1</id><url>/test-attendance</url>'
            .'<httpAuthenticationMethod>none</httpAuthenticationMethod></HttpHostNotification>';
        Http::fake(function (Request $request) use ($host) {
            if ($request->method() === 'GET') {
                return Http::response($host);
            }
            if ($request->body() === '' || str_contains($request->body(), '<HttpHostNotificationList')) {
                return Http::response('<ResponseStatus><statusCode>5</statusCode></ResponseStatus>', 400);
            }

            $document = simplexml_load_string($request->body());
            $this->assertSame('HttpHostNotification', $document->getName());
            $this->assertSame('/test-attendance', (string) $document->url);

            return Http::response('<HttpHostTestResult><errorDescription>OK</errorDescription></HttpHostTestResult>');
        });

        $this->adapter()->testNotificationHost(1);
        Http::assertSentCount(4);
    }

    public function test_hardware_probe_cleans_up_its_test_user_after_a_failed_operation(): void
    {
        $employee = null;
        $deleted = false;
        Http::fake(function (Request $request) use (&$employee, &$deleted) {
            $path = parse_url($request->url(), PHP_URL_PATH);
            if (str_ends_with($path, '/UserInfo/Search')) {
                return Http::response(['UserInfoSearch' => [
                    'totalMatches' => $employee === null ? 0 : 1,
                    'UserInfo' => $employee === null ? [] : [$employee],
                ]]);
            }

            if (str_ends_with($path, '/UserInfo/Record')) {
                $employee = $request['UserInfo'];

                return Http::response(['statusCode' => 1]);
            }

            $this->assertSame('/ISAPI/AccessControl/UserInfoDetail/Delete', $path);
            $this->assertSame('PUT', $request->method());
            $this->assertSame('byEmployeeNo', $request['UserInfoDetail']['mode']);
            $this->assertSame([['employeeNo' => $employee['employeeNo']]], $request['UserInfoDetail']['EmployeeNoList']);
            $employee = null;
            $deleted = true;

            return Http::response(['statusCode' => 1]);
        });

        try {
            $this->adapter()->withTestEmployee('FIXTURE', function (string $identity) {
                $this->assertMatchesRegularExpression('/^FIXTURE\d{6}$/D', $identity);

                throw new DeviceException('Fixture operation failed.');
            });
            $this->fail('The failed test operation must surface after cleanup.');
        } catch (DeviceException $exception) {
            $this->assertSame('Fixture operation failed.', $exception->getMessage());
        }

        $this->assertNull($employee);
        $this->assertTrue($deleted);
    }

    private function fixture(string $name): string
    {
        return file_get_contents(base_path('tests/Fixtures/Hr/Hikvision/'.$name));
    }

    private function employeeAccessResponse(string $doors, array $plans): array
    {
        return ['UserInfoSearch' => ['totalMatches' => 1, 'UserInfo' => [[
            'employeeNo' => 'SAMPLE01', 'name' => 'Fixture Person', 'userType' => 'normal',
            'doorRight' => $doors, 'RightPlan' => $plans,
        ]]]];
    }

    private function adapter(array $networks = ['192.0.2.4'], ?array $defaultAccess = null): HikvisionDeviceAdapter
    {
        return new HikvisionDeviceAdapter(
            new DigestTransport('http', '192.0.2.4', 80, 'mock-device', 'mock-secret', $networks),
            new DateTimeZone('Asia/Bangkok'),
            $defaultAccess,
        );
    }
}
