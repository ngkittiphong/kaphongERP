<?php

namespace App\Services\Hr\Devices;

use App\Models\Hr\Device;
use DateTimeZone;

class DeviceAdapterFactory
{
    public function for(Device $device): DeviceAdapter
    {
        return match ([$device->manufacturer, $device->transport ?? 'isapi']) {
            ['hikvision', 'isapi'] => $this->directIsapi($device),
            default => throw new DeviceException('The configured device transport is unavailable.'),
        };
    }

    private function directIsapi(Device $device): DeviceAdapter
    {
        return new HikvisionDeviceAdapter(
            new DigestTransport(
                $device->scheme, $device->host, (int) $device->port,
                (string) $device->username, (string) $device->password,
                config('hr.device_networks', []),
            ),
            new DateTimeZone($device->timezone ?: 'Asia/Bangkok'),
            $device->default_access_plan,
        );
    }
}
