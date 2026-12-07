# F.7.6 — Final Feature & UI Integration QA

Implementation checkpoint: F.7.5 completed; 8 publication and 2 student portal tests confirmed PASS before F.7.6.

| ID | Workflow / acceptance | Status |
|---|---|---|
| F76-01 | Admin login, branding, license, calendar, subjects, classes, teacher assignment, student Excel | PENDING |
| F76-02 | Teacher login, assigned subjects/classes, all question types, partial credit, rich text/media/math/stimulus, Word/Excel preview and import | PENDING |
| F76-03 | Admin period, package, configuration, publish version, multiple sessions, roster, supervisors, cards individual/class/bulk | PENDING |
| F76-04 | Student dashboard, schedule, own card, token, device checks, practice enabled/disabled | PENDING |
| F76-05 | Main exam navigation/time modes, autosave, offline/recovery, fullscreen violations, tolerance, submission | PENDING |
| F76-06 | Admin/teacher monitoring, supervision, recovery, essay grading with assignment scope | PENDING |
| F76-07 | Regular and response-based scoring, cohort readiness, recalculation, immutable runs | PENDING |
| F76-08 | Publication, report/analysis scope links, history, Excel, latest student result | PENDING |
| F76-09 | Empty states: no master data, no assigned classes, no published packages, no sessions, no submitted exams, no history | PENDING |
| F76-10 | Errors: invalid scope, unauthorized role, cross-school, hidden/stale result, generic 404, no-store | PENDING |
| F76-11 | Dashboard navigation per role, sidebar active state, back links, responsive staff/student portal, dark mode, keyboard focus | PENDING |
| F76-12 | Client UI terminology, no internal scoring details, Word priority, Excel import/export | PENDING |
| F76-13 | Regression: F76 targeted tests, publication, student portal, scoring unit, Node, build, diagnostics | PENDING |
| F76-14 | Tenant isolation, concurrency, maximum cohort, catalog/report performance, recovery and backup | PENDING |

F5-01–05: implementation addressed by F.7.1–F.7.6; acceptance PENDING.
F5-06: F.8/Phase 8 QA consolidation.
F5-07: optional PDF import deferred.
F5-08: catalog/report performance pending.
R02: multi-school rollout deferred, tenant isolation mandatory.

Evidence: record command, date, exit code, counts, screenshot/trace path, fixture, actual result and issue ID. Never mark PASS from static review.

Limitations: result list is candidate discovery; stale detail fails closed with generic return path. Browser device/fullscreen checks are best effort. No formal IRT or UTBK equivalence claim. No cross-form equating. No new operator role. Full runtime acceptance pending.

Release gate: Phase 8 HOLD until F.8 preparation complete; production release requires QA evidence and resolution of critical findings.