<?php

namespace App\Services\Hr\Devices;

use Carbon\CarbonImmutable;

interface DeviceAdapter
{
    public function deviceInfo(): array;

    public function capabilities(): array;

    public function userCount(): int;

    public function users(int $offset = 0, int $limit = 50): array;

    public function findUser(string $externalId): ?array;

    public function upsertUser(string $externalId, string $name, bool $active): void;

    public function deviceTime(): CarbonImmutable;

    public function setDeviceTime(CarbonImmutable $instant): void;

    public function attendanceMode(): string;

    public function attendanceModes(): array;

    public function setAttendanceMode(string $mode): void;

    public function notificationHost(int $slot): string;

    public function setNotificationHost(int $slot, string $xml): void;

    public function testNotificationHost(int $slot): void;

    public function attendanceEvents(CarbonImmutable $from, CarbonImmutable $to, int $offset, int $limit): array;

    public function parseNotification(string $payload): iterable;

    public function streamNotifications(int $seconds = 30): iterable;

    public function uploadFace(string $externalId, string $jpeg): void;

    public function captureFace(string $externalId): void;

    public function captureFingerprint(string $externalId, int $fingerId = 1): void;

    public function enrollCard(string $externalId, string $cardNo): void;

    public function captureCard(string $externalId): void;

    public function enrollmentStatus(string $externalId): array;
}
