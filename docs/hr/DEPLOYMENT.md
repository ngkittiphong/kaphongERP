# HR deployment and operations

1. Take the normal ERP database backup. Validate the migrations and app build on a disposable staging database first.
2. Configure HR_TIMEZONE (Asia/Bangkok by default). Set HR_DEVICE_NETWORKS to the specific device IPs or device subnets the app may contact. Use HTTPS where the terminal and local certificate deployment support it.
3. Ensure the ERP APP_KEY is stable, protected and backed up. The device username and password use Laravel encryption.
4. Run `php artisan migrate --force`, then `php artisan db:seed --class=HrPermissionSeeder --force`.
5. Assign the hr_manager or hr_viewer roles or equivalent individual permissions through ERP user administration. Open **HR Branch Access** as a super admin and grant the appropriate branches.
6. Add the devices using **Attendance Devices** and test the connection. Confirm the device timezone before attendance synchronization. Confirm that the ERP web server and terminal are reachable on the private LAN.
7. Set HR_ATTENDANCE_SCHEDULE=true and run the standard Laravel scheduler to enable incremental polling. Start a supervised device stream listener only for devices that support it. See DEVICE_API for firmware evidence and push configuration and rollback.
8. Keep employee profile images on private storage and protect ERP backups. Restrict logs and keep biometric samples outside application storage.

To suspend polling, disable HR_ATTENDANCE_SCHEDULE and restart the scheduler or refresh the config cache. Stop any supervised stream workers. Restore the terminal's previous notification settings before removing a push listener. A database rollback removes HR-owned data. Export or back up that data and resolve any dependent migrations before applying a rollback.

For hardware verification, use the development device only and load credentials from the existing local environment. The standard test suite uses the simulator.
