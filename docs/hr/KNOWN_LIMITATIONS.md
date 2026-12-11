# Known limitations

- Physical verification is tracked in DEVICE_API and VERIFICATION. Any pending interaction or unsupported firmware response must remain unresolved until the actual terminal is tested.
- Attendance is reported as recorded, incomplete or unrecorded. Employee schedules are outside this release.
- Unknown employee events become attributable when an authorized HR operator links the terminal identity to the correct ERP employee.
- Laravel 11 security support ended 2026-03-12. The project uses 11.40.0. Review the separate dependency upgrade recommendation before deploying. [Laravel support policy](https://laravel.com/php/docs/12.x/releases)
