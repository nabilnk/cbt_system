# Phase 6 QA handoff

Implementation milestone only. All cases below PENDING until actual evidence is recorded. Existing QA backlog remains authoritative for earlier phases; do not delete or mark it passed.

| ID | Scope | Acceptance evidence required | Status |
|---|---|---|---|
| P6-01 | Monitoring | Admin own school; assigned supervisor only; no answer keys; read-only polling | PENDING |
| P6-02 | Heartbeat | Offline/stale/reconnect; no false cheating classification | PENDING |
| P6-03 | Supervisor | Block/unblock and time extension; audit; limits; concurrent submission | PENDING |
| P6-04 | Finalizer | Deadline and idempotent terminal transition; worker retry | PENDING |
| P6-05 | Evaluation | Five automatic types; essay pending; blank and partial credit; pinned versions | PENDING |
| P6-06 | Evaluation failure | Submission preserved; atomic evaluation; controlled retry | PENDING |
| P6-07 | Essay | Assignment authorization, rubric, revision conflict, regrade audit | PENDING |
| P6-08 | Regular | Equal/type/individual weighting; exact rounding; idempotency; regrade revision | PENDING |
| P6-09 | Cohort | All matching sessions; separate school/period/package/version/revision; no practice | PENDING |
| P6-10 | Cohort readiness | Draft blocks; cancelled/no-main excluded; invalid duplicate fails closed | PENDING |
| P6-11 | Item analysis | Full/partial/blank counts, mean, difficulty, SD, undefined correlation | PENDING |
| P6-12 | Research | ERBS-v1 synthetic fixtures; alpha=1; no forced mean 50; invalid matrix rejected | PENDING |
| P6-13 | Research isolation | Local/testing only; no schedule; no official score write; stale input/idempotency | PENDING |
| P6-14 | Publication | READY regular only; admin authorization; fresh preview; atomic snapshots | PENDING |
| P6-15 | Student results | Own result only; unpublished/stale/disabled show_result denied; no internals | PENDING |
| P6-16 | Recalculation | Whole cohort; unchanged idempotency; rollback on failure | PENDING |
| P6-17 | Republication | Previous ID and reason required; old snapshots immutable; concurrent retry | PENDING |
| P6-18 | History | School-scoped admin; previous scores preserved; no student access | PENDING |
| P6-19 | Integration | Submit → finalize → evaluate → grade → calculate → publish → student → regrade → stale → republish | PENDING |
| P6-20 | Security | Cross-school IDs; role changes; CSRF; private media; no raw answer leakage | PENDING |
| P6-21 | Operations | Scheduler overlap, lock order, rollback, worker restart, MySQL concurrency | PENDING |
| P6-22 | Performance | 500 participant scenario; monitoring and publication latency; no production claim | PENDING |
| P6-23 | Regression | Full SQLite and MySQL suites, Node tests, Vite build | PENDING |
| P6-24 | Structural | MonitoringScoringContractTest; command/schema/route checks | PENDING |

## Execution protocol

Use Codex with Laravel Boost MCP for source and runtime inspection and Playwright MCP for browser QA. Verify connected tools and dedicated test database before executing. Use synthetic fixtures only. Never run destructive migrations, test workers or browser actions on production. Record exact commit, database driver, command, exit code, actual counts, assertions, and evidence paths. For browser cases record role, steps, expected/actual, screenshot where useful, and defect ID. Do not treat MCP connectivity as test success. If a tool is unavailable, record blocker and use verified local CLI where appropriate.

Commands for final QA (not now): php artisan test --filter=MonitoringScoringContractTest; php artisan test --filter=test_publication; php artisan test --filter=test_result_history; full PHP suite on each configured isolated database; node --test; npm run build. Confirm actual database identity using existing testing configuration before any RefreshDatabase test. No assumed test totals. Include all prior batches and QA backlog.

## Release gates

Client approval of publication/republication policies and scoring scale; official VN formula or approved alternative; psychometric validation if IRT is required; real concurrency/load, security and UAT; all critical defects resolved. Research-only ERBS-v1 remains disabled for official scoring. No production readiness declaration.

## Batch 7.1 — Exam Result Reporting QA Handoff

All cases below remain PENDING until actual QA evidence is recorded.

