<?php

namespace App\Services\Hr\Devices;

use App\Services\Hr\DeviceHost;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpFoundation\IpUtils;
use Throwable;

final class DigestTransport
{
    private const MAX_BODY = 4_194_304;

    public function __construct(
        private readonly string $scheme,
        private readonly string $host,
        private readonly int $port,
        private readonly string $username,
        private readonly string $password,
        private readonly array $networks,
    ) {}

    public function request(string $method, string $path, array $options = [], int $timeout = 7): array
    {
        [$url, $pin] = $this->destination($path);

        try {
            $response = Http::withDigestAuth($this->username, $this->password)
                ->connectTimeout(3)
                ->timeout($timeout)
                ->withOptions([
                    'allow_redirects' => false,
                    'proxy' => '',
                    'curl' => $this->curlOptions($pin),
                    'sink' => fopen('php://memory', 'r+b'),
                    'on_headers' => static function ($response): void {
                        if ((int) $response->getHeaderLine('Content-Length') > self::MAX_BODY) {
                            throw new DeviceException('The device response exceeded the allowed size.');
                        }
                    },
                    'progress' => static function ($size, $received): void {
                        if ($received > self::MAX_BODY) {
                            throw new DeviceException('The device response exceeded the allowed size.');
                        }
                    },
                ])->send($method, $url, $options);
        } catch (DeviceException $exception) {
            throw $exception;
        } catch (Throwable) {
            throw new DeviceException('Communication with the device failed.');
        }

        if (! $response->successful()) {
            throw new DeviceException('The device returned HTTP '.$response->status().'.', $response->status());
        }

        $body = $response->body();
        if (strlen($body) > self::MAX_BODY) {
            throw new DeviceException('The device response exceeded the allowed size.');
        }

        return [$body, (string) $response->header('Content-Type')];
    }

    public function stream(string $path, int $seconds): iterable
    {
        [$url, $pin] = $this->destination($path);
        $easy = curl_init($url);
        $multi = curl_multi_init();
        $chunks = [];
        $headers = '';
        $contentType = '';
        $attached = false;
        $running = 0;

        try {
            curl_setopt_array($easy, $this->curlOptions($pin) + [
                CURLOPT_HTTPAUTH => CURLAUTH_DIGEST,
                CURLOPT_USERNAME => $this->username,
                CURLOPT_PASSWORD => $this->password,
                CURLOPT_CONNECTTIMEOUT => 3,
                CURLOPT_TIMEOUT => max(1, min(120, $seconds)),
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_PROXY => '',
                CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$headers, &$contentType): int {
                    if (str_starts_with($line, 'HTTP/')) {
                        $headers = $line;
                        $contentType = '';
                    } elseif (stripos($line, 'Content-Type:') === 0) {
                        $contentType = trim(substr($line, 13));
                    }

                    return strlen($line);
                },
                CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$chunks, &$headers): int {
                    if (preg_match('/^HTTP\/\S+\s+2\d\d\b/', $headers)) {
                        $chunks[] = $chunk;
                    }

                    return strlen($chunk);
                },
            ]);
            if (curl_multi_add_handle($multi, $easy) !== CURLM_OK) {
                throw new DeviceException('The device stream could not be opened.');
            }
            $attached = true;

            do {
                $status = curl_multi_exec($multi, $running);
                if ($status !== CURLM_OK) {
                    throw new DeviceException('Communication with the device stream failed.');
                }

                foreach ($chunks as $chunk) {
                    yield [$chunk, $contentType];
                }
                $chunks = [];

                if ($running) {
                    if (curl_multi_select($multi, 0.1) === -1) {
                        usleep(10_000);
                    }
                }
            } while ($running);

            $status = (int) curl_getinfo($easy, CURLINFO_RESPONSE_CODE);
            $result = curl_multi_info_read($multi);
            if ($status < 200 || $status >= 300) {
                throw new DeviceException('The device stream did not return HTTP success.', $status);
            }
            if ($result && ! in_array($result['result'], [CURLE_OK, CURLE_OPERATION_TIMEDOUT], true)) {
                throw new DeviceException('The device stream disconnected.');
            }
        } finally {
            if ($attached) {
                curl_multi_remove_handle($multi, $easy);
            }
            curl_multi_close($multi);
            curl_close($easy);
        }
    }

    private function curlOptions(?string $pin): array
    {
        if (! extension_loaded('curl')) {
            throw new DeviceException('The PHP cURL extension is required for Digest Authentication.');
        }

        return $pin ? [CURLOPT_RESOLVE => [$pin]] : [];
    }

    private function destination(string $path): array
    {
        $host = DeviceHost::normalize($this->host);
        if (! str_starts_with($path, '/ISAPI/')
            || ! in_array($this->scheme, ['http', 'https'], true)
            || $this->port < 1 || $this->port > 65535
            || $host === null
            || ! extension_loaded('curl')) {
            throw new DeviceException('The device connection settings or HTTP transport are invalid.');
        }

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            $address = $host;
            $pin = null;
            $host = str_contains($host, ':') ? '['.$host.']' : $host;
        } else {
            $addresses = gethostbynamel($host) ?: [];
            $address = $addresses[0] ?? '';
            $pin = "{$host}:{$this->port}:{$address}";
        }

        if ($address === '' || ! IpUtils::checkIp($address, $this->networks)) {
            throw new DeviceException('The device address is outside the configured attendance networks.');
        }

        return ["{$this->scheme}://{$host}:{$this->port}{$path}", $pin];
    }
}
