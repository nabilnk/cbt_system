# F.7.1 QA — PENDING
Baseline ce93b33; F5-03 / R29 / R32. No runtime PASS.
| ID | Acceptance | Status |
|---|---|---|
| F71-01 | Guest all 10 endpoints denied/redirect | PENDING |
| F71-02 | Admin valid context three GET pages and export | PENDING |
| F71-03 | Teacher/student all admin GET/POST denied, no writes | PENDING |
| F71-04 | Admin/teacher student result denied | PENDING |
| F71-05 | Foreign context JSON 403, browser logout redirect | PENDING |
| F71-06 | Valid foreign context cannot access original tenant IDs | PENDING |
| F71-07 | Inactive account and school denied | PENDING |
| F71-08 | Stale actor preview/history/publish/recalc/report/student/analysis/selector denied | PENDING |
| F71-09 | Role change, deletion and school transfer race | PENDING |
| F71-10 | Student own result only, latest revision and show_result | PENDING |
| F71-11 | Private no-store HTML, export, redirects and error responses | PENDING |
| F71-12 | CSRF and validation unchanged, no unauthorized writes | PENDING |
| F71-13 | Regular scoring fingerprint and revision regression | PENDING |
| F71-14 | MySQL concurrent lock order and deadlock retry | PENDING |
| F71-15 | F.2 card and F.4 selector regression | PENDING |
Phase 8: php artisan test --filter=test_publication; full php artisan test, browser and MySQL race tests. Use isolated testing database, never production. Record actual output and commit. F5-03 implementation remediation only; acceptance pending.