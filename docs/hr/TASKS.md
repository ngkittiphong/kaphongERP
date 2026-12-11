# HR implementation and verification tasks

| Task | Dependencies | Owner | Scope and acceptance | Tests and verification command | Evidence | Status |
| --- | --- | --- | --- | --- | --- | --- |
| HR-00A | — | Lead | Inspect repo, runtimes, Codex capabilities and baseline. Create safe local branch. | Git status, PHP/Node/Composer versions, Codex model list, isolated baseline test | See PROGRESS and VERIFICATION | TESTING |
| HR-01 | HR-09A | Organization | CRUD and status for departments/positions. Scope reads and company-wide writes. | Organization feature tests and two-company Livewire workflows | Pending | IN_PROGRESS |
| HR-02 | HR-01 | Organization | Employees, filters, validated references, private photos, detail and user association. | Organization feature tests and browser workflows | Pending | IN_PROGRESS |
| HR-03A | HR-09A | Lead | Scoped device CRUD, credentials, metadata/status and history. | Device feature tests and route inspection | Pending | IN_PROGRESS |
| HR-03B | HR-03A | Device | Read information, count/list users, time, mode, notification settings and safe transport. | Adapter/simulator tests and `php artisan hr:hardware:probe` | See DEVICE_API | IN_PROGRESS |
| HR-04 | HR-02, HR-03B | Device / Lead | Sync and import users, map identities, enrollment, verification and fallback. | Adapter/service tests and dedicated physical enrollment scenarios | See DEVICE_API | IN_PROGRESS |
| HR-05A | HR-03A, HR-03B | Lead | Paginated pull, cursors, replay/recovery, retry and immutable deduplication. | Ingestion feature tests and physical historical pull | Pending | IN_PROGRESS |
| HR-05B | HR-05A | Device / Lead | Live stream, authenticated push, monitoring and unknown employee handling. | Ingestion feature tests, streaming probe and push operator procedure | Pending | IN_PROGRESS |
| HR-06 | HR-02, HR-05A | Attendance | Inference, explicit punches, overnight, incomplete, correction audit. | Attendance unit/feature tests and report validation | Pending | IN_PROGRESS |
| HR-07 | HR-06, HR-03A | Attendance | Scoped dashboard and sync/device health. | Attendance feature tests and browser checks | Pending | IN_PROGRESS |
| HR-08 | HR-06 | Attendance | Filtered report, CSV, print and correction history. | Report feature tests, Thai export verification and browser checks | Pending | IN_PROGRESS |
| HR-09A | HR-00A | Lead | Gate abilities, explicit branch access, encryption and audit. | Permission grant/revoke, encryption and branch isolation feature tests | Pending | IN_PROGRESS |
| HR-09B | HR-01 through HR-09A | Reviewer | Independent security review, data integrity and dependencies. | Review scoped entry points, Composer/npm audit | Pending | PENDING |
| HR-QA | HR-01 through HR-09A | QA | Regression comparison, isolated migrations, Pint, Vite and browser verification. | `php artisan test`, Pint, npm build, route inspection and browser workflows | Pending | PENDING |
| HR-DOC | HR-01 through HR-09A | Documentation | Operator guide, deployment/rollback, physical evidence and exact remaining manual tests. | Documentation cross-check against commands and routes | Pending | IN_PROGRESS |
