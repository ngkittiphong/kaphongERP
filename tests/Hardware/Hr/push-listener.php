<?php

// This router belongs to the isolated opt-in listener. Do not log request URIs or payload values.
if (getenv('APP_ENV') !== 'testing' || basename((string) getenv('DB_DATABASE')) !== 'hr-hikvision-push.sqlite') {
    http_response_code(404);
    exit;
}

if (($_SERVER['REMOTE_ADDR'] ?? '') === '192.168.1.166') {
    $uri = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
    $route = is_string($uri) && preg_match('~^/hr/device-events/[0-9]+/[A-Za-z0-9]{48}$~D', $uri);
    $type = strtolower(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0]);
    $type = in_array($type, ['application/json', 'application/xml', 'text/xml', 'multipart/form-data'], true) ? $type : 'other';
    $fields = ['event_log', 'event', 'AccessControllerEvent', 'EventNotificationAlert'];
    $parts = array_intersect($fields, array_merge(array_keys($_POST), array_keys($_FILES)));
    $payload = match ($type) {
        'multipart/form-data' => isset($_FILES['event_log']['tmp_name']) && is_uploaded_file($_FILES['event_log']['tmp_name'])
            ? file_get_contents($_FILES['event_log']['tmp_name'], length: 65536)
            : ($_POST['event_log'] ?? $_POST['event'] ?? ''),
        default => file_get_contents('php://input', length: 65536),
    };
    $payload = is_string($payload) ? $payload : '';
    $json = json_decode($payload, true);
    $notification = is_array($json) ? ($json['EventNotificationAlert'] ?? $json) : [];
    $data = is_array($notification) ? ($notification['AccessControllerEvent'] ?? $notification) : [];
    $isAccess = (is_array($notification) && (($notification['eventType'] ?? null) === 'AccessControllerEvent' ||
        isset($notification['AccessControllerEvent']))) || str_contains($payload, '<AccessControllerEvent>');
    $major = is_array($data) ? ($data['majorEventType'] ?? $data['major'] ?? null) : null;
    $minor = is_array($data) ? ($data['subEventType'] ?? $data['minor'] ?? null) : null;
    $hasIdentity = is_array($data) && (isset($data['employeeNoString']) || isset($data['employeeNo']));

    register_shutdown_function(static function () use ($route, $type, $parts, $isAccess, $major, $minor, $hasIdentity) {
        error_log(sprintf(
            'Terminal callback HTTP %d, method=%s, route=%s, type=%s, event=%s, major=%s, minor=%s, employee-field=%s, parts=%s',
            (int) http_response_code(),
            ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' ? 'POST' : 'other',
            $route ? 'expected' : 'unexpected', $type, $isAccess ? 'access' : 'other',
            is_int($major) ? $major : 'unavailable', is_int($minor) ? $minor : 'unavailable',
            $hasIdentity ? 'present' : 'missing', implode(',', $parts),
        ));
    });
}

require __DIR__.'/../../../public/index.php';
