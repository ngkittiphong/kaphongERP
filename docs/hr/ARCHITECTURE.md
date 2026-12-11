# HR architecture

HR extends the existing ERP web authentication and navigation. Laravel Gates evaluate HR abilities through Spatie. A scoped service uses active ERP company/branch records and explicit branch grants. Only the existing super-admin role can change HR branch grants. Each Livewire action and server-rendered action validates object access independently.

Device transport belongs to a vendor adapter. It receives configured addresses and Digest credentials from Laravel encrypted casts. Device request paths are fixed, and DNS/address restrictions are checked again at connection time. Device timestamps are normalized to UTC. The HR timezone controls attendance-day boundaries and display.

Pull, stream and push pass successful authentication events into one ingestion service. A device and stable event key uniquely identify each append-only event. Unknown device identities can be reconciled through a later mapping. Synchronization uses bounded time windows, overlap, device-level coordination and durable run history. A failed window can be replayed.

Daily attendance and manual corrections are derived separately from immutable events. Attendance calculations distinguish confirmed device actions, inference and manual changes. Reports apply company/branch limits before aggregation, paging or exporting.

An optional employee profile photo is private ERP data. A biometric sample uploaded or captured for a terminal is transmitted during enrollment and discarded. Enrollment status stores associations and status, without retaining fingerprint templates or face images.
