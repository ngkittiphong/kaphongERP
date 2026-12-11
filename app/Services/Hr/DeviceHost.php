<?php

namespace App\Services\Hr;

use Illuminate\Support\Str;

class DeviceHost
{
    public static function normalize(string $value): ?string
    {
        $host = Str::lower(trim($value));

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return inet_ntop(inet_pton($host));
        }

        if (str_ends_with($host, '.')) {
            $host = substr($host, 0, -1);
        }

        if (filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) &&
            strlen($host) <= 253 && preg_match('/[a-z]/', $host) &&
            ! preg_match('/^0x[0-9a-f]+$/i', $host)) {
            return $host;
        }

        return null;
    }
}
