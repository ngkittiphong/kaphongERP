<?php

namespace App\Services\Hr\Devices;

final class MultipartDecoder
{
    private string $buffer = '';

    private string $delimiter;

    public function __construct(string $boundary)
    {
        if (! preg_match('/^[A-Za-z0-9_.=+-]{1,100}$/D', $boundary)) {
            throw new DeviceException('The device returned an invalid multipart boundary.');
        }

        $this->delimiter = '--'.$boundary;
    }

    public function feed(string $chunk, bool $finished = false): iterable
    {
        $this->buffer .= $chunk;
        if (strlen($this->buffer) > 4_194_304) {
            throw new DeviceException('The device returned an oversized multipart event.');
        }

        $start = strpos($this->buffer, $this->delimiter);
        while ($start !== false) {
            $next = strpos($this->buffer, "\n".$this->delimiter, $start + strlen($this->delimiter));
            if ($next === false && ! $finished) {
                $this->buffer = substr($this->buffer, $start);

                return;
            }

            $section = substr(
                $this->buffer, $start + strlen($this->delimiter),
                $next === false ? null : $next - $start - strlen($this->delimiter),
            );
            $this->buffer = $next === false ? '' : substr($this->buffer, $next + 1);
            $start = strpos($this->buffer, $this->delimiter);

            if (preg_match('/^\r?\n(.*?)\r?\n\r?\n(.*)$/sD', $section, $parts)) {
                preg_match('/^Content-Type:\s*([^\r\n;]+)/im', $parts[1], $type);
                yield [strtolower(trim($type[1] ?? '')), rtrim($parts[2], "\r\n")];
            }
        }

        $this->buffer = substr($this->buffer, -strlen($this->delimiter));
    }
}
