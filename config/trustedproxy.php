<?php

return [
    // An empty list disables automatic proxy trust based on the Host header.
    'proxies' => array_values(array_filter(
        array_map('trim', explode(',', (string) env('TRUSTED_PROXIES', ''))),
        static fn (string $proxy): bool => ! in_array($proxy, ['', '*', '**', 'REMOTE_ADDR'], true),
    )),
];
