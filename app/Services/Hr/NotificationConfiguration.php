<?php

namespace App\Services\Hr;

use App\Models\Hr\Device;
use App\Services\Hr\Devices\DeviceAdapter;
use App\Services\Hr\Devices\DeviceAdapterFactory;
use App\Services\Hr\Devices\DeviceException;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use SimpleXMLElement;
use Symfony\Component\HttpFoundation\IpUtils;

class NotificationConfiguration
{
    private const PRIVATE_ADDRESSES = ['10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', 'fc00::/7'];

    public function __construct(private readonly DeviceAdapterFactory $adapters) {}

    public function configure(Device $device, int $slot, string $token): void
    {
        if ($slot !== 1) {
            throw new RuntimeException('push_slot_unsupported');
        }

        $target = config('hr.push_listen_address');
        $port = (int) config('hr.push_listen_port');
        $protocol = strtoupper((string) config('hr.push_listen_scheme'));

        if (! config('hr.allow_push_url_token') || config('hr.push_networks') === [] ||
            ! is_string($target) || ! IpUtils::checkIp($target, self::PRIVATE_ADDRESSES) ||
            $port < 1 || $port > 65535 || ! in_array($protocol, ['HTTP', 'HTTPS'], true)) {
            throw new RuntimeException('push_listener_not_configured');
        }

        $this->exclusive($device, function (Device $record) use ($slot, $token, $target, $port, $protocol) {
            if ($record->push_token_hash === null || ! hash_equals($record->push_token_hash, hash('sha256', $token))) {
                throw new RuntimeException('push_token_invalid');
            }

            $path = route('hr.device-events.push', ['device' => $record->id, 'key' => $token], absolute: false);
            $adapter = $this->adapters->for($record);
            $this->requireUnusedSecondarySlot($adapter);
            $current = $adapter->notificationHost($slot);
            $config = $this->xml($current);
            if ($record->notification_backup === null) {
                if (! $this->unused($config)) {
                    throw new RuntimeException('push_slot_in_use');
                }

                $record->update([
                    'notification_backup' => $current,
                    'notification_slot' => $slot,
                    'notification_target_hash' => $this->digest($path, $target, $port, $protocol),
                ]);
            } elseif ($record->notification_slot !== $slot ||
                ! hash_equals($record->notification_target_hash, $this->digest($path, $target, $port, $protocol))) {
                throw new RuntimeException('push_slot_already_managed');
            }

            if ($this->owns($record, $config)) {
                return;
            }
            if (! $this->unused($config)) {
                throw new RuntimeException('push_slot_changed');
            }

            $config->url = $path;
            $config->protocolType = $protocol;
            $config->parameterFormatType = 'JSON';
            $config->addressingFormatType = 'ipaddress';
            if (str_contains($target, ':')) {
                $config->ipv6Address = $target;
            } else {
                $config->ipAddress = $target;
            }
            $config->portNo = $port;
            $config->httpAuthenticationMethod = 'none';
            $this->sanitizeUnusedAuth($config);
            $adapter->setNotificationHost($slot, $config->asXML());
            if (! $this->owns($record, $this->xml($adapter->notificationHost($slot)))) {
                throw new RuntimeException('push_settings_unconfirmed');
            }
        });
    }

    public function restore(Device $device): void
    {
        $this->exclusive($device, function (Device $record) {
            if ($record->notification_backup === null) {
                throw new RuntimeException('push_backup_missing');
            }
            $slot = $record->notification_slot;
            $adapter = $this->adapters->for($record);
            $current = $this->xml($adapter->notificationHost($slot));
            $original = $this->xml($record->notification_backup);

            if (! $this->unused($current) && ! $this->owns($record, $current)) {
                throw new RuntimeException('push_slot_changed');
            }

            if (! $this->sameSettings($current, $original)) {
                $adapter->setNotificationHost($slot, $record->notification_backup);
                if (! $this->sameSettings($this->xml($adapter->notificationHost($slot)), $original)) {
                    throw new RuntimeException('push_rollback_unconfirmed');
                }
            }

            $record->update([
                'notification_backup' => null,
                'notification_slot' => null,
                'notification_target_hash' => null,
            ]);
        });
    }

    private function exclusive(Device $device, callable $operation): void
    {
        Cache::lock('hr:push-config:'.$device->id, 60)->block(3, function () use ($device, $operation) {
            $current = Device::query()->where('active', true)->findOrFail($device->id);
            $operation($current);
        });
    }

    private function requireUnusedSecondarySlot(DeviceAdapter $adapter): void
    {
        try {
            $secondary = $adapter->notificationHost(2);
        } catch (DeviceException $exception) {
            if (! in_array($exception->getCode(), [404, 405], true)) {
                throw $exception;
            }

            return;
        }

        if (! $this->unused($this->xml($secondary))) {
            throw new RuntimeException('push_other_slot_in_use');
        }
    }

    private function xml(string $input): SimpleXMLElement
    {
        $xml = simplexml_load_string($input, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        if ($xml === false || $xml->getName() !== 'HttpHostNotification') {
            throw new RuntimeException('push_settings_format_invalid');
        }

        return $xml;
    }

    private function unused(SimpleXMLElement $xml): bool
    {
        return trim((string) $xml->url) === '' && trim((string) $xml->hostName) === ''
            && in_array((string) $xml->ipAddress, ['', '0.0.0.0'], true)
            && in_array((string) $xml->ipv6Address, ['', '::'], true);
    }

    private function owns(Device $device, SimpleXMLElement $xml): bool
    {
        $address = (string) $xml->ipAddress;
        if (in_array($address, ['', '0.0.0.0'], true)) {
            $address = (string) $xml->ipv6Address;
        }

        return hash_equals($device->notification_target_hash, $this->digest(
            (string) $xml->url, $address, (int) $xml->portNo, strtoupper((string) $xml->protocolType)
        ));
    }

    private function digest(string $path, string $target, int $port, string $protocol): string
    {
        return hash('sha256', json_encode([$path, $target, $port, $protocol], JSON_THROW_ON_ERROR));
    }

    private function sameSettings(SimpleXMLElement $current, SimpleXMLElement $original): bool
    {
        foreach (['url', 'protocolType', 'parameterFormatType', 'addressingFormatType', 'hostName', 'ipAddress',
            'ipv6Address', 'portNo', 'userName', 'httpAuthenticationMethod'] as $field) {
            if ((string) $current->$field !== (string) $original->$field) {
                return false;
            }
        }

        return true;
    }

    private function sanitizeUnusedAuth(SimpleXMLElement $xml): void
    {
        if (isset($xml->userName)) {
            $xml->userName = '';
        }
        if (isset($xml->password)) {
            unset($xml->password);
        }
    }
}
