# HR deployment and operations

1. Take the normal ERP database backup. Validate the migrations and app build on a disposable staging database first.
2. Configure HR_TIMEZONE (Asia/Bangkok by default). Set HR_DEVICE_NETWORKS to the specific device IPs or device subnets the app may contact. Use HTTPS where the terminal and local certificate deployment support it.
3. Ensure the ERP APP_KEY is stable, protected and backed up. The device username and password use Laravel encryption.
4. Run `php artisan migrate --force`, then `php artisan db:seed --class=HrPermissionSeeder --force`.
5. Assign the hr_manager or hr_viewer roles or equivalent individual permissions through ERP user administration. Open **HR Branch Access** as a super admin and grant the appropriate branches.
6. Add the devices using **Attendance Devices** and test the connection. Confirm the device timezone before attendance synchronization. Confirm that the ERP web server and terminal are reachable on the private LAN.
7. Start the attendance and health queue workers below. Set `HR_ATTENDANCE_SCHEDULE=true` and run the Laravel scheduler once per minute. Adjust **Automatic synchronization** and the polling interval per device in ERP. Start a supervised device stream listener only for devices that support it. See DEVICE_API for firmware evidence and push configuration and rollback.
8. Keep employee profile images on private storage and protect ERP backups. Restrict logs and keep biometric samples outside application storage.

To suspend polling, disable HR_ATTENDANCE_SCHEDULE and restart the scheduler or refresh the config cache. Stop any supervised stream workers. Restore the terminal's previous notification settings before removing a push listener. A database rollback removes HR-owned data. Export or back up that data and resolve any dependent migrations before applying a rollback.

For hardware verification, use the development device only and load credentials from the existing local environment. The standard test suite uses the simulator.

## Device workers and HTTP notifications

Run these as supervised processes. Use a shared cache such as the database or Redis for per-device locks across workers.

```sh
php artisan queue:work hr-attendance --queue=hr-attendance
php artisan queue:work hr-attendance --queue=hr-health
```

Schedule `php artisan schedule:run` once per minute in the host scheduler. `php artisan schedule:work` is convenient for a local development session. The attendance connection reserves jobs for 720 seconds, longer than their 570-second worker timeout. The job retries after 30, 90, then 270 seconds. Run the health worker independently so a long reconciliation leaves the minute health checks available. [Laravel scheduling](https://laravel.com/docs/11.x/scheduling) · [Laravel queue workers](https://laravel.com/docs/11.x/queues#job-expirations-and-timeouts)

Run the ordinary Laravel queue worker for bulk employee synchronization. **Sync Now** and **Historical Sync** use the attendance worker even when automatic scheduling is disabled. For console operations, `php artisan hr:attendance:pull --device=<id>` runs an incremental pull directly. Supply ISO 8601 `--from` and `--to` values for a replay. Use `php artisan hr:attendance:stream <id>` for a supervised device stream.

For HTTP push with a trusted forwarder, POST to `/hr/device-events/{device}` with the generated bearer token. The receiver also accepts Basic authentication with username `hikvision` and the token as the password. Configure HR_PUSH_NETWORKS with the trusted sender's IP or network and limit callback requests to 2 MiB at the web server as well as in Laravel.

Where firmware requires a callback URL token, set HR_PUSH_URL_TOKEN=true and configure HR_PUSH_LISTEN_ADDRESS, HR_PUSH_LISTEN_PORT and HR_PUSH_LISTEN_SCHEME for the private listener. Configure **HTTP listening server** from device settings after saving the one-time token. Keep callback paths and query strings out of web-server, proxy and error logs. Managed setup uses notification slot 1, requires an unused slot, and encrypts its original settings before the first write. Use **Restore previous HTTP settings** before rotating the token, deactivating or retiring the device. Use pull for reconciliation while physical delivery is unresolved.

[User guide](USER_GUIDE.md) · [Attendance and reporting](ATTENDANCE.md) · [Security review](SECURITY.md)