| ID | Skenario | Expected |
|---|---|---|
| R71-01 | Admin aktif buka form | 200, no-store, tanpa nilai |
| R71-02 | Publikasi regular READY | Nilai persis snapshot terbaru |
| R71-03 | Belum publikasi | Tidak ada nilai |
| R71-04 | Regrade tanpa publikasi ulang | Laporan tidak tersedia |
| R71-05 | Recalculate dan republish | Revisi baru saja |
| R71-06 | Snapshot berbeda dari ledger | Fail closed |
| R71-07 | Cross-school scope | Tidak ada data tenant lain |
| R71-08 | Guest, guru, siswa, inactive | Ditolak sesuai kontrak middleware |
| R71-09 | Research mode | Tidak ada nilai resmi |
| R71-10 | Scope tidak lengkap/invalid | Validasi |
| R71-11 | Lebih dari 50 peserta | Pagination tanpa duplikasi |
| R71-12 | Nama mengandung HTML | Escaped |
| R71-13 | Request berulang | Tidak ada perubahan ledger/publikasi |
| R71-14 | Cohort berubah saat request | Konsistensi school lock |
| R71-15 | Nama akun berubah | Nama saat ini, nilai tetap |
| R71-16 | Cohort besar | Ukur latency, memory, lock contention |
| R71-17 | Hasil siswa dan history existing | Tidak berubah |
| R71-18 | UI mobile admin/dark mode | Layout dapat digunakan |

| ID | Acceptance | Status |
|---|---|---|
| R72-01 | Admin aktif, form kosong, no-store | PENDING |
| R72-02 | READY lintas sesi, count sesuai cohort | PENDING |
| R72-03 | Empat kategori eksklusif, total tiap butir = peserta | PENDING |
| R72-04 | Kredit 1, 0.5, 0, blank: mean 37.50% | PENDING |
| R72-05 | Semua enam tipe soal dan kredit parsial | PENDING |
| R72-06 | Pending essay/session/evaluation: tidak ada laporan | PENDING |
| R72-07 | No eligible, absen, practice, cancelled | PENDING |
| R72-08 | Regrade: laporan baru, nilai resmi tidak berubah | PENDING |
| R72-09 | Cross-school scope dan role unauthorized ditolak | PENDING |
| R72-10 | Invalid cell/alignment fail closed | PENDING |
| R72-11 | Tidak ada kunci, jawaban individual atau identitas | PENDING |
| R72-12 | Tidak ada write pada ledger atau publikasi | PENDING |
| R72-13 | Scope invalid dan error response | PENDING |
| R72-14 | Cohort besar dan lock contention | PENDING |
| R72-15 | Mobile, dark mode, navigasi dan escaping | PENDING |
| R72-16 | Compare aggregate dengan calculator Batch 6.7 | PENDING |
| R72-17 | Integrasi statistik lanjutan setelah source contract verified | PENDING |
| R72-18 | Regression laporan nilai dan publikasi | PENDING |

| ID | Skenario | Expected | Status |
|---|---|---|---|
| R72A-01 | READY cohort | Statistik persis output calculator existing | PENDING |
| R72A-02 | Cohort tidak READY | Tidak ada statistik | PENDING |
| R72A-03 | Satu inspeksi cohort | Tidak ada hasil campuran; fingerprint diverifikasi service existing | PENDING |
| R72A-04 | Manifest misaligned atau ID duplikat | Fail closed | PENDING |
| R72A-05 | Semua kredit konstan | Korelasi undefined tampil — | PENDING |
| R72A-06 | Partial credit dan blank | Kategori dan statistik sesuai kontrak existing | PENDING |
| R72A-07 | Regrade bersamaan | Snapshot konsisten | PENDING |
| R72A-08 | Cross-school dan non-admin | Tidak ada kebocoran | PENDING |
| R72A-09 | Report berulang | Tidak ada perubahan nilai atau ledger | PENDING |
| R72A-10 | Dark mode dan tabel lebar | UI dapat digunakan | PENDING |
| R72A-11 | Cohort besar | Ukur latency/memory/lock contention | PENDING |
| R72A-12 | Regression | Laporan agregat dan publikasi tetap berfungsi | PENDING |

## Batch 7.3 — Excel Report Export
All cases PENDING until actual evidence is recorded.

