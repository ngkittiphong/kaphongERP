# HR implementation and verification tasks

## Complete HR UI/UX refinement

| Task | Pages covered | Acceptance | Evidence | Status |
| --- | --- | --- | --- | --- |
| HR-UI-02 | Dashboard | ERP panel/card and table styling; scoped attendance/device counts; recent raw events show source and employee mapping; no fabricated chart or absence classification. | Five-width Playwright screenshots and isolated fixture; see VERIFICATION. | VERIFIED |
| HR-UI-03 | Departments and positions | ERP form controls/panels/tables; company selector, searchable names/codes, active filter, employee counts, status badges, permission-gated actions and automatic Livewire refresh. | Browser CRUD/search/status checks for departments; HR PHPUnit organization CRUD and scope tests. | VERIFIED |
| HR-UI-04 | Device inventory, overview, users, events, synchronization, history and settings | Device section navigation; connection badges and persisted metadata; history includes completion and elapsed duration; existing actions remain permission-gated. | Browser device CRUD, settings, sync controls, event filters and enrollment; five-width inventory screenshots. | VERIFIED |
| HR-UI-05 | Attendance register and correction history | ERP filters, responsive tables, attendance badges, raw-event preservation notice, correction confirmation and audit history. | Browser correction save/history and filter checks; HR tests and screenshots. | VERIFIED |
| HR-UI-06 | Attendance reports and print/export | ERP filters/actions/table; correction status and inferred origins; elapsed-time notice; CSV and print remain filter-consistent. | Browser monthly report, CSV BOM/content, print and permission denial. | VERIFIED |
| HR-UI-07 | HR branch access and responsive shell | Existing access workflow retained; all five requested widths avoid horizontal document scrolling; English and Thai locale checks. | Isolated browser route, viewport and permission checks. | VERIFIED |
| HR-UI-08 | HR global settings inventory | No global HR settings route/store exists. Timezone uses `config('hr.timezone')`; supported device settings remain on device Settings. No duplicate or placeholder page was added. | Audit of `routes/hr.php` and current configuration references. | DOCUMENTED |

## Phase 1 synchronization verification

| Task | Acceptance evidence | Status |
| --- | --- | --- |
| HR-SYNC-01 Scheduled polling | Eligible devices follow their own interval, health runs each minute, and reconciliation starts at 02:00 Asia/Bangkok. `AttendanceScheduleTest` verifies dispatch and schedule behavior. | VERIFIED |
| HR-SYNC-02 Incremental synchronization | The next search starts from the saved checkpoint with overlap and includes gaps longer than one interval. `AttendanceCheckpointTest` verifies checkpoint windows. | VERIFIED |
| HR-SYNC-03 Pagination | Every page persists before a window advances its checkpoint. `AttendanceCheckpointTest` verifies page persistence and atomic rollback. | VERIFIED |
| HR-SYNC-04 Duplicate prevention | Replayed events stay unique and distinct serial numbers in the same second are retained. `AttendanceCheckpointTest` verifies replay idempotency. | VERIFIED |
| HR-SYNC-05 Network interruption | A failed page leaves the checkpoint at the last completed window and resumes the missing records. `AttendanceCheckpointTest` verifies interrupted-page recovery. | VERIFIED |
| HR-SYNC-06 Historical recovery | A date-range pull recovers older events while preserving the incremental checkpoint. `AttendanceCheckpointTest` verifies historical replay. | VERIFIED |
| HR-SYNC-07 Concurrent synchronization | A second pull cannot enter an active run for the same device. `AttendanceCheckpointTest` verifies the per-device lock. | VERIFIED |
| HR-SYNC-08 Failed synchronization retry | Queue backoff and retry recover a transient failure with a visible run history. `AttendanceQueueWorkerTest` runs Laravel's database queue worker. | VERIFIED |
| HR-SYNC-09 Manual synchronization | Scoped device actions enqueue immediate and date-range requests and show results. `DeviceSynchronizationUiTest` and isolated Playwright cover controls and device settings. | VERIFIED |
| HR-SYNC-10 Multiple-device isolation | A busy or failing terminal cannot stop another terminal from synchronizing. `AttendanceCheckpointTest` and `AttendanceQueueWorkerTest` verify isolation. | VERIFIED |
| HR-SYNC-11 Restart recovery | The persisted checkpoint survives an application restart and abandoned runs become visible as interrupted. `AttendanceCheckpointTest` reboots the application against its persisted test database. | VERIFIED |

## HR module delivery

