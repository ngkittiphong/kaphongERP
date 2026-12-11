# Hikvision attendance terminal

The development unit is a Hikvision DS-K1T320MFWX with firmware V3.9.50 build 260130. The ERP adapter uses Digest Authentication, bounded request and stream durations, no redirects, and a management network allowlist. Managed terminal credentials use Laravel encrypted model casts. Use a dedicated attendance terminal on the private network, preferably HTTPS with certificate validation. Keep card numbers, capture URLs, facial images and fingerprint templates out of logs and verification artifacts.

## Commands

Run simulator tests without a network, database migration or device credentials.

    php vendor/bin/phpunit tests/Unit/Hr/HikvisionAdapterTest.php

The Laravel HTTP simulator validates synthetic user, access event, enrollment and notification messages. The files under tests/Fixtures/Hr/Hikvision reproduce the terminal's response structure with synthetic identifiers and timestamps.

Physical testing uses the workspace's local HIKVISION_TEST settings, HIKVISION_TEST_ENABLED and the explicit physical flag.

    php artisan hr:hikvision-probe --physical --capabilities --stream=5
    php artisan hr:hikvision-probe --physical --write-test --card-association
    php artisan hr:hikvision-probe --physical --capabilities --verify-settings-write

The read probe prints the model and firmware, counts, mode, clock, read results, and stream event totals. The employee write probe creates one temporary employee using HIKVISION_TEST_EMPLOYEE_PREFIX, verifies the identity after each change, and deletes that exact record. Card association checks the current owner before adding a random synthetic number and verifies the resulting owner. The settings write probe writes the current attendance mode back and checks the entire settings object. It tests a freshly read clock value only when the terminal manages its time manually.

## Protocol and verification

| Operation | ISAPI operation | Evidence on DS-K1T320MFWX |
| --- | --- | --- |
| Digest, firmware and identity | GET /ISAPI/System/deviceInfo | Physical probe identified V3.9.50 build 260130. |
| Capabilities | GET /ISAPI/AccessControl/capabilities | Physical probe read 99 enabled capability flags. |
| Employee search and count | POST /ISAPI/AccessControl/UserInfo/Search and GET /ISAPI/AccessControl/UserInfo/Count | Physical probe read one returned employee and a count of one without printing employee fields. |
| Employee create, modify and deactivate | POST /ISAPI/AccessControl/UserInfo/Record and PUT /ISAPI/AccessControl/UserInfo/Modify | Physical write probe created TEST395774, read back a rename, verified blackList deactivation and normal reactivation, then verified deletion of that test identity. |
| System clock | GET and PUT /ISAPI/System/time | Physical read succeeded. The write probe detected automatic clock management and skipped the manual time update. The simulator verified the manual write and readback. |
| Attendance mode | GET and PUT /ISAPI/AccessControl/Configuration/attendanceMode and GET its capabilities resource | Physical reads returned manual and options disable, manual, auto, manualAndAuto. Same-value PUT succeeded and all returned settings were preserved. |
| Face enroll | PUT /ISAPI/Intelligent/FDLib/FDSetUp | Physical operator probe uploaded a remotely captured JPEG and read back enrollment. Upload from a separately approved JPEG file remains pending. |
| Face capture | POST /ISAPI/AccessControl/CaptureFaceData | Physical operator probe captured a face, uploaded it to the test employee, and verified enrollment for that employee. |
| Fingerprint capture and enroll | POST /ISAPI/AccessControl/CaptureFingerPrint, /FingerPrint/SetUp and /FingerPrintUpload | Physical operator probe captured a fingerprint, associated it with the test employee, and verified slot 1 on that employee. |
| Card enrollment | POST /ISAPI/AccessControl/CardInfo/Record and /CardInfo/Search | Physical probe associated and verified a randomized synthetic card number. |
| Card reading | GET /ISAPI/AccessControl/CaptureCardInfo | Physical capability resource returned HTTP 200. With the operator present, firmware returned HTTP 404 both with reader ID 1 and without it. Enter the card number in ERP or use terminal-side enrollment. |
| Historical event search | POST /ISAPI/AccessControl/AcsEvent | Physical probe followed the continuation offset across two pages and parsed one successful event on each page. The search requested metadata without images. |
| Digest event stream | GET /ISAPI/Event/notification/alertStream | An operator session produced seven successful notifications during the observation window. Follow-up checks found successful administrator events and temporary employee permission denials. A successful dedicated-employee event remains pending. The simulator exercises split multipart parsing. |
| HTTP listening host | GET and PUT /ISAPI/Event/notification/httpHosts/{slot}, POST its test resource | Physical probe verified slot 1 destination readback and rollback. The terminal connected to the listener over TCP. Bodyless, XML-list and single-host self-test requests returned HTTP 400. Managed configuration uses slot 1. A slot 2 write affected slot 1 during physical testing, and both slots were verified clear afterward. See [verification evidence](VERIFICATION.md) for persisted-event checks. |

