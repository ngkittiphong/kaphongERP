<?php

use App\Models\Branch;
use App\Models\Company;
use App\Models\Hr\AttendanceEvent;
use App\Models\Hr\Device;
use App\Services\Hr\AttendancePuller;
use App\Services\Hr\Devices\DeviceAdapterFactory;
use App\Services\Hr\Devices\DeviceException;
use App\Services\Hr\NotificationConfiguration;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require __DIR__.'/../../../vendor/autoload.php';

$app = require __DIR__.'/../../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$database = realpath((string) config('database.connections.sqlite.database'));
$temporaryDirectory = realpath(sys_get_temp_dir());
$host = env('HIKVISION_TEST_HOST');
$port = (int) env('HIKVISION_TEST_PORT');
$phase = $argv[2] ?? '';

if (($argv[1] ?? '') !== '--physical' || ! env('HIKVISION_TEST_ENABLED') || $host !== '192.168.1.166' ||
    $port !== 80 || ! app()->environment('testing') || config('database.default') !== 'sqlite' ||
    $database === false || $temporaryDirectory === false ||
    ! str_starts_with(strtolower($database), strtolower($temporaryDirectory.DIRECTORY_SEPARATOR)) ||
    basename($database) !== 'hr-hikvision-push.sqlite' || ! in_array($phase, ['prepare', 'verify', 'restore', 'replay', 'listen'], true)) {
    fwrite(STDERR, "Use the opt-in physical flag, configured development terminal and disposable SQLite fixture.\n");
    exit(2);
}

$settings = app(NotificationConfiguration::class);

if ($phase === 'prepare') {
    $app->make(Kernel::class)->call('migrate', ['--force' => true]);
    if (Device::query()->exists()) {
        fwrite(STDERR, "Use an empty fixture database.\n");
        exit(2);
    }

    $company = Company::query()->create([
        'company_name_en' => 'Physical push verification', 'company_name_th' => 'Physical push verification', 'tax_no' => 'fixture',
    ]);
    DB::table('branch_statuses')->insert(['id' => 1, 'name' => 'Active', 'sign' => 'ACT', 'color' => 'green']);
    $branch = Branch::withoutEvents(fn () => Branch::query()->create([
        'company_id' => $company->id, 'branch_code' => 'PUSH-TEST', 'branch_status_id' => 1,
    ]));
    Device::query()->create([
        'company_id' => $company->id, 'branch_id' => $branch->id, 'name' => 'Development terminal',
        'host' => $host, 'port' => $port, 'scheme' => env('HIKVISION_TEST_PROTOCOL'),
        'username' => env('HIKVISION_TEST_USERNAME'), 'password' => env('HIKVISION_TEST_PASSWORD'),
        'timezone' => 'Asia/Bangkok',
    ]);
    echo "Isolated push fixture prepared.\n";
    exit(0);
}

$device = Device::query()->sole();

if ($phase === 'replay') {
    $puller = app(AttendancePuller::class);
    $until = CarbonImmutable::now('UTC');
    $from = $until->subHours(8);
    $cursor = $from->format('Y-m-d H:i:s');
    $device->update(['attendance_cursor_at' => $cursor]);
    $networks = config('hr.device_networks');

    config(['hr.device_networks' => []]);
    try {
        $puller->run($device);
        throw new RuntimeException('Expected temporary loss of access to the device.');
    } catch (DeviceException) {
        $device->refresh();
        if ($device->getRawOriginal('attendance_cursor_at') !== $cursor || $device->last_sync_status !== 'failed') {
            throw new RuntimeException('The failed poll changed its cursor.');
        }
        echo "Interrupted poll retained its cursor.\n";
    } finally {
        config(['hr.device_networks' => $networks]);
    }

    $recovery = $puller->run($device);
    $repeat = $puller->run($device, null, $from->subMinutes(config('hr.sync_overlap_minutes')), $until);
    printf("Physical recovery counts: accepted %d, added %d. Replay counts: accepted %d, added %d.\n",
        $recovery['received'] ?? 0, $recovery['inserted'] ?? 0, $repeat['received'] ?? 0, $repeat['inserted'] ?? 0);
    if ($recovery === null || $repeat === null || $recovery['inserted'] === 0 ||
        $repeat['received'] === 0 || $repeat['inserted'] !== 0) {
        fwrite(STDERR, "Expected actual historical attendance to be recovered once.\n");
        exit(1);
    }

    printf("Physical recovery added %d events. The same recorded interval returned %d and added 0 on replay.\n",
        $recovery['inserted'], $repeat['received']);
    exit(0);
}

if ($phase === 'restore') {
    if ($device->notification_slot !== null) {
        $settings->restore($device);
        echo "Original notification configuration restored.\n";
    }

    exit(0);
}

$token = Str::random(48);
$device->update(['push_token_hash' => hash('sha256', $token)]);
$failure = false;
$slot = 1;

try {
    $settings->configure($device, $slot, $token);
    echo "Physical terminal accepted the local notification destination.\n";
    if ($phase === 'listen') {
        echo "Local listener is ready for a successful terminal attendance scan.\n";
        $deadline = time() + 120;
        do {
            sleep(1);
            $count = AttendanceEvent::query()->where('source', 'push')->count();
        } while ($count === 0 && time() < $deadline);
        if ($count === 0) {
            throw new RuntimeException('physical_push_event_not_received');
        }
        printf("Physical attendance events received: %d.\n", $count);
    } else {
        app(DeviceAdapterFactory::class)->for($device)->testNotificationHost($slot);
        echo "Terminal notification self-test reported success.\n";
    }
} catch (Throwable $exception) {
    $failure = true;
    $message = $exception->getMessage();
    if (! preg_match('/\A(?:push_[a-z_]+|The device [a-zA-Z0-9 ._-]+)\z/D', $message)) {
        $message = 'terminal or listener rejected the configuration or self-test';
    }
    echo "Physical notification probe failed ($message).\n";
} finally {
    $device->refresh();
    if ($device->notification_slot !== null) {
        try {
            $settings->restore($device);
            echo "Original notification configuration restored.\n";
        } catch (Throwable) {
            $failure = true;
            fwrite(STDERR, "Terminal rollback failed. Retain the fixture and rerun the restore phase.\n");
        }
    }
}

exit($failure ? 1 : 0);
