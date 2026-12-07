CBT final QA execution plan
Environment gate (execute in Phase 8, not now)
- Inspect phpunit.xml, phpunit.mysql.xml, tests/TestCase.php, docs/QA_AUTOMATION.md and DECISIONS.md. Verify effective environment, database URL override and config cache without printing secrets. SQLite must be testing/:memory:; MySQL testing must be loopback and db_cbt_system_testing, account restricted to that schema. Verify SELECT DATABASE() using the actual test connection. Never run RefreshDatabase against operational data.
- Browser instance: dedicated local URL, separate E2E schema (proposed db_cbt_system_e2e), restricted account, dedicated storage, cache, session, queue and scheduler, fake mail, no external integration. Confirm web process and worker use same isolated environment. Do not use existing production or development school data. No migrate:fresh until target and authorization verified. Backup before destructive QA actions. No shared-schema parallel workers.
- Use separate browser contexts per role and school; same-context second tab for conflict tests. Use synthetic credentials supplied locally, never in Git, screenshots or tool output. Redact cookies, tokens, passwords, answer keys and personal information. Browser runner starts one worker; parallelism requires independent fixtures and schemas.
- Capture tool inventory: Codex terminal, Laravel Boost MCP (schema/connection metadata if available), Playwright MCP (browser actions), optional Playwright Test in Phase 8 after approval. Existing QA_AUTOMATION.md documents unavailable application_info/list_routes in earlier session; recheck, fallback to php artisan about --only=environment --json and php artisan route:list --json. MCP connection/demo is not QA PASS. Do not install dependencies in F.8.
Fixture specification (design only)
Use deterministic run ID QA-`<timestamp>`{=html}-`<commit>`{=html}. Resolve IDs from actual factory/UI results; never hardcode DB IDs. Use existing factories, validation and import templates; no direct insertion to bypass lifecycle. Create setup through UI for main journey, reusable factory fixture for independent negative cases after verifying current schema. Reset only isolated run data. Record IDs and cleanup in local evidence manifest.
  Alias                   Fixture                                                                                     Purpose
  SCH-A / SCH-B           Two active synthetic schools, distinct codes; second school same-looking names              Tenant isolation

  ADM-A/B                 Active admin per school; inactive admin clone                                               Role, stale actor

  G-A1/A2/B               Assigned teacher, unassigned teacher, foreign teacher                                       Assignment and supervisor boundaries

  C-A1/A2/B               Two classes A, one B; active year/semester; two subjects                                    Roster and assignment

  S-A1..A5/B1             Five A students, one B; synthetic unique NISN; A5 absent                                    Cross-session, ownership, absence

  Q1..Q6                  Single choice, multiple choice, category, matching, short answer, essay                     All six types; full/partial/zero/blank; use supported credit settings

  MEDIA                   Small synthetic PNG, table, formula, shared stimulus, unsafe markup sample                  Private media, sanitization

  IMPORT                  Download actual Excel/Word templates; valid rows, duplicate/invalid rows, embedded image    Preview, commit, rollback

  P-A                     Active exam period; regular package and response package, distinct published versions       Two methods; no cross-version mixing

  SES-A1/A2               Same response package/version/revision in two nonoverlapping sessions; A1/A2 and A3/A4/A5   Cohort across sessions; A5 absent

  SES-R                   Regular package with known 100% answer fixture; separate schedule                           Regular 100.00 regression

  SES-ALT                 Separate session with practice disabled, alternate timing/navigation settings               Optional practice and rule variants
NEG                     Draft, cancelled, unpublished, hidden-result, foreign and stale revision fixtures           Fail closed
Choose session windows relative to actual server clock; record timezone and UTC. For deadline tests use PHPUnit time travel, or short valid QA windows and actual waiting; do not change production clock. Use actual minimum durations from validation. Ensure total practice+main fits session. For multi-subject session add two different subjects and verify order, not invented exact subject start times. Keep golden matrix package separate from six-type UI package if needed to make credits exact.
Independent mathematical oracle
Response matrix for four eligible students across two sessions, two equally configured items with normalized credits:

  Student     Item 1   Item 2   Expected score
  A1               1        1           800.00
A2               1        0           472.73
A3               0        1           527.27
A4               1        0           472.73

