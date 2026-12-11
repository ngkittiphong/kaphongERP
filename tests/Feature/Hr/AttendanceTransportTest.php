<?php

namespace Tests\Feature\Hr;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Hr\AttendanceEvent;
use App\Models\Hr\Device;
use App\Services\Hr\AttendancePuller;
use App\Services\Hr\Devices\DeviceAdapter;
use App\Services\Hr\Devices\DeviceAdapterFactory;
use App\Services\Hr\NotificationConfiguration;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class AttendanceTransportTest extends TestCase
{
    use RefreshDatabase;

    private Device $device;

    protected function setUp(): void
    {
        parent::setUp();

        $company = Company::query()->create(['company_name_en' => 'Probe Company', 'company_name_th' => 'Probe Company', 'tax_no' => '2']);
        DB::table('branch_statuses')->insert(['id' => 1, 'name' => 'Active', 'sign' => 'ACT', 'color' => 'green']);
        $branch = Branch::withoutEvents(fn () => Branch::query()->create([
            'company_id' => $company->id, 'branch_code' => 'BR-TEST', 'branch_status_id' => 1,
        ]));
        $this->device = Device::query()->create([
            'company_id' => $company->id, 'branch_id' => $branch->id,
            'name' => 'Clock', 'host' => '192.0.2.10', 'port' => 80, 'scheme' => 'http',
            'username' => 'demo', 'password' => 'isolated-test', 'timezone' => 'Asia/Bangkok',
        ]);
    }

    public function test_failed_incremental_page_is_replayed_without_duplicate_records(): void
    {
        $adapter = $this->fakeAdapter();
        $adapter->shouldReceive('attendanceEvents')->with(Mockery::any(), Mockery::any(), 0, 30)
            ->twice()->andReturn(['events' => [$this->event('2026-12-11T01:00:00Z')], 'next_offset' => 1]);
        $adapter->shouldReceive('attendanceEvents')->with(Mockery::any(), Mockery::any(), 1, 30)->once()
            ->andThrow(new RuntimeException('simulated disconnect'));
        $adapter->shouldReceive('attendanceEvents')->with(Mockery::any(), Mockery::any(), 1, 30)->once()
            ->andReturn(['events' => [$this->event('2026-12-11T09:30:00Z')], 'next_offset' => null]);

        $this->travelTo(CarbonImmutable::parse('2026-12-11T13:30:00Z'));
        $puller = app(AttendancePuller::class);
        try {
            $puller->run($this->device);
            $this->fail('The first pull should stop on the interrupted page.');
        } catch (RuntimeException $exception) {
            $this->assertSame('simulated disconnect', $exception->getMessage());
        }

        $this->assertNull($this->device->fresh()->attendance_cursor_at);
        $this->assertSame('failed', $this->device->fresh()->last_sync_status);
        $this->assertDatabaseCount('hr_attendance_events', 1);
        $this->assertSame(['received' => 2, 'inserted' => 1], $puller->run($this->device));
        $this->assertDatabaseCount('hr_attendance_events', 2);
        $this->assertSame('2026-12-11 13:30:00', $this->device->fresh()->getRawOriginal('attendance_cursor_at'));
    }

    public function test_push_requires_a_trusted_source_and_correct_token_and_deduplicates_retries(): void
    {
        config(['hr.push_networks' => ['192.0.2.10'], 'hr.allow_push_url_token' => true]);
        $token = 't'.str_repeat('a', 47);
        $this->device->update(['push_token_hash' => hash('sha256', $token)]);
        $adapter = $this->fakeAdapter();
        $adapter->shouldReceive('parseNotification')->twice()->andReturn([$this->event('2026-12-11T01:00:00Z')]);
        $url = route('hr.device-events.push', $this->device);
        $body = ['eventType' => 'AccessControllerEvent'];

        $this->withToken($token)->postJson($url, $body)->assertForbidden();
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10'])->withToken('invalid')
            ->postJson($url, $body)->assertUnauthorized();
        $this->withToken($token)->postJson($url, $body)->assertOk()
            ->assertExactJson(['received' => 1, 'inserted' => 1]);
        $this->flushHeaders()->postJson(route('hr.device-events.push', [$this->device, $token]), $body)->assertOk()
            ->assertExactJson(['received' => 1, 'inserted' => 0]);

        $this->assertSame('push', AttendanceEvent::query()->sole()->source);
    }

    public function test_notification_backup_is_encrypted_before_the_first_device_write_and_restored(): void
    {
        config([
            'hr.push_networks' => ['192.0.2.10'], 'hr.allow_push_url_token' => true,
            'hr.push_listen_address' => '192.168.1.50', 'hr.push_listen_port' => 443, 'hr.push_listen_scheme' => 'https',
        ]);
        $token = str_repeat('A', 48);
        $this->device->update(['push_token_hash' => hash('sha256', $token)]);
        $original = '<HttpHostNotification><id>1</id><url/><protocolType>HTTP</protocolType><ipAddress>0.0.0.0</ipAddress><portNo>80</portNo><httpAuthenticationMethod>none</httpAuthenticationMethod></HttpHostNotification>';
        $current = $original;
        $adapter = $this->fakeAdapter();
        $adapter->shouldReceive('notificationHost')->with(2)->once()
            ->andReturn('<HttpHostNotification><id>2</id><url/><ipAddress>0.0.0.0</ipAddress></HttpHostNotification>');
        $adapter->shouldReceive('notificationHost')->with(1)->times(4)->andReturnUsing(function () use (&$current) {
            return $current;
        });
        $adapter->shouldReceive('setNotificationHost')->twice()->andReturnUsing(function (int $slot, string $xml) use (&$current, $original) {
            $this->assertSame($original, $this->device->fresh()->notification_backup);
            $this->assertNotSame($original, $this->device->fresh()->getRawOriginal('notification_backup'));
            $current = $xml;
        });

        $settings = app(NotificationConfiguration::class);
        $settings->configure($this->device, 1, $token);
        $this->assertStringContainsString('192.168.1.50', $current);
        $this->assertSame(1, $this->device->fresh()->notification_slot);
        $settings->restore($this->device);
        $this->assertSame($original, $current);
        $this->assertNull($this->device->fresh()->notification_backup);
    }

    public function test_managed_notification_does_not_change_a_device_with_another_active_destination(): void
    {
        config([
            'hr.push_networks' => ['192.0.2.10'], 'hr.allow_push_url_token' => true,
            'hr.push_listen_address' => '192.168.1.50', 'hr.push_listen_port' => 443, 'hr.push_listen_scheme' => 'https',
        ]);
        $token = str_repeat('N', 48);
        $this->device->update(['push_token_hash' => hash('sha256', $token)]);
        $this->fakeAdapter()->shouldReceive('notificationHost')->with(2)->once()
            ->andReturn('<HttpHostNotification><id>2</id><url>/other</url><ipAddress>192.168.1.71</ipAddress></HttpHostNotification>');

        $this->expectExceptionMessage('push_other_slot_in_use');
        app(NotificationConfiguration::class)->configure($this->device, 1, $token);
    }

    public function test_multipart_notification_reads_the_event_part_and_ignores_the_photo(): void
    {
        config(['hr.push_networks' => ['192.0.2.10']]);
        $token = str_repeat('Z', 48);
        $this->device->update(['push_token_hash' => hash('sha256', $token)]);
        $body = '{"eventType":"AccessControllerEvent"}';
        $this->fakeAdapter()->shouldReceive('parseNotification')->once()->with($body)
            ->andReturn([$this->event('2026-12-11T01:00:00Z')]);

        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10'])->withToken($token)
            ->post(route('hr.device-events.push', $this->device), [
                'Event_Type' => UploadedFile::fake()->createWithContent('event.json', $body),
                'capture' => UploadedFile::fake()->createWithContent('capture.jpg', 'test media is discarded'),
            ], ['Content-Type' => 'multipart/form-data'])
            ->assertOk()->assertExactJson(['received' => 1, 'inserted' => 1]);
    }

    private function fakeAdapter(): DeviceAdapter
    {
        $adapter = Mockery::mock(DeviceAdapter::class);
        $this->mock(DeviceAdapterFactory::class)->shouldReceive('for')->andReturn($adapter);

        return $adapter;
    }

    private function event(string $instant): array
    {
        return [
            'external_employee_id' => 'test-person',
            'occurred_at' => CarbonImmutable::parse($instant),
            'direction' => 'in',
            'method' => 'card',
        ];
    }
}
