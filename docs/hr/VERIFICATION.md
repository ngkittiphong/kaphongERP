# HR verification log

| Date | Check | Evidence |
| --- | --- | --- |
| 2026-12-11 | Initial inventory | Git status on main showed the pre-existing PostCSS change only. Feature branch created locally. PHP has PDO MySQL and SQLite, cURL, Fileinfo and GD. |
| 2026-12-11 | First isolated migrations | `php artisan migrate --force` completed against SQLite `:memory:` after overriding the connection, database, DB URL and config cache path. This predates the employee and attendance migration deliverables. |
| 2026-12-11 | Legacy regression baseline | `php artisan test --compact` reported 38 failures and 194 assertions on both the working tree before HR tests were added and an isolated archive of baseline `c7ceb91`. The isolated archive reported 60 warnings and one pass with its test-only configuration. Existing failures include legacy authentication, inventory and product fixtures. |
| 2026-12-11 | Device administration and event integrity | `php vendor/phpunit/phpunit/phpunit tests/Feature/Hr/DeviceAdministrationTest.php` completed on SQLite in memory, 3 tests and 39 assertions. |
| 2026-12-11 | Asset build | `npm.cmd run build` completed with the user's PostCSS edit present. Vite reported stale Browserslist data. |
| 2026-12-11 | Physical Digest probe | `/ISAPI/System/deviceInfo`, `/ISAPI/AccessControl/UserInfo/Count?format=json`, `/ISAPI/AccessControl/capabilities`, `/ISAPI/System/time`, and `/ISAPI/Event/notification/httpHosts` returned HTTP 200. Device reported DS-K1T320MFWX, V3.9.50, build 260130. |

See DEVICE_API for firmware evidence and TEST_PLAN for reproducible verification procedures.