| Task | Dependencies | Owner | Scope and acceptance | Tests and verification command | Evidence | Status |
| --- | --- | --- | --- | --- | --- | --- |
| HR-00A | - | Lead | Inspect runtimes, Git, Codex capabilities and regression baseline. Use an isolated feature branch. | Git status, runtime and model inventory, baseline archive | PROGRESS, VERIFICATION | VERIFIED |
| HR-01 | HR-09A | Organization | Manage departments and positions with company scope and status. | `php artisan test tests/Feature/Hr/OrganizationEmployeeTest.php` | CRUD, audit and scope assertions pass | VERIFIED |
| HR-02 | HR-01 | Organization | Manage searchable employees and authorized private profiles and links. | `php artisan test tests/Feature/Hr/OrganizationEmployeeTest.php` | CRUD, scoped details and private-photo assertions pass | VERIFIED |
| HR-03A | HR-09A | Lead | Manage scoped device records, encrypted credentials, status and activity. | DeviceAdministrationTest, browser smoke and route listing | Device create/edit/retire, scope and credential checks pass | VERIFIED |
| HR-03B | HR-03A | Device | Connect through Digest, discover identity and users, and expose supported settings. | HikvisionAdapterTest, `php artisan hr:hikvision-probe --physical --capabilities --verify-settings-write` | Physical identity, count, clock read and attendance-mode read/write pass. Automatic clock management limits manual write testing. | VERIFIED |
| HR-04 | HR-02, HR-03B | Device / Lead | Map, import and sync workers, and enroll and verify supported credentials. | DeviceAdministrationTest, HikvisionAdapterTest and physical hardware probes | Physical face capture/upload, fingerprint registration, RFID number association and employee lifecycle pass. Remote RFID capture returns 404 and has a manual fallback. | VERIFIED |
| HR-05A | HR-03A, HR-03B | Lead | Persist successful paged events once and recover after interruption. | AttendanceTransportTest and opt-in physical `replay` probe | Automated replay and physical pagination pass. No successful non-admin test event was available to prove hardware-to-database recovery. | BLOCKED |
| HR-05B | HR-05A | Device / Lead | Verify live stream and HTTP push through successful non-admin ingestion. | HikvisionAdapterTest, AttendanceTransportTest, physical operator and push listener probes | Authenticated stream, terminal callback connections and notification rollback observed. Successful non-admin live and persisted push events are still unverified. | BLOCKED |
| HR-06 | HR-02, HR-05A | Attendance | Calculate first/last and explicit punches, overnight attendance and auditable corrections. | AttendanceCalculatorTest, AttendanceReportingTest, browser smoke | Isolated calculation, projection and correction checks pass | VERIFIED |
| HR-07 | HR-06, HR-03A | Attendance | Report current recorded attendance, incomplete records and device health. | AttendanceReportingTest and browser smoke | Dashboard scoping and unknown-identity checks pass | VERIFIED |
| HR-08 | HR-06 | Attendance | Filter, paginate, print and export reports and display correction history. | AttendanceReportingTest and browser smoke | Monthly filters, Thai CSV, print, history and role restrictions pass | VERIFIED |
| HR-09A | HR-00A | Lead | Enforce permissions, active branch grants, audit and encryption. | DeviceAdministrationTest, OrganizationEmployeeTest and browser role checks | Application lifecycle, authorization and privacy checks pass | VERIFIED |
| HR-09B | HR-01 through HR-09A | Reviewer | Independently review authorization, data integrity, secrets and dependencies. | Scoped review, security regression tests, Composer and npm audits | See SECURITY and DEPENDENCIES | VERIFIED |
| HR-QA | HR-01 through HR-09A | QA | Verify application tests, browser, database migrations, Vite and ERP baseline comparison. | HR test suites, Pint, Vite, route inspection and browser | See VERIFICATION for results and pre-existing ERP failures | VERIFIED |
| HR-DOC | HR-01 through HR-09A | Lead / Device / Attendance | Publish operator, deployment, rollback and verification material. | Cross-check commands, routes and physical status | USER_GUIDE, DEPLOYMENT, DEVICE_API, ATTENDANCE and VERIFICATION | VERIFIED |
| HR-UI-01 | HR-02, HR-04, HR-05, HR-06 | Lead / Frontend | Refine the Employees directory to match User Management’s master-detail interaction pattern, preserve employee workflows, and label unavailable employee-level capabilities accurately. | Isolated `tests/Browser/Hr/run.ps1`, HR PHPUnit suites, Pint and Vite build | Side-by-side desktop/mobile screenshots; selection, search, add/edit refresh, tabs, permission denial, and existing HR browser smoke passed. See VERIFICATION. | VERIFIED |
