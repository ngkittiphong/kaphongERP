# Known limitations

- Face and fingerprint enrollment passed on the development terminal. The terminal reported permission not assigned for the temporary employee's attendance test. Successful physical ingestion, push and recovery require an attendance-enabled non-admin test account.
- Remote RFID reading returned HTTP 404 with both documented request forms. Enter an unassigned card number or enroll locally and verify the resulting association. RFID number association passed on the terminal.
- Device clock read and attendance mode management passed physically. Manual clock write requires the terminal to be in manual clock mode. This development terminal is managed automatically.
- The physical terminal returned HTTP 400 for its listener self-test and successful push persistence remains unverified. Managed setup uses notification slot 1 and requires a secondary destination to be inactive. Both terminal destinations were cleared after testing. The firmware retained EHome on unused slot 2.
- Attendance is reported as recorded, incomplete or unrecorded. Employee schedules are outside this release.
- Unknown employee events become attributable when an authorized HR operator links the terminal identity to the correct ERP employee.
- Laravel 11 security support ended 2026-03-12. The project uses 11.40.0. Review the separate dependency upgrade recommendation before deploying. [Laravel support policy](https://laravel.com/php/docs/12.x/releases)
