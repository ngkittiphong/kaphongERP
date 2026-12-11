# HR user guide

## People and permissions

1. Ask an ERP super admin to assign an HR role or abilities, then grant your branches in **HR Branch Access**.
2. Open **Organization** to manage departments and positions. Company-wide changes require access to every active branch in that company.
3. Open **Employees** to add a worker, set their branch, department, position and employment status, and optionally link an existing ERP login or upload a private profile photo.
4. Open the employee detail to verify the stored profile. Use the employee list filters to locate records by their name, code, branch or status.

## Devices and enrollment

1. Add a device in **Attendance Devices**, select its branch and timezone, then test the connection.
2. Open **Device employees and enrollment** to read the device user list, synchronize one or several ERP employees, or link an existing device employee ID. Link a valid existing identity to retain unknown scans under that identity.
3. Choose **Enrollment** for a linked worker. Upload a face JPEG, start a supported remote capture, or enter an RFID number. Use **Verify enrollment status** to read back the device associations.
4. If remote capture is unavailable, enroll the credential on the terminal under the mapped device employee ID, then verify its status in ERP.
5. The terminal must accept the worker for attendance under its own attendance configuration. A stored credential alone does not establish permission. Use the terminal’s attendance configuration for ordinary non-admin workers and keep access-control changes with the site administrator.

If an address and port are already in use, check **Retired devices**. **Restore device** returns the original record and its attendance history to the device list as disabled. Review the settings, select **Enabled**, and save when the device is ready to use.

ERP super admins can set **Default device access for employee sync** on **Edit device**. Enter the device's approved door number and enabled schedule template number, then save. Run **Sync employee** from **Device employees and enrollment**. Sync assigns the default to active employees who need access and verifies the assignment with the device. Existing access assignments keep their schedules. Clearing both fields stops future default assignments.

## Attendance

Use **HR Dashboard** for current check-ins and device health. Edit the device to enable automatic synchronization and set its polling interval. The default is five minutes. Device details show the next scheduled synchronization, running and completed counts, and a filter for failures. Use **Sync Now** for an incremental pull or enter dates for **Historical Sync**. The **Attendance events** filter shows unmapped identities. Open **Attendance** to correct a daily record with a reason, then use **Attendance Reports** to filter, print or export. [Attendance and reporting](ATTENDANCE.md)