| ID | Scenario | Expected | Status |
|---|---|---|---|
| R73-01 | Official READY report >50 participants | All rows exactly once, matches service | PENDING |
| R73-02 | Publication revision changes | Latest valid revision only | PENDING |
| R73-03 | Unpublished or stale publication | No workbook | PENDING |
| R73-04 | Analysis READY six types | All rows and metrics match UI | PENDING |
| R73-05 | Analysis not READY | 409, no workbook | PENDING |
| R73-06 | Null correlation | Empty numeric cell and reason | PENDING |
| R73-07 | Negative and zero correlation | Distinct numeric values | PENDING |
| R73-08 | Percentages and decimals | Numeric types and correct formats | PENDING |
| R73-09 | Name starts =,+,-,@ or contains HTML | Literal text, no formulas | PENDING |
| R73-10 | Guest/teacher/student/inactive | Denied | PENDING |
| R73-11 | Cross-school and invalid scope | Denied, no leaked rows | PENDING |
| R73-12 | Repeated export | No DB mutation | PENDING |
| R73-13 | Regrade during export | Consistent point-in-time report | PENDING |
| R73-14 | Workbook opened by Excel/LibreOffice and reader | Valid XLSX, metadata correct | PENDING |
| R73-15 | Headers, cache, filename | Attachment, private no-store | PENDING |
| R73-16 | Writer failure/disconnect/crash | No partial success; private temp cleanup policy | PENDING |
| R73-17 | Maximum bounded cohort and concurrent downloads | Measure memory, latency, locks and throttle | PENDING |
| R73-18 | Existing report, publication and student flows | Regression unchanged | PENDING |

| ID | Skenario / expected | Status |
|---|---|---|
| R74-01 | Admin aktif own school, scheduled roster lengkap | PENDING |
| R74-02 | Individual ID terdaftar, satu kartu | PENDING |
| R74-03 | ID tidak terdaftar / lintas sekolah, 404 tanpa data | PENDING |
| R74-04 | Sesi tenant lain, 404 | PENDING |
| R74-05 | Guest, guru, siswa, inactive ditolak | PENDING |
| R74-06 | Draft/cancelled, 409 | PENDING |
| R74-07 | Roster kosong, 404 | PENDING |
| R74-08 | Roster duplicate/orphan/wrong role, fail closed | PENDING |
| R74-09 | Nama HTML dan karakter Unicode escaped | PENDING |
| R74-10 | Tidak ada password/token/answer key | PENDING |
| R74-11 | GET berulang tidak mengubah database | PENDING |
| R74-12 | Cache-Control private no-store | PENDING |
| R74-13 | Jadwal UTC ditampilkan WIB dengan benar | PENDING |
| R74-14 | A4 1/2/3/odd roster, kartu tidak terpotong | PENDING |
| R74-15 | Nama panjang, print preview Chrome/Edge, Save as PDF | PENDING |
| R74-16 | 500/2000 peserta, memory/latency, >2000 ditolak | PENDING |
| R74-17 | Role/sesi berubah saat request, lock order dan consistency | PENDING |
| R74-18 | Navigation, mobile, Ctrl+P/CSP, throttle, regression admission | PENDING |

| ID | Skenario | Expected | Status |
|---|---|---|---|
| R75-01 | Sekolah kosong | Semua count nol, persentase tidak tersedia | PENDING |
| R75-02 | Dua sekolah | Hanya record sekolah actor | PENDING |
| R75-03 | Guru/siswa | Tidak ada analytics admin; direct access ditolak | PENDING |
| R75-04 | Admin nonaktif | Ditolak | PENDING |
| R75-05 | Master data | Count sesuai definisi aktif/nonaktif dan arsip | PENDING |
| R75-06 | Status sesi | Count per status dan total benar | PENDING |
| R75-07 | Attempt prepared/practice | Masuk denominator, bukan terkumpul | PENDING |
| R75-08 | Submitted dan auto submitted | Keduanya dihitung terkumpul | PENDING |
| R75-09 | Satu siswa beberapa attempt | Count attempt, bukan siswa unik | PENDING |
| R75-10 | Publikasi beberapa revisi | Versi dihitung sekali | PENDING |
| R75-11 | Publikasi stale | Tidak diklaim sebagai hasil valid terkini | PENDING |
| R75-12 | Unpublished/research | Tidak ada nilai individual atau output research | PENDING |
| R75-13 | Navigasi | Tiga route menuju halaman benar | PENDING |
| R75-14 | Read-only | Tidak ada perubahan database | PENDING |
| R75-15 | Dark mode/mobile/accessibility | Grafik terbaca dan tidak overflow | PENDING |
| R75-16 | Data besar dan concurrent update | Latensi terukur, count operasional tidak diklaim snapshot atomik | PENDING |
| R75-17 | Regression dashboard | Fitur lama admin/guru/siswa tetap berjalan | PENDING |
| R75-18 | Middleware/cache | Tidak bocor data saat logout atau ganti sekolah | PENDING |

## Batch 7.6 — Final System Settings

All cases PENDING until actual evidence is recorded.

