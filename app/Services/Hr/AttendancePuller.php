<?php

namespace App\Services\Hr;

use App\Models\Hr\Device;
use App\Models\User;
use App\Services\Hr\Devices\DeviceAdapterFactory;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Throwable;

class AttendancePuller
{
    public function __construct(
        private readonly DeviceAdapterFactory $devices,
        private readonly AttendanceIngestor $ingestor,
        private readonly DeviceActivity $activity,
    ) {}

    /** @return array{received:int,inserted:int}|null Null means another pull owns this device. */
    public function run(Device $device, ?User $actor = null, ?CarbonImmutable $from = null, ?CarbonImmutable $to = null): ?array
    {
        return Cache::lock('hr:device:pull:'.$device->id, 600)->get(
            fn () => $this->pull($device->fresh(), $actor, $from, $to)
        ) ?: null;
    }

    private function pull(?Device $device, ?User $actor, ?CarbonImmutable $from, ?CarbonImmutable $to): array
    {
        if ($device === null || ! $device->active) {
            throw new RuntimeException('device_inactive');
        }

        $historical = $from !== null;
        $savedCursor = $device->getRawOriginal('attendance_cursor_at');
        $to ??= CarbonImmutable::now('UTC');
        $from ??= $savedCursor === null ? $to->subDays(config('hr.sync_initial_days')) :
            CarbonImmutable::parse($savedCursor, 'UTC')->subMinutes(config('hr.sync_overlap_minutes'));

        $run = $this->activity->start($device, $historical ? 'reconcile' : 'pull', $actor);
        $totals = ['received' => 0, 'inserted' => 0];

        try {
            $adapter = $this->devices->for($device);
            $deadline = microtime(true) + 540;
            do {
                $until = $from->addDays(config('hr.sync_window_days'))->min($to);
                $offset = 0;

                do {
                    $page = $adapter->attendanceEvents($from, $until, $offset, 30);
                    $batch = $this->ingestor->ingest($device, $page['events'], 'pull');
                    $totals['received'] += $batch['received'];
                    $totals['inserted'] += $batch['inserted'];

                    $next = $page['next_offset'];
                    if ($next !== null && ($next <= $offset || microtime(true) > $deadline)) {
                        throw new RuntimeException('pull_pagination_interrupted');
                    }
                    $offset = $next;
                } while ($offset !== null);

                $this->activity->seen($device);

                if (! $historical) {
                    $cursor = $until->utc()->format('Y-m-d H:i:s');
                    Device::query()->whereKey($device->id)
                        ->where(fn ($query) => $query->whereNull('attendance_cursor_at')->orWhere('attendance_cursor_at', '<', $cursor))
                        ->update(['attendance_cursor_at' => $cursor]);
                }

                $from = $until;
            } while ($from->lt($to) && microtime(true) < $deadline);

            if ($historical && $from->lt($to)) {
                throw new RuntimeException('pull_history_interrupted');
            }

            $this->activity->finish($run, $totals['received'], $totals['inserted']);
            $this->activity->recordSync($device, true);

            return $totals;
        } catch (Throwable $exception) {
            $this->activity->finish($run, $totals['received'], $totals['inserted'], 'pull_failed');
            $this->activity->recordSync($device, false);

            throw $exception;
        }
    }
}
