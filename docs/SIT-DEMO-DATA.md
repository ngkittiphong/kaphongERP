# KaphongERP SIT demo data

`SitDemoSeeder` adds one synthetic company to SIT. It is excluded from the default seed sequence. The application includes these records in normal dashboard totals and reports.

## Run once

1. Deploy the approved commit to the `kaphongerp-sit` Compose project. Verify the app is healthy and the existing `sit.admin` operator is available.
2. Run `./scripts/backup.sh` from the SIT deployment directory. Verify the new backup with `sha256sum --check SHA256SUMS` inside its directory before proceeding.
3. In the SIT app container, run only the named seeder.

   ```sh
   php artisan db:seed --class=SitDemoSeeder --force
   ```

4. Open the product, stock, transfer and HR pages using an existing authorized account. Search for `SIT-`. Dashboard summaries may be cached for five minutes by default.

The command checks for MySQL database `kaphongerp_sit` and application host `erp-sit.luckycontainer.com`. Automated tests use in-memory SQLite in the testing environment. Never run an unqualified seed, a database reset or a fresh migration on SIT.

## Expected records

| Area | What to check |
| --- | --- |
| Company | SIT Demo Logistics, branches `SIT-BKK` and `SIT-LCB`, one main warehouse each |
| Inventory | Eight products, 16 stock balances, two below minimum, 34 movement entries |
| Transfers | `SIT-TF-001` completed and `SIT-TF-002` pending. Only the completed transfer changes stock. |
| Stock counts | Two reports, one closed and one open, with eight counts each |
| HR | Three departments, three positions and six employees from `SIT-E001` to `SIT-E006` |
| Attendance | Five prior weekdays plus elapsed scans today in Bangkok time. Two employees have no clock-out on the previous weekday. The source label is **ข้อมูลจำลอง** in Thai and **Demo data** in English. |

The two `SIT Offline` device records have automatic sync and active status disabled. Leave them disabled. No physical device, login, role assignment or branch access grant is required for the sample employees.

## Repeated runs and conflicts

The seeder locks the existing operator row during the transaction. A company with tax number `SIT-DEMO-01`, including a soft-deleted one, makes the run a no-op. A repeat run preserves edits and does not refresh the dates or recreate individual records. The seeder adds missing lookup values and aborts on conflicting fixed IDs or unique keys. If a run fails, inspect the conflict before retrying. Keep the backup for recovery and preserve any later SIT activity.