Means 3/4 and 1/2; weights 5/4 and 3/2; total 11/4. Expected A2/A4 = 472.73, A3 = 527.27 (200 + 600 × 5/11 or 6/11). A5 absent excluded. Add separate all-zero/all-one, ties, partial, half-up boundary, malformed and maximum-size cases; use independent rational arithmetic, not production calculator as oracle. No claim formal IRT or UTBK equivalence; no forced mean; no equating versions.
Main journey and evidence matrix
All rows PENDING. Each row requires actual evidence; variants must individually pass. Browser = Playwright MCP or approved runner; CLI = PHPUnit/Node/terminal; manual = human observation.
  ID                Actor / action                                                                     Expected                                                                          Evidence / tool
  E01               Admin login, branding, license, active year/semester, subjects/classes             Correct school identity, quota and validation                                     Browser screenshots + CLI

  E02               Admin create teachers, assignments, reset password, student Excel preview/commit   Correct roster, invalid/duplicate denied, rollback atomic                         Browser + DB counts

  E03               Guru assigned subject, create six types and partial credit, preview/edit           Correct saved content; unassigned/foreign denied                                  Browser + CLI

  E04               Guru rich text, private image, table, math, stimulus, Word/Excel import            Rendered correctly; invalid import no partial write; pinned version protected     Browser + CLI

  E05               Admin period, packages, both methods, timing/navigation, tolerance, publish        Valid version pinned, invalid config rejected                                     Browser + CLI

  E06               Admin sessions, multi-subject order, roster, supervisor, token                     Correct assignment and readiness; schedule conflict denied                        Browser + CLI

  E07               Admin/student card period, class filter, individual and bulk                       Same schedule, no secrets, foreign denied; >2000 list test                       Browser print + CLI

  E08               Student login, dashboard, own schedule, desktop/mobile, token/admission            Own session only; unsupported device/token rejected                               Browser + manual device

  E09               Student practice enabled then main; separate disabled fixture                      Required default; disabled skip valid, no practice in scoring                     Browser + CLI

  E10               Student answer six types, navigate/flag, timer, reload                             Saved answers, configured navigation, server deadline                             Browser + Node/CLI

  E11               Offline/reconnect, duplicate request, second tab, fullscreen exit/visibility       Idempotent save, heartbeat, tolerance and recovery per rules                      Browser + Node + manual

  E12               Admin/assigned supervisor monitor, block/unblock, extend, recover                  Authorized only, audit trail, no answer keys, unassigned denied                   Separate contexts + CLI

  E13               Student submit and timeout, finalizer retry                                        One terminal transition, completion state, no duplicate submit                    Browser + CLI

  E14               Automatic evaluation, essay rubric, regrade, invalid grading                       Five auto types, essay pending until graded, audit and conflict guard             Browser + CLI

  E15               Admin inspect before all sessions finish; calculate after ready                    Early denied, absent/practice excluded, exact cohort and method                   CLI + browser

  E16               Regular score and response golden matrix                                           100.00 regular; response independent oracle, exact rounding, immutable run        CLI + DB metadata

  E17               Preview, publish, repeat, history                                                  Confirmation/fingerprint, idempotency, snapshot and revision                      Browser + CLI

  E18               Report, analysis, Excel, pagination, scope links, dashboard                        Latest valid values, same export rows, correct statistics, no formula injection   Browser + workbook inspection

  E19               Student result before/after publish, hidden and foreign                            No unauthorized values; own latest, unavailable state and back link               Browser + CLI

  E20               Regrade, stale result, recalculate, republish with reason                          Old snapshot immutable, stale denied, latest revision consistent                  Browser + CLI

  E21               Guest, inactive, changed role, cross-school IDs, CSRF, media/export                Correct deny/redirect, no-store, no leakage, no unauthorized mutation             CLI + browser

  E22               Dark mode, navigation, empty/error states, keyboard, labels                        All roles consistent; no internal scoring terms in client UI                      Browser + manual

  E23               MySQL races, worker retry, lock order, rollback, scheduler overlap                 No duplicates, no lost writes, recoverable failures                               CLI multi-process

  E24               Load 500 participants, catalog >2000, cohort cap boundary                         Measure latency/memory/error rates; no overflow or data leak                      CLI/load; thresholds approved before run
