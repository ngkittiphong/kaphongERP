# HR database design

All migrations reference the existing ERP companies, branches and users. New tables use the hr_ prefix. The ERP login can be linked to an employee as an optional association.

| Table | Purpose and constraints |
| --- | --- |
| hr_branch_access | Unique ERP user and branch grant. Both parents are required. |
| hr_audit_entries | Append-only activity trail in application services. References the actor and branch/company where applicable. |
| hr_departments, hr_positions | Organization records scoped to an ERP company. |
| hr_employees | ERP company and branch, unique company employee code, HR profile and optional ERP user. |
| hr_devices | One endpoint per host and port with an optional unique vendor/serial identity. Holds encrypted credentials, health and UTC cursor. Retirement preserves history. |
| hr_device_employees | Unique mapping per device and external identity, and per device and employee. |
| hr_device_sync_runs | Per-device operation status, counts, safe failure code and UTC times. |
| hr_attendance_events | Immutable, normalized authentication events with a unique device/event key. The incident's company and branch are preserved. Indexed by device/identity/time and branch/time. |

A later identity mapping accounts for previously unknown events without changing raw data. Application writes scope related objects and reject cross-company references. Core foreign keys preserve audit and attendance history. Device input may contain images or sensitive payloads. Raw records contain only the normalized attendance fields, with no image, biometric template, credential, or card number.
