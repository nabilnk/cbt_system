# Final System Settings — Batch 7.6

## Configuration ownership

| Area | Owner / existing path | Boundary |
|---|---|---|
| School identity and branding | admin.settings.edit / admin.settings.update | Existing school-scoped form and validation |
| Settings view | [ACTUAL VIEW FROM CONTROLLER] | Existing view unchanged |
| School timezone | Existing school configuration | No global override; historical timestamps not rewritten |
| Licensing | school_licenses / cbt:license operator command | School Admin cannot modify license |
| Academic calendar | admin.academic-years.index | Existing academic services |
| Exam configuration | Existing exam package/version editor | Per-exam rules; no global override |
| Session configuration | admin.exam-sessions.index | Existing session service and lifecycle |
| Reporting | results.report / results.analysis | Existing read-only report contracts |
| Settings hub | admin.settings.hub | Navigation only; no mutations |
| Access | [ACTUAL MIDDLEWARE FROM ROUTE LIST] | Active Admin, school scoped |

## Invariants

- No new settings table or duplicate mutation paths.
- Preserve validated branding uploads and controlled logo serving.
- Preserve license expiry, capacity, operator ownership and ongoing exam behavior.
- Preserve pinned exam versions, session roster, scoring and publication history.
- Secrets, tokens and internal scoring details are not displayed.
- New client-specific configuration requirements require explicit approval.

## Deferred verification

All runtime, security, isolation, regression and UAT cases remain PENDING until executed and evidenced in Phase 8. No production readiness claim.