The adapter parses successful major-5 authentication events using documented subcodes. It accepts JSON, XML and multipart notifications, normalizes timestamps to UTC, and emits employee identity, attendance direction, method, optional vendor serial and allowlisted metadata. The attendance layer deduplicates overlapping pull, stream and push data.

## Operator verification

Have a consenting test participant at the terminal with an unassigned M1 RFID card. If an approved JPEG is available, use the upload command separately from remote face capture so the JPEG does not pre-enroll the participant on the remote-capture test employee.

    php artisan hr:hikvision-probe --physical --write-test --face-jpeg="C:\path\to\approved-test.jpg"
    php artisan hr:hikvision-probe --physical --write-test --operator --stream=30

- At the face prompt, position the participant in front of the camera and answer Yes on the workstation. The test must bind the capture to the generated employee and verify enrollment.
- At the fingerprint prompt, answer Yes and follow the terminal's sensor instructions. The test must bind the capture to slot 1 and read back that slot on the same employee.
- To investigate remote card capture on a firmware with a working endpoint, answer Yes and present an unassigned card. The test must confirm the exact new owner. On V3.9.50 build 260130, use the verified manual number enrollment or terminal-side capture.
- During the thirty-second stream check, select Check In on the terminal and authenticate with the temporary employee's credential. Repeat as Check Out. Correlate the times and methods with historical search and, when configured, received HTTP notifications.
- Verify that ERP records one row per scan after repeating the same pull window. For offline recovery on the dedicated development terminal, make a scan while ERP is disconnected from it, restore communication and verify one recovered record. Record sanitized results in [verification evidence](VERIFICATION.md).

Record each scenario still needing a consenting operator as WAITING_FOR_PHYSICAL_INTERACTION. If the firmware rejects remote capture, open User Management on the terminal, select the exact mapped employee and choose Face, Fingerprint or Card. Complete enrollment as a normal user and then read registration status in ERP. [Hikvision terminal documentation](https://pro-av.hikvision.com/sa/products/Access-Control-Products/terminals/face-recognition-terminal/ds-k1t320mfwx/)

Before repeating the scan, verify that the terminal accepts the dedicated non-admin employee under its regular attendance configuration. The previous test employee enrolled successfully but produced permission-denied event 0x05/0x06. Successful administrator scans and denied scans are excluded. Keep door and relay controls outside the test. [Hikvision event codes](https://open.hikvision.com/hardware/v2/%E7%BB%93%E6%9E%84%E4%BD%93/NET_DVR_ACS_ALARM_INFO.html)

## References

- The model-specific developer guide is available to eligible partners after the Materials License Agreement. [Hikvision TPP Developer Guide](https://tpp.hikvision.com/download/)
- Public manufacturer reference for employee search, creation, modification, deletion, face libraries and RFID. [Hikvision access control reference](https://open.hikvision.com/hardware/v2/08%E5%8D%8F%E8%AE%AE%E9%80%8F%E4%BC%A0/%E6%98%8E%E7%9C%B8%E9%97%A8%E7%A6%81.html)
- Manufacturer event major and minor codes. [Hikvision authentication event codes](https://open.hikvision.com/hardware/v2/%E7%BB%93%E6%9E%84%E4%BD%93/NET_DVR_ACS_ALARM_INFO.html)
- Public information for listening host reads and writes. [Hikvision notification protocol reference](https://open.hikvision.com/hardware/v2/08%E5%8D%8F%E8%AE%AE%E9%80%8F%E4%BC%A0/%E7%BD%91%E7%BB%9C%E5%92%8C%E5%AE%89%E5%85%A8.html)
- Hikvision illustrates the XML body and response for the notification self-test. [HTTP listening mode guide](https://www.hikvisioneurope.com/eu/portal/portal/Technology%20Partner%20Program/03-How%20to/How%20to%20get%20real-time%20event%20in%20listening%20mode.pdf#page=4)
