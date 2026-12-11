<?php

namespace App\Services\Hr\Devices;

use App\Models\Hr\Device;
use DateTimeZone;

class DeviceAdapterFactory
{
    public function for(Device $device): DeviceAdapter
    {
        if ($device->manufacturer !== 'hikvision') {
            throw new DeviceException('The configured device manufacturer is unavailable.');
        }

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
