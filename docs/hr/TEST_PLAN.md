# HR test plan

## Isolated automated verification

Set APP_ENV to testing before starting PHP. Set DB_CONNECTION to sqlite, DB_DATABASE to :memory:, DB_URL to (null), and APP_CONFIG_CACHE to an unused file. Use an explicitly designated disposable schema to run MySQL verification. Do not drop or migrate an existing ERP database as part of the test plan.

- Run `php artisan migrate --force` and `php artisan test`.
- Run feature tests for HR forms, object authorization, tenant isolation, CSV and correction auditing.
- Run Hikvision simulator tests with synthetic fixtures, including HTTP and malformed response cases.
- Run `php artisan route:list --path=hr`, Pint on changed PHP files, and `npm run build`.
- Exercise the HTML and Livewire workflows in a browser with synthetic users and private photos when the environment supports it.

## Physical verification

Run the opt-in hardware commands against the assigned development unit. Use the exact scenarios and safe procedures in DEVICE_API. Record firmware, operation result, sanitized shape or counts, and any operator interaction. A parser or simulator test is recorded separately from the terminal's response.

## Regression criteria

Compare legacy results against the exact source baseline using identical connection, cache and test settings. Investigate any new failure. Verify that the ERP login and existing menu permissions still work through the ordinary routes.

## Repeatable feature checks

The Phase 1 verification entries in [TASKS](TASKS.md) map to the isolated schedule, checkpoint, queue worker, and manual synchronization tests. Run the database-backed worker test to exercise actual queue reservation, delayed retry, and another device completing during the backoff. Run the file-backed SQLite checkpoint test to exercise restart recovery with a fresh Laravel application.

Run `php vendor/phpunit/phpunit/phpunit tests/Feature/Hr tests/Unit/Hr`. The PHPUnit configuration defaults to isolated SQLite. To run against MySQL, provision a disposable loopback instance and create a dedicated schema whose name begins with kaphongerp_hr_verify_. Confirm its data directory. Set HR_TEST_MYSQL=true and explicit connection values before running. The attendance feature tests reject other non-SQLite configurations before refreshing the database.

Run `tests/Browser/Hr/run.ps1` with Playwright installed and a suitable local Chromium executable. The optional PlaywrightModule and BrowserExecutable arguments accept their local paths. The runner seeds only a fresh SQLite file under the operating system's temporary directory and binds Laravel to loopback.

The physical fixture at tests/Hardware/Hr/push-link.php requires an opted-in development device and a fresh test-only hr-hikvision-push.sqlite under the operating system's temporary directory. The prepare phase seeds the fixture. The listen phase configures the private destination temporarily, waits for an eligible attendance event, and restores the slot. The restore phase is available after interruption. The replay phase validates that an interrupted poll retains its cursor, then verifies recovery and deduplication when the terminal has an eligible non-admin event.