E25               Backup/restore, deployment rehearsal, HTTPS, queue/scheduler, UAT                  Restore isolated copy, verify integrity, operational and client signoff           Phase 8 manual/CLI
Traceability --- F.5 groups
Historical audit IDs preserved. Each row is a planning mapping, not acceptance. See F.5 FINAL for exact assertions and variants; if mapping incomplete, add child cases without dropping source IDs.
  Source ID         Feature                                             Journey           Status
  A02               Identitas dan branding sekolah                      E01               PENDING

  A03               Lisensi dan kuota                                   E01               PENDING

  A04               Tahun ajaran                                        E01               PENDING

  A05               Semester                                            E01               PENDING

  A06               Mata pelajaran                                      E01               PENDING

  A07               Kelas                                               E01               PENDING

  A08               Akun guru dan reset password                        E02               PENDING

  A09               Penugasan guru                                      E02               PENDING

  A10               Akun siswa dan enrollment                           E02               PENDING

  A11               Import siswa Excel preview commit rollback          E02               PENDING

  A12               Bank soal akses admin                               E03               PENDING

  A13               Periode ujian                                       E05               PENDING

  A14               Paket ujian                                         E05               PENDING

  A15               Versi dan publikasi paket                           E05               PENDING

  A16               Aturan waktu dan navigasi                           E05               PENDING

  A17               Aturan toleransi pelanggaran                        E05               PENDING

  A18               Sesi dan penjadwalan                                E06               PENDING

  A19               Roster kelas dan peserta                            E06               PENDING

  A20               Penugasan pengawas                                  E06               PENDING

  A21               Token dan akses                                     E06               PENDING

  A22               Kartu per periode individual dan bulk               E07               PENDING

  A23               Monitoring progres dan heartbeat                    E12               PENDING

  A24               Pengawasan pelanggaran                              E12               PENDING

  A25               Pemulihan akses                                     E12               PENDING

  A26               Koreksi uraian                                      E14               PENDING

  A27               Penilaian reguler                                   E16               PENDING

  A28               Pilihan penilaian alternatif dan guard resmi        E16               PENDING

  A29               Kesiapan cohort lintas sesi                         E15               PENDING

  A30               Publikasi hasil                                     E17               PENDING

  A31               Hitung ulang dan revisi                             E20               PENDING

  A32               Riwayat publikasi                                   E20               PENDING

  A33               Laporan nilai dan pagination                        E18               PENDING

  A34               Analisis jawaban dan statistik                      E18               PENDING

  A35               Export Excel nilai                                  E18               PENDING

  A36               Export Excel analisis                               E18               PENDING

  A37               Pengaturan akhir                                    E01               PENDING

  G01               Dashboard                                           E22               PENDING

  G02               Akses mata pelajaran kelas siswa sesuai penugasan   E03               PENDING

  G03               Bank soal CRUD dan versi                            E03               PENDING

  G04               Empat tipe objektif termasuk PG kategori            E03               PENDING

  G05               Partial credit                                      E03               PENDING

  G06               Short answer                                        E03               PENDING

  G07               Essay                                               E03               PENDING

  G08               Preview soal                                        E03               PENDING

  G09               Rich text dan sanitasi                              E04               PENDING

  G10               Gambar privat                                       E04               PENDING

  G11               Tabel dan rumus                                     E04               PENDING

  G12               Stimulus bersama                                    E04               PENDING

  G13               Import Excel soal                                   E04               PENDING

  G14               Import Word soal                                    E04               PENDING

  G15               Proteksi versi terpakai                             E04               PENDING

  G16               Monitoring sesi ditugaskan                          E12               PENDING

  G17               Pelanggaran dan recovery sesuai wewenang            E12               PENDING

  G18               Koreksi jawaban tertulis                            E14               PENDING

  G19               Akses laporan sesuai requirement                    E21               PENDING

  S01               Login dan dashboard                                 E08               PENDING

  S02               Jadwal sesi sendiri                                 E08               PENDING

  S03               Kartu periode sendiri dan cetak                     E07               PENDING

  S04               Pembatasan perangkat                                E08               PENDING

  S05               Token bila diwajibkan                               E08               PENDING

  S06               Admission dan aturan sesi                           E08               PENDING

  S07               Latihan bila tersedia                               E09               PENDING

  S08               Ujian utama enam tipe soal                          E10               PENDING

  S09               Timer server                                        E10               PENDING

  S10               Navigasi dan flag                                   E10               PENDING

  S11               Autosave dan idempotensi                            E11               PENDING

  S12               Heartbeat dan reconnect                             E11               PENDING

  S13               Pelanggaran dan toleransi                           E11               PENDING

  S14               Pemulihan akses                                     E12               PENDING

  S15               Submit manual dan timeout                           E13               PENDING

  S16               Status selesai dan cegah submit ulang               E13               PENDING

  S17               Hasil resmi sendiri dan revisi terbaru              E19               PENDING

  X01               Login logout dan session                            E08               PENDING

  X02               Role middleware dan akun nonaktif                   E21               PENDING

  X03               Tenant isolation seluruh CRUD                       E21               PENDING

  X04               Tenant isolation media dan export                   E21               PENDING

  X05               CSRF dan validasi input                             E21               PENDING

  X06               FK unique dan integritas sekolah                    E23               PENDING

  X07               Transaksi dan concurrency                           E23               PENDING

  X08               Audit trail dan riwayat                             E20               PENDING

  X09               Dark mode layout navigasi                           E22               PENDING

  X10               Empty error dan forbidden states                    E22               PENDING

  X11               Data privacy dan no-store                           E21               PENDING

  X12               Konsistensi alur ujian sampai laporan               E20               PENDING

  X13               Dokumentasi dan coverage test                       E25               PENDING
