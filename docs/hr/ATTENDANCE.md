# Attendance and reporting

## Daily records

Attendance uses the business timezone set by the deployment's HR configuration. The default is Asia/Bangkok. Each record covers one employee and one local work date. Raw device timestamps and the timestamps in the daily records are stored in UTC. A scan from an unmapped device identity appears in the dashboard as an unmapped event. It contributes to daily records when HR links the identity and the affected employee is reprocessed.

An explicit device check-in or check-out is shown as Confirmed. If a direction is unavailable, the calculator can use the first and last eligible scans and labels the resulting times Inferred. A single scan fills at most one endpoint. Repeated timestamps count as one scan. A record with an inferred endpoint needs at least 15 seconds between endpoints to be complete. A record with only one endpoint is incomplete. Dashboard totals describe the check-ins recorded in the user's scope.

An explicit check-out after midnight can close the previous work date when the earlier record has an arrival without a same-day checkout, the checkout precedes any new arrival, and the gap from the prior arrival is at most 16 hours. An unclassified scan after midnight starts inference for the new work date. HR can review an ambiguous overnight record and correct it manually. Elapsed time measures the interval between the recorded endpoints. Payroll and overtime approvals are outside this calculation.

## Corrections

1. Open Attendance and choose the employee and work date.
2. Select **Correct attendance** and enter the revised check-in or check-out in the displayed business timezone. For an overnight record, enter the following date with the checkout time.
3. Enter the reason and save. The table labels a revised endpoint Manual.
4. Select **Correction history** to see the actor, reason, and previous and revised values.

The correction and its audit entry are committed together. Corrected days retain their saved values on synchronization retries. Raw scans remain available. Reports and correction history require access to the employee's current branch and each branch that supplied the underlying events. For a corrected record this also includes branches whose data contributed to its audit history.

## Reports

Open Attendance reports and choose **Daily**, **Monthly**, or **Date range**. For a monthly report, enter any date in the relevant month. Filter by employee, department, branch, device, or status, then apply the filters. The device filter includes a daily record when that device provided an event assigned to the record. Check-in and check-out calculations continue to use eligible scans from every source.

**Print report** opens a print layout for the current filters. **Export CSV** uses those same filters and saves a UTF-8 file with a byte order mark for Excel and Thai text. The export requires a separate permission.
