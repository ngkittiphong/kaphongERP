# HR module requirements

## Phase 1 attendance synchronization

Direct Hikvision ISAPI is the primary device transport. A transport-neutral device adapter keeps employee, enrollment, attendance processing, and reporting workflows independent of device connectivity. ISUP 5.0 and Native SDK integration are Phase 2 work.

- Laravel Scheduler dispatches queued incremental pulls for eligible devices. The interval defaults to five minutes and can be changed per device. Health checks are scheduled every minute. Historical reconciliation starts at 02:00 Asia/Bangkok.
- Device operators can request a pull or select a date range for historical synchronization. The UI shows device health, last and next synchronization, running progress, imported events, and failure history.
- Incremental pulls resume from a persistent, overlapped checkpoint. Each time window advances the checkpoint after every page has been persisted and attendance rebuilt. Historical pulls keep the incremental checkpoint intact. Successful events are idempotent across sources and may carry a device serial number.
- Separate device locks prevent concurrent pulls for the same terminal. Jobs have bounded duration and retry with exponential backoff. Polling and reconciliation share the append-only ingestion path and discard biometric samples.

## HR capability groups

The master request defines nine capability groups. Hardware claims apply to the development Hikvision DS-K1T320MFWX terminal running V3.9.50 build 260130.

| ID | Required outcome |
| --- | --- |
| HR-01 | Company-scoped departments and positions, branch integration and active/inactive lifecycle |
| HR-02 | Searchable employee directory, names in Thai and English, employment details, private photos, separate optional ERP login and employee detail |
| HR-03 | Device inventory, encrypted credentials, discovery, health and user counts, user list, history, date/time, attendance mode and a vendor adapter |
| HR-04 | Device identity mappings, single and bulk sync, import and activation, face upload and capture, fingerprint capture and registration, RFID capture and enrollment, verification and local fallback |
| HR-05 | Historical, paginated, incremental, scheduled and manual pull, live streaming and HTTP push, source normalization, unknown identities, immutable events, deduplication, retries and reconciliation |
| HR-06 | Explicit or inferred punches, incomplete days, elapsed time, overnight handling, correction reason and audit trail, configurable timezone |
| HR-07 | Active employees, recorded check-ins and check-outs, missing check-ins, incomplete records, recent events and device sync health |
| HR-08 | Daily, monthly, individual, department, branch and device reporting, filters, pagination, Thai-compatible CSV, print and correction history |
| HR-09 | Spatie abilities, company and branch restrictions, audit, encryption, input validation and safe errors |

Physical acceptance requires connectivity, metadata, employee read/create/update, face upload and remote face capture, fingerprint capture and registration, RFID enrollment, event search, streaming, push, historical recovery, deduplication and interruption recovery. Physical events must be demonstrated with a dedicated test employee and operator participation when required.

Attendance reports track elapsed presence and incomplete records. Absence classification requires scheduling, which is outside this release. Payroll, leave, overtime approval, advanced scheduling, recruiting, performance management, mobile GPS punch, mobile apps, additional vendors, SaaS infrastructure and chatbots are excluded.

References studied for workflows include [Frappe HR check-in](https://github.com/frappe/hrms/blob/develop/hrms/hr/doctype/employee_checkin/employee_checkin.py), [OrangeHRM attendance reports](https://help.orangehrm.com/hc/en-us/articles/5029747918105-How-to-access-employee-attendance-records), [Horilla biometric integration](https://github.com/horilla/horilla-hr/issues/994), [HumanSoft attendance import](https://www.humansoft.co.th/assets/files/humansoft-payroll.pdf#page=11), and [empeo time attendance](https://www.empeo.com/features/time-attendance/). Implementation is original.