| ID | Scenario | Expected |
|---|---|---|
| R76-01 | Active Admin opens hub | Own school and navigation shown |
| R76-02 | Guest opens hub | Existing authentication denial |
| R76-03 | Teacher/student opens hub | Denied; dashboard link absent |
| R76-04 | Inactive Admin | Existing account middleware denies |
| R76-05 | Cross-school request | No other school's identity/configuration |
| R76-06 | Existing settings GET/PATCH | Existing validation and persistence unchanged |
| R76-07 | Branding upload valid/invalid | Existing validation and controlled serving preserved |
| R76-08 | License mutation attempt by Admin | Denied; license unchanged |
| R76-09 | Expired license / ongoing attempt | Existing policy preserved |
| R76-10 | Academic calendar navigation | Correct existing module |
| R76-11 | Session and report navigation | Correct existing routes and authorization |
| R76-12 | Repeated hub reads | No business data mutation |
| R76-13 | Dashboard all roles | Existing cards and analytics preserved |
| R76-14 | Responsive and dark mode | Readable and accessible |
| R76-15 | Per-exam rules and historical data | Unchanged |
| R76-16 | Private caching and secret exposure | Existing private middleware; no secrets in hub |

## Batch 7.7 — UI/UX Refinement
All cases PENDING until actual evidence is recorded.

| ID | Scenario | Expected | Status |
|---|---|---|---|
| R77-01 | Admin report staff layout | Sidebar, title, branding and content render | PENDING |
| R77-02 | Analysis staff layout | All advanced metrics visible | PENDING |
| R77-03 | Dark mode | Readable inputs, tables, feedback and links | PENDING |
| R77-04 | Mobile 360px and desktop | No page overflow; wide table scrolls | PENDING |
| R77-05 | Keyboard navigation | Visible focus, table region scrollable | PENDING |
| R77-06 | Invalid scope | Validation feedback, no sensitive data | PENDING |
| R77-07 | Empty or stale report | Clear unavailable state, no export link | PENDING |
| R77-08 | Report pagination | Scope preserved, correct numbering | PENDING |
| R77-09 | Excel links | Correct scope, all rows, no page filter | PENDING |
| R77-10 | Cross-report navigation | Scope preserved | PENDING |
| R77-11 | Undefined correlation | Dash, not zero | PENDING |
| R77-12 | Teacher dashboard | No obsolete placeholders; existing links work | PENDING |
| R77-13 | Student dashboard and exam | No regression, timer and autosave intact | PENDING |
| R77-14 | Admin dashboard | Settings and analytics unchanged | PENDING |
| R77-15 | Unauthorized access | Existing role and tenant protection intact | PENDING |
| R77-16 | Client UI copy audit | No internal scoring implementation details | PENDING |
| R77-17 | Full role visual audit | All forms, tables, print, login and error states | PENDING |
| R77-18 | Accessibility audit | Contrast, labels, focus, zoom and screen reader | PENDING |

## Batch 7.8 — Reporting & Finishing Integration

| ID | Scenario | Expected | Status |
|---|---|---|---|
| R78-01 | Admin navigation dashboard to settings/report/analysis | All links resolve and correct layout | PENDING |
| R78-02 | Teacher/student direct admin URL access | Denied, no school data leaked | PENDING |
| R78-03 | Cross-school report/export/card scope | Denied consistently | PENDING |
| R78-04 | Report versus XLSX for same stable scope | All rows and values agree | PENDING |
| R78-05 | Analysis versus XLSX | Counts, rounding and undefined states agree | PENDING |
| R78-06 | Regrade and stale publication | Report/export fail closed until valid publication | PENDING |
| R78-07 | Recalculation and republication | Latest valid revision displayed; history retained | PENDING |
| R78-08 | Scheduled roster and card print | Correct participants, no secrets | PENDING |
| R78-09 | Dashboard aggregate reconciliation | Counts match documented definitions | PENDING |
| R78-10 | Settings hub navigation and existing mutations | No duplicate settings or cross-school mutation | PENDING |
| R78-11 | Report pagination, scope navigation and export | Scope preserved; all export rows present | PENDING |
| R78-12 | Empty, invalid and unavailable scopes | Safe, understandable feedback | PENDING |
| R78-13 | Route middleware parity and caching | Role, active account, tenant and private cache controls verified | PENDING |
| R78-14 | Export formula injection, rate limits and temp cleanup | Safe spreadsheet and bounded resources | PENDING |
| R78-15 | Concurrent report/export/regrade | No mixed invalid snapshots or unauthorized data | PENDING |
| R78-16 | Responsive, dark mode, keyboard and print | Usable across supported roles and devices | PENDING |
| R78-17 | Phase 1–7 regression | Existing functionality preserved | PENDING |
| R78-18 | QA inventory reconciliation | All requirements and prior handoffs mapped to evidence | PENDING |

Metadata diagnostic evidence is separate from these runtime cases. Consolidate all Phase 1–7 handoffs at the start of Phase 8; missing cases must be recovered, not marked passed.