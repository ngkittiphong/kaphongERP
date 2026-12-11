# HR architecture

HR extends the existing ERP web authentication and navigation. Laravel Gates evaluate HR abilities through Spatie. A scoped service uses active ERP company/branch records and explicit branch grants. Only the existing super-admin role can change HR branch grants. Each Livewire action and server-rendered action validates object access independently.

The adapter factory selects a device implementation by manufacturer and transport. Phase 1 uses Direct Hikvision ISAPI over HTTP or HTTPS with Digest credentials from Laravel encrypted casts. Device request paths are fixed, and DNS/address restrictions are checked again at connection time. Future ISUP and Native SDK adapters can implement the same device contract. Device timestamps are normalized to UTC. The HR timezone controls attendance-day boundaries and display.

Pull, stream and push pass successful authentication events into one ingestion service. A device and stable event key identify each append-only event. A device serial distinguishes otherwise identical scans when serials are available. The timestamp identity still matches older rows and push messages without serials. Unknown device identities can be reconciled through a later mapping.

Laravel Scheduler dispatches work each minute. Queued incremental jobs follow the device's next due time. Health jobs have their own worker queue. At 02:00 Asia/Bangkok, the dispatcher starts reconciling the prior date and keeps track of each device's last successful day so missed dates can be recovered. Manual, historical, and scheduled pulls compete for the same per-device lock. Each completed time window advances the UTC checkpoint after all pages and derived attendance records are persisted. A failed or interrupted window can be replayed. The run history exposes imported counts and failures.

Daily attendance and manual corrections are derived separately from immutable events. Attendance calculations distinguish confirmed device actions, inference and manual changes. Reports apply company/branch limits before aggregation, paging or exporting.

An optional employee profile photo is private ERP data. A biometric sample uploaded or captured for a terminal is transmitted during enrollment and discarded. Enrollment status stores associations and status, without retaining fingerprint templates or face images.
