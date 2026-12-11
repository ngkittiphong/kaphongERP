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