X14               Import PDF soal sebagai kebutuhan lanjutan          E04               DEFERRED
F.6 requirement index
Retain original requirement status as historical; current acceptance pending except explicitly deferred. Review each source row against journey and F.7 changes.
  ID                      Requirement                                                               Acceptance
  R01                     Satu sekolah awal                                                         PENDING / verify source scope

  R02                     Multi-sekolah tahap berikut                                               PENDING / verify source scope

  R03                     Admin, Guru/pengawas, Siswa                                               PENDING / verify source scope

  R04                     Kesulitan otomatis dari respons                                           PENDING / verify source scope

  R05                     Bobot lebih tinggi untuk soal banyak salah                                PENDING / verify source scope

  R06                     Gabungan sesi relevan dalam periode sama                                  PENDING / verify source scope

  R07                     Koreksi dan skoring setelah seluruh peserta selesai                       PENDING / verify source scope

  R08                     Skor menyerupai UTBK                                                      PENDING / verify source scope

  R09                     PG kategori                                                               PENDING / verify source scope

  R10                     Partial credit fleksibel                                                  PENDING / verify source scope

  R11                     PG, multiple response, menjodohkan, short answer, essay selain kategori   PENDING / verify source scope

  R12                     Aturan waktu per ujian                                                    PENDING / verify source scope

  R13                     Aturan perpindahan per ujian                                              PENDING / verify source scope

  R14                     Toleransi pelanggaran dapat diatur                                        PENDING / verify source scope

  R15                     Fullscreen dan pelanggaran umum CBT                                       PENDING / verify source scope

  R16                     Komputer/laptop dengan pemeriksaan browser                                PENDING / verify source scope

  R17                     Operator bebas mengatur jumlah ujian/mapel dalam sesi                     PENDING / verify source scope

  R18                     Ujian berurutan tanpa kembali                                             PENDING / verify source scope

  R19                     Latihan aktif default, opsi nonaktif boleh                                PENDING / verify source scope

  R20                     Import soal Excel                                                         PENDING / verify source scope

  R21                     Import Word diprioritaskan                                                PENDING / verify source scope

  R22                     Import PDF opsional bila memungkinkan                                     DEFERRED

  R23                     Import siswa Excel dan master data                                        PENDING / verify source scope

  R24                     Autosave, recovery, timer, submit                                         PENDING / verify source scope

  R25                     Monitoring, koreksi, laporan, Excel                                       PENDING / verify source scope

  R26                     Dua pilihan penilaian                                                     PENDING / verify source scope

  R27                     Hasil resmi siswa melalui portal                                          PENDING / verify source scope

  R28                     Kartu per periode, siswa cetak sendiri, admin bulk/kelas                  PENDING / verify source scope

  R29                     Laporan untuk pengguna yang diberi akses dashboard Admin                  PENDING / verify source scope

  R30                     Format kartu bebas dirancang                                              PENDING / verify source scope

  R31                     UI profesional tanpa istilah internal                                     PENDING / verify source scope
R32                     Isolasi, role, privasi                                                    PENDING / verify source scope
Backlog consolidation
  Backlog   Remediation              Gate
  F5-01     F.7.2/F.7.6              E19/E20
F5-02     F.7.5                    E15--E20/E23/E24
F5-03     F.7.1/F.7.6 + recovery   E21/E23
F5-04     F.7.3                    E07/E24
F5-05     F.7.4                    E08/E11
F5-06     F.8 consolidation        All source IDs reconciled
F5-07     PDF optional             DEFERRED, not a release blocker
F5-08     Performance              E24

All remediation acceptance remains PENDING. Historical P6-14 regular-only and older formula approval gates are superseded in scope by F.6/F.7.5, not deleted. Preserve research isolation. F.6 client accepts browser checks; fullscreen cannot be guaranteed physically. No new report role; admin dashboard authorized access only.
Evidence protocol
Use local directory outside repo, e.g. C:\cbt{=tex}-qa-evidence<run-id>. Each case record: source IDs, commit, run ID, environment/driver, role alias, fixture IDs (synthetic), tool/version, preconditions, steps, expected, actual, status, exit code, screenshot/trace/log path, defect ID, cleanup. No secrets. PASS only with evidence for every variation. FAIL actual mismatch; BLOCKED missing prerequisite; PENDING unexecuted; DEFERRED approved out-of-scope. Never turn a failing test green by weakening assertions. Defects P0 data leak/corruption, P1 critical workflow failure, P2 degraded feature, P3 cosmetic; stop on P0 and preserve evidence. Retest fixes on new commit and affected regressions. Record separate UAT signoff