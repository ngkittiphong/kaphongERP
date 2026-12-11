<?php

namespace App\Http\Controllers\Hr;

use App\Models\Hr\Device;
use App\Services\Hr\AttendanceIngestor;
use App\Services\Hr\DeviceActivity;
use App\Services\Hr\Devices\DeviceAdapterFactory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\IpUtils;
use Throwable;

class AttendancePushController
{
    public function __invoke(
        Request $request,
        int $device,
        DeviceAdapterFactory $adapters,
        AttendanceIngestor $ingestor,
        DeviceActivity $activity,
        ?string $key = null,
    ): JsonResponse {
        $trustedNetworks = config('hr.push_networks');
        abort_unless(IpUtils::checkIp($request->ip() ?? '', $trustedNetworks), 403);

        $record = Device::query()->operational()->findOrFail($device);
        $token = $request->bearerToken();

        if ($token === null && $request->getUser() === 'hikvision') {
            $token = $request->getPassword();
        }
        if ($token === null && config('hr.allow_push_url_token')) {
            $token = $key;
        }

        if ($record->push_token_hash === null || $token === null || strlen($token) !== 48 ||
            ! hash_equals($record->push_token_hash, hash('sha256', $token))) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }

        $max = config('hr.push_max_bytes');
        $body = $request->getContent();
        if ((int) $request->header('Content-Length', '0') > $max || strlen($body) > $max) {
            return response()->json(['message' => 'Payload too large'], 413);
        }

        $type = strtolower((string) $request->header('Content-Type'));
        if ($body === '' && str_starts_with($type, 'multipart/form-data')) {
            $body = $this->multipartBody($request, $max);
        }

        if ($body === '') {
            return response()->json(['message' => 'Missing event payload'], 422);
        }

        try {
            $events = $adapters->for($record)->parseNotification($body);
        } catch (Throwable) {
            return response()->json(['message' => 'Invalid event payload'], 422);
        }

        try {
            $result = $ingestor->ingest($record, $events, 'push');
            $activity->seen($record);
        } catch (Throwable) {
            return response()->json(['message' => 'Event storage unavailable'], 503);
        }

        return response()->json($result);
    }

    private function multipartBody(Request $request, int $max): string
    {
        $fields = ['event_log', 'event', 'event_type', 'accesscontrollerevent', 'eventnotificationalert'];
        foreach (array_replace($request->request->all(), $request->allFiles()) as $name => $part) {
            if (! in_array(strtolower($name), $fields, true)) {
                continue;
            }

            if ($part instanceof UploadedFile && $part->isValid() && $part->getSize() <= $max) {
                return (string) $part->get();
            }
            if (is_string($part) && strlen($part) <= $max) {
                return $part;
            }
        }

        return '';
    }
}
