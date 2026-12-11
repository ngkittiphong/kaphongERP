<?php

namespace App\Console\Commands\Hr;

use App\Models\Hr\Device;
use App\Services\Hr\AttendanceIngestor;
use App\Services\Hr\DeviceActivity;
use App\Services\Hr\Devices\DeviceAdapterFactory;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Throwable;

class StreamAttendance extends Command
{
    protected $signature = 'hr:attendance:stream {device : ERP device ID} {--once : Stop after a 25 second subscription}';

    protected $description = 'Listen to normalized Hikvision attendance events with automatic reconnect';

    public function handle(DeviceAdapterFactory $adapters, AttendanceIngestor $ingestor, DeviceActivity $activity): int
    {
        $id = $this->argument('device');
        if (! ctype_digit($id) || (int) $id < 1) {
            $this->error('Enter a valid ERP device ID.');

            return self::INVALID;
        }

        $once = $this->option('once');

        do {
            $device = Device::query()->operational()->find((int) $id);
            if ($device === null) {
                $this->error('The requested device is missing or disabled.');

                return self::FAILURE;
            }

            $lock = Cache::lock('hr:device:stream:'.$device->id, 90);
            if (! $lock->get()) {
                $this->error('A listener already owns this device.');

                return self::FAILURE;
            }

            $received = $inserted = 0;
            $failed = false;
            $run = $activity->start($device, 'stream');

            try {
                $adapter = $adapters->for($device);
                foreach ($adapter->streamNotifications(25) as $event) {
                    $result = $ingestor->ingest($device, [$event], 'stream');
                    $received += $result['received'];
                    $inserted += $result['inserted'];
                    $activity->seen($device);
                }
                $activity->seen($device);
                $activity->finish($run, $received, $inserted);
                $this->info("$received accepted, $inserted added.");
            } catch (Throwable) {
                $failed = true;
                $activity->finish($run, $received, $inserted, 'stream_failed');
                $this->warn('Stream interrupted. Incremental pull can recover missed events.');
            } finally {
                $lock->release();
            }

            if (! $once && $failed) {
                sleep(5);
            }
        } while (! $once);

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
