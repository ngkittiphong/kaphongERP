<?php

return [
    'timezone' => env('HR_TIMEZONE', 'Asia/Bangkok'),
    'overnight_max_hours' => (int) env('HR_OVERNIGHT_MAX_HOURS', 16),
    'minimum_inferred_seconds' => (int) env('HR_MINIMUM_INFERRED_SECONDS', 15),
    'offline_after_minutes' => 15,
    'sync_enabled' => env('HR_ATTENDANCE_SCHEDULE', false),
    'sync_overlap_minutes' => 15,
    'sync_initial_days' => 7,
    'sync_window_days' => 7,
    'sync_manual_history_days' => 31,
    'push_max_bytes' => 2 * 1024 * 1024,
    'device_networks' => array_values(array_filter(array_map('trim', explode(',', env('HR_DEVICE_NETWORKS', ''))))),
    'push_networks' => array_values(array_filter(array_map('trim', explode(',', env('HR_PUSH_NETWORKS', ''))))),
    'allow_push_url_token' => env('HR_PUSH_URL_TOKEN', false),
    'push_listen_address' => env('HR_PUSH_LISTEN_ADDRESS'),
    'push_listen_port' => env('HR_PUSH_LISTEN_PORT', 443),
    'push_listen_scheme' => env('HR_PUSH_LISTEN_SCHEME', 'https'),
];
