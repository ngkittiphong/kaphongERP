# HR security review

The independent review traced branch grants, device management, identity mapping, enrollment and HTTP ingress. A scoped browser user could print reports and received HTTP 403 for export, branch administration and a direct correction request. Cross-branch device and employee object lookups returned 404 on isolated fixtures.

| Finding | Resolution |
| --- | --- |
| Disabled ERP branches were still addressable through grants. | HR scope now requires an active branch. Device pull, stream and ingress also require an operational branch. |
| Device audit entries needed an employee reference. | Imports and links record an employee-subject audit entry in the same transaction as the mapping. Device sync and enrollment audit entries identify the ERP employee and operation. |
| Firmware URL authentication can put a token in access logs. | URL tokens require explicit opt-in and an inbound network restriction. Use header authentication where the forwarding setup supports it. On a URL-token deployment, exclude the callback URI and query string from access logs, traces and exception reports. The hardware listener records only sanitized request shape and status. |

ERP device credentials and original notification settings are encrypted at rest. Device requests are restricted to explicitly configured device networks through a validated, pinned endpoint. Device response, media and stream sizes are bounded. Device administrator ID 888888 is protected and excluded from attendance, along with unsuccessful authentication events. Raw attendance rows retain no card number, biometric template or image.

The security review also found pre-existing debug-level credential logging in the ERP sign-in controller. Use production logging settings for deployment and remediate that controller alongside the separate [dependency upgrade](DEPENDENCIES.md).
