# KaphongERP project instructions

Use the existing Laravel, Livewire, Spatie permissions, ERP company/branch, and Thai/English UI conventions.

For HR development, resume from `docs/hr/REQUIREMENTS.md`, `docs/hr/TASKS.md`, `docs/hr/PROGRESS.md`, and `docs/hr/VERIFICATION.md` after reviewing Git status and recent commits. The files record implementation contracts and remaining verification.

Run automated tests against an isolated test database. Use SQLite `:memory:` or a dedicated disposable MySQL schema. Do not run destructive migrations against any existing ERP database.

Hardware tests are opt-in. Use the authorized development device and credentials from the local environment. Keep existing staff and administrator ID `888888` intact. Never store secrets, raw biometric material, or identifiable hardware response fixtures in Git. Record and restore any authorized changes to device configuration.

Keep terminal, simulator and automated verification evidence distinct. Preserve any unrelated changes and use local commits restricted to the completed work.
