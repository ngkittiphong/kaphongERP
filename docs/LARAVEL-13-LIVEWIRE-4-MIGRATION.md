# KaphongERP migration to Laravel 13 and Livewire 4

15 December 2026 · `feature/hr-attendance` · previous revision `60e44de`

**Ready for controlled SIT verification.** The 35 Composer advisories and the 37 failing tests recorded at the previous revision are resolved in local checks. No application schema migration is required for this upgrade. The Ubuntu image, MySQL and the external HTTPS proxy still need SIT verification.

## Runtime and packages

| Requirement or package | Previous | Current |
| --- | --- | --- |
| PHP constraint | ^8.2 | ^8.3 |
| Laravel | 11.57.2 | 13.46.0 |
| Livewire | 3.8.15 | 4.4.13 |
| Spatie Laravel Permission | 6.21.0 | 8.6.1 |
| Tinker | 2.10.0 | 3.2.0 |
| Pail | 1.2.1 | 1.3.0 |
| Sail | 1.40.0 | 1.72.0 |
| Collision | 8.6.1 | 8.9.6 |
| PHPUnit | 11.5.58 | 12.5.48 |

Composer selected the latest stable Laravel and Livewire releases available during this migration. Install the committed lockfile. The frontend package lock and Vite configuration are unchanged.

## Compatibility decisions

- Reviewed the [Laravel 12](https://laravel.com/docs/12.x/upgrade) and [Laravel 13](https://laravel.com/docs/13.x/upgrade) upgrade guides. The legacy middleware now inherits from `PreventRequestForgery`. Cache reads disallow PHP object deserialization. The application retains the existing PHP session format, cookie name and cache prefix to preserve session compatibility. Switching to JSON sessions would invalidate existing sessions.
- The six HR full-page components use `Route::livewire` with their existing paths, names and access controls. ERP tables and dynamically mounted stock forms use Livewire lifecycle hooks and targeted events. The stock card has a single tab ID. See the [Livewire 4 upgrade guide](https://livewire.laravel.com/docs/4.x/upgrading) and [JavaScript hooks](https://livewire.laravel.com/docs/4.x/javascript).
- Reviewed the [Spatie permission upgrade guide](https://spatie.be/docs/laravel-permission/v8/upgrading). The existing permission tables, guard and branch grants remain in use. The forced password change form still works after login. When a client includes a current password, the server now checks it.
- PHPUnit uses Laravel's application bootstrap and test attributes. Product and inventory fixtures supply actual status records, movement types and tax references. Login assertions follow the protected dashboard and five-minute password change workflow. The previously undiscovered user suite runs in the normal test command.

## Local verification

Windows with PHP 8.3.36, Composer 2.10.3, Node.js 22.23.4 and npm 12.2.3. All database checks used SQLite in memory or fresh disposable files.

| Check | Result |
| --- | --- |
| Composer | Strict validation, platform requirements, lockfile install, package discovery, optimized PSR autoload check and production install dry run passed. Audit reported zero advisories. |
| Assets | `npm ci`, `npm run build` and `npm audit` passed with zero advisories. npm blocked the esbuild postinstall script. The Vite build succeeded with the installed platform binary. All 11 published Livewire files matched the package by SHA-256. |
| Automated tests | The previous revision had 128 passes and 37 failures. The initial upgrade reproduced those counts. The expanded suite passed all 173 tests with 995 assertions, including the published asset check. |
| Laravel commands | Fresh migrations, `optimize:clear`, configuration, route and view caching, `schedule:list` and one empty database queue worker cycle passed. Compiled views and the disposable database used separate directories. |
| Browser | Headless Edge with Playwright passed with and without the route cache. Checks covered branch selection, product stock-card filtering, warehouse inventory, permissions page, stock-check product selection, transfer form and user management. Seven HR screens passed at five widths. HR operations included employee changes, synthetic device configuration, attendance correction, reports, CSV, print and viewer restrictions. Database sessions, cache and queue were enabled. |
| Source checks | PHP syntax checks passed for 270 files. The browser test passed the Node syntax check. |

No physical terminal was contacted. Existing ERP and SIT databases, services and infrastructure were unchanged. The [hardware limitations](hr/KNOWN_LIMITATIONS.md) remain open.

## SIT rollout

1. Build a fresh image with PHP 8.3 or a compatible later PHP 8.x, the required extensions and both lockfiles. Run `composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction`, `composer check-platform-reqs --no-dev`, `npm ci` and `npm run build`. Package the matching `public/vendor/livewire` and Vite output with the application. For future Livewire updates, run `php artisan vendor:publish --tag=livewire:assets --force` and commit the refreshed distribution.
2. Preserve the existing `APP_KEY` on every instance. Apply the [runtime ownership, storage and proxy checks](SIT-SECURITY-HARDENING-REPORT.md) from the previous report. Set the SIT HTTPS URL, secure cookies, trusted proxy addresses and `APP_DEBUG=false`. Keep attendance polling disabled and device workers stopped during validation.
3. Review `php artisan migrate:status` against the intended database. For a fresh database, initialize tables with one migrator and a temporary array cache before using the database cache. Existing installations at the previous revision require no additional schema changes from this commit.
4. Generate configuration, route and view caches after injecting the runtime environment. Reset the Spatie permission cache with `php artisan permission:cache-reset`. Check `php artisan schedule:list` and restart long-running processes with the new code. Avoid sharing compiled views between releases.
5. Verify that the proxy routes Livewire's key-derived `/livewire-{hash}/` paths to Laravel, including updates and uploads. Serve published assets from the same release. Refresh open tabs and confirm login, an authorized edit, an upload, an unauthorized request and a queued job through the actual SIT origin. Verify a non-root worker can write storage and cache files.

For rollback, drain requests and workers, restore the previous image with its matching assets and regenerate caches using the same key. Preserve the database and storage. The earlier Laravel 11 image has known advisories, so restrict access during emergency rollback and prioritize a corrected release.
