# HR dependency status

On 2026-12-15 the ERP moved to Laravel 13.46.0, Livewire 4.4.13, Spatie Laravel Permission 8.6.1 and PHPUnit 12.5.48. PHP 8.3 or later in the 8.x series is required. Composer and npm audits returned zero advisories. See the [migration and deployment notes](../LARAVEL-13-LIVEWIRE-4-MIGRATION.md) for the release checks.

## Historical baseline

On 2026-12-11 the lockfile contained Laravel 11.40.0, Livewire 3.5.19, Spatie Laravel Permission 6.21.0, Guzzle 7.9.2 and PHPUnit 11.5.3. Laravel 11 ended scheduled security support on 2026-03-12. `composer audit --locked --format=summary --no-interaction` found 101 advisories affecting 16 packages. `npm.cmd audit --audit-level=high` found 14 affected packages in the full asset dependency tree, including two critical entries. [Laravel support policy](https://laravel.com/php/docs/12.x/releases)

The [first hardening pass](../SIT-SECURITY-HARDENING-REPORT.md) reduced this backlog to 35 Laravel advisories before the framework upgrade.
