# CBT — Final Feature Audit Report F.5

Snapshot `ce93b3375424467d0fad86df8d57209c6a0c1f46` — 7 Desember 2026.

## 1. Keputusan penutupan

F.5 ditutup sebagai **audit statis dan perencanaan perbaikan**, bukan
acceptance aplikasi. F.6 dapat dimulai setelah dokumen disimpan. Phase 8
tetap HOLD sampai F.7/F.8 selesai. Tidak ada kode aplikasi diubah. Tidak
ada runtime PASS. Arsip ZIP dibuka kembali, CRC diperiksa (tidak ada
error), source diekstrak ke direktori sementara. Laporan awal dan deep
dibaca kembali; lampiran mempertahankan pemetaan evidence lama, bukan
mengklaim seluruh pemetaan diperiksa ulang secara manual. Angka historis
276 lint dan 839 nama test berasal dari laporan sebelumnya, bukan
eksekusi baru. Git evidence mencatat F.4 ce93b33, F.2 ecb0b6c dan F.3
02237de. Requirement primer klien dan database aktual belum tersedia.

## 2. Review semantik terarah (pemeriksaan ulang aktual)

- `app/Services/Exams/ResultPublicationService.php:25–55,75–114`:
  kandidat wajib READY dan regular; score terbaru dan watermark essay
  diperiksa. Publish memeriksa ulang calculator UNCHANGED, fingerprint,
  previous ID, alasan revisi; snapshot dan rows dalam transaksi. Ini
  mendukung kontrak publikasi, bukan bukti race-free. Metode alternatif
  resmi belum operasional (F5-02).
- `ResultPublicationService.php:204–235`: hasil siswa disaring
  school/student/attempt, latest revision, show_result, fingerprint dan
  score row.
  `resources/views/student/exam-sessions/completion.blade.php` hanya
  status dan navigasi sesi; tidak ada tautan hasil. F5-01 terkonfirmasi
  pada completion. Tambahkan discovery hasil tanpa membuka nilai sebelum
  publikasi.
- `routes/web.php:764–774`: route hasil auth-only, export memakai
  school.context/account.active/role/private.no-cache.
  `ResultPublicationAccess::requireRole` tetap memeriksa aktif, role,
  school_id. Ini gap parity, bukan bukti kebocoran. Preview dan
  studentResult memakai actor awal setelah lock sekolah, berbeda dengan
  publish/report yang membaca actor fresh; race perubahan akun perlu
  test dan penyelarasan, bukan klaim exploit.
- `PeriodParticipantCardController::index` memanggil cards tanpa student
  filter. `PeriodParticipantCardService::cards` membatasi 2000 anggota
  dan memberi 409 dengan pesan pilih individual. Karena daftar index
  sendiri gagal sebelum link individual ditampilkan, alur pemilihan
  individual melalui UI pada periode \>2000 terputus secara
  deterministik bila kondisi itu tercapai. Endpoint print individual
  tetap ada. F5-04 diperluas; A22 tetap PARTIAL (gap kapasitas dan
  filter kelas). Batas 20000 rows/exams juga perlu diuji. Service
  memaksa studentId actor untuk role student, join sekolah pada
  roster/users/classes/versions/packages/subjects; controller menolak
  student override. Tidak menyimpulkan keamanan runtime.
- `ExamResultReportController::__invoke` memvalidasi ID positif,
  normalize prefix, hanya memanggil report bila lengkap; pagination 50,
  private no-store. `ResultScopeOptions::forAdmin` join school pada
  period/package/version, hanya published dengan published_at; normalize
  membuang suffix salah. Query catalog tidak memiliki cap/pagination:
  risiko skala, bukan bug terbukti. Pertahankan direct full scope dan
  export.

### Assertion yang dibaca langsung

| Test                                                                                                     | Assertion aktual                                                                                      | Batas coverage                                                     |
|----------------------------------------------------------------------------------------------------------|-------------------------------------------------------------------------------------------------------|--------------------------------------------------------------------|
| `tests/Support/ResultPublicationCases.php::test_publication_requires_finished_cohort_and_existing_score` | 422 sebelum selesai dan tanpa score; count publication/score 0                                        | Belum membuktikan multi-session atau browser                       |
| `test_publication_snapshot_and_idempotency`                                                              | dua publish redirect; satu snapshot, satu row, score 100, actor benar; show_result=0 menghasilkan 404 | Jalur positif siswa show_result=1 perlu dipastikan pada suite lain |
| `test_publication_rejects_wrong_confirmation_and_roles`                                                  | fingerprint salah 422; guru/siswa 403; count publication dan results 0                                | Tidak mencakup perubahan akun bersamaan                            |
| `test_publication_interface_uses_scoped_named_options`                                                   | view, label, scope option; foreign admin options kosong; guru/siswa 403                               | Bukan interaksi browser                                            |
| `tests/Unit/ResultScopeOptionsTest.php::test_normalize_keeps_only_a_valid_catalog_prefix`                | tujuh assertSame untuk kosong, prefix, mismatch, lengkap, foreign, orphan version                     | Data sintetis; bukan query DB                                      |
| `tests/Feature/ExamAutosaveTest.php::test_sync_acknowledges_only_committed_answer_and_flag`              | JSON revision/position/flag, persisted answer, receipt count, private fingerprint/ack, belum submit   | Satu request, bukan concurrency nyata                              |
| `test_retry_same_request_does_not_write_again` / `test_stale_new_request_cannot_overwrite`               | replay tidak mengubah saved_at/revision; stale 409, jawaban lama utuh                                 | Request berurutan                                                  |
| `test_other_student_foreign_school_and_staff_cannot_sync`                                                | 404/403 dan receipt count 0                                                                           | Tambahkan assertion seluruh row jawaban dan revision tidak berubah |
| `test_recovery_preserves_answer_flag_position_clock_and_revokes_old_browser`                             | browser lama 403, posisi/flag/jawaban/deadline tetap, browser baru sync                               | Belum browser nyata                                                |
| `test_receipt_failure_rolls_back_answer_flag_position_and_revision`                                      | injected exception; jawaban null, flag false, posisi/revision awal, receipt 0                         | Bukan deadlock atau crash nyata                                    |

Test di atas dibaca, **tidak dijalankan**. Test lain pada lampiran
merupakan kandidat coverage, bukan assertion yang telah diaudit ulang.

## 3. Backlog final

| ID    | Prioritas | Tindakan                                                                                         | Acceptance / owner                                                                   |
|-------|-----------|--------------------------------------------------------------------------------------------------|--------------------------------------------------------------------------------------|
| F5-01 | P1        | Hubungkan hasil resmi siswa                                                                      | F.7; S17, X12; akses sendiri/latest/show_result, deny sebelum publish                |
| F5-02 | P1        | Konfirmasi formula resmi alternatif; pertahankan guard dan dua pilihan                           | F.6 klien; F.7 hanya setelah approval; A28, A29; golden dataset lintas sesi          |
| F5-03 | P1        | Selaraskan middleware hasil dan recheck actor                                                    | F.7; X02/X03/X11; role/tenant/nonaktif, no-store, race akun                          |
| F5-04 | P2        | Satukan alur kartu, filter kelas, daftar paginated terpisah dari print bulk, format sesuai klien | F.7; A22/S03; \>2000 individual tetap dapat dipilih, jadwal multi-sesi, deny foreign |
| F5-05 | P2        | Konfirmasi batas device detection browser                                                        | F.6/F.7; S04; mobile/desktop, spoofing limitation                                    |
| F5-06 | P2        | Konsolidasi QA dan traceability                                                                  | F.8/Phase 8; X13; seluruh ID evidence                                                |
| F5-07 | P3        | Import PDF hanya jika disetujui untuk release                                                    | F.6; X14; deferred bila scope lanjutan                                               |
| F5-08 | P2        | Uji skala catalog dan report serta lock sekolah                                                  | Phase 8; A33/A34/X07; ukur latency/memory, jangan ubah algoritma tanpa bukti         |

Tidak ada P0 terkonfirmasi pada pemeriksaan terarah ini; bukan jaminan
tidak ada P0. Risiko P0 (cross-tenant, kehilangan jawaban, manipulasi
nilai) wajib diuji sebelum release. F5-04 merupakan cacat alur
kondisional dalam kelompok PARTIAL, bukan kelompok BUG tambahan.
Klasifikasi kelompok dipertahankan agar baseline konsisten.

## 4. Matriks final dan acceptance mapping Phase 8

COMPLETE 0, PARTIAL 7, MISSING 1, DISCONNECTED 1, BUG 0, UNVERIFIED 78.
Semua acceptance berikut PENDING. ID adalah ID traceability, bukan nama
test existing. Jalankan feature/unit/JS sesuai modul, browser untuk alur
pengguna, MySQL nyata untuk constraint dan concurrency. Untuk setiap ID
simpan command, commit, fixture, expected/actual, status,
log/screenshot, issue bila gagal. Untuk fitur yang ditunda, simpan
keputusan scope, bukan PASS.

| ID  | Fitur                                             | Status       | Acceptance yang harus dibuktikan                                           |
|-----|---------------------------------------------------|--------------|----------------------------------------------------------------------------|
| A01 | Dashboard analytics                               | UNVERIFIED   | angka dashboard sama dengan fixture sekolah, tanpa data sekolah lain       |
| A02 | Identitas dan branding sekolah                    | UNVERIFIED   | ubah nama/logo; file invalid ditolak; logo sekolah lain tidak bocor        |
| A03 | Lisensi dan kuota                                 | UNVERIFIED   | kuota tepat batas dan kedaluwarsa; operasi ditolak tanpa row baru          |
| A04 | Tahun ajaran                                      | UNVERIFIED   | buat/aktifkan tahun; konflik periode ditolak                               |
| A05 | Semester                                          | UNVERIFIED   | semester sesuai tahun; aktivasi dan tanggal valid                          |
| A06 | Mata pelajaran                                    | UNVERIFIED   | CRUD mapel; duplikat dan foreign ID ditolak                                |
| A07 | Kelas                                             | UNVERIFIED   | CRUD kelas; relasi terpakai terlindungi                                    |
| A08 | Akun guru dan reset password                      | UNVERIFIED   | buat/reset guru; password hash dan login baru; role tetap                  |
| A09 | Penugasan guru                                    | UNVERIFIED   | assign/revoke guru; akses berubah sesuai assignment                        |
| A10 | Akun siswa dan enrollment                         | UNVERIFIED   | buat siswa/enrollment; NISN duplikat ditolak                               |
| A11 | Import siswa Excel preview commit rollback        | UNVERIFIED   | preview Excel tidak menulis; commit valid; rollback gagal                  |
| A12 | Bank soal akses admin                             | UNVERIFIED   | admin dapat mengakses bank sekolah sendiri; foreign ID ditolak             |
| A13 | Periode ujian                                     | UNVERIFIED   | periode tanggal valid dan scope tahun/semester                             |
| A14 | Paket ujian                                       | UNVERIFIED   | paket mapel dan periode benar; foreign ID ditolak                          |
| A15 | Versi dan publikasi paket                         | UNVERIFIED   | publish versi valid; versi terpakai tidak berubah                          |
| A16 | Aturan waktu dan navigasi                         | UNVERIFIED   | dua aturan waktu/navigasi diterapkan pada attempt                          |
| A17 | Aturan toleransi pelanggaran                      | UNVERIFIED   | toleransi 0 dan N memblokir tepat batas                                    |
| A18 | Sesi dan penjadwalan                              | UNVERIFIED   | jadwal UTC, durasi dan overlap benar                                       |
| A19 | Roster kelas dan peserta                          | UNVERIFIED   | roster snapshot dan split kelas tanpa duplikat                             |
| A20 | Penugasan pengawas                                | UNVERIFIED   | pengawas aktif satu sekolah; overlap ditolak                               |
| A21 | Token dan akses                                   | UNVERIFIED   | token benar/expired/rotated; tidak bocor                                   |
| A22 | Kartu per periode individual dan bulk             | PARTIAL      | satu kartu per periode; semua sesi; filter kelas; individual saat \>2000   |
| A23 | Monitoring progres dan heartbeat                  | UNVERIFIED   | progres/heartbeat sesuai attempt dan status offline                        |
| A24 | Pengawasan pelanggaran                            | UNVERIFIED   | tindakan pengawas sah; pelanggaran tercatat                                |
| A25 | Pemulihan akses                                   | UNVERIFIED   | recovery sah; browser lama ditolak; jawaban tetap                          |
| A26 | Koreksi uraian                                    | UNVERIFIED   | grade valid; batas kredit dan audit revisi                                 |
| A27 | Penilaian reguler                                 | UNVERIFIED   | nilai fixture berbobot cocok; revisi idempotent                            |
| A28 | Pilihan penilaian alternatif dan guard resmi      | PARTIAL      | metode alternatif tidak menerbitkan nilai tanpa formula disetujui          |
| A29 | Kesiapan cohort lintas sesi                       | UNVERIFIED   | dua sesi; belum tutup/essay belum dinilai tidak READY                      |
| A30 | Publikasi hasil                                   | UNVERIFIED   | preview/publish fingerprint; snapshot atomik; retry satu publikasi         |
| A31 | Hitung ulang dan revisi                           | UNVERIFIED   | recalc tidak auto publish; revisi lama utuh                                |
| A32 | Riwayat publikasi                                 | UNVERIFIED   | riwayat urut dan alasan revisi; foreign denied                             |
| A33 | Laporan nilai dan pagination                      | UNVERIFIED   | dropdown valid; 51+ peserta pagination; nilai sama snapshot                |
| A34 | Analisis jawaban dan statistik                    | UNVERIFIED   | statistik fixture full/partial/blank dan korelasi nullable                 |
| A35 | Export Excel nilai                                | UNVERIFIED   | Excel semua baris snapshot; string formula aman; foreign denied            |
| A36 | Export Excel analisis                             | UNVERIFIED   | Excel statistik sama UI; temp cleanup; foreign denied                      |
| A37 | Pengaturan akhir                                  | UNVERIFIED   | hub semua tautan valid dan konfigurasi tersimpan                           |
| G01 | Dashboard                                         | UNVERIFIED   | dashboard assignment sendiri dan empty state                               |
| G02 | Akses mata pelajaran kelas siswa sesuai penugasan | UNVERIFIED   | akses mapel/kelas sesuai assignment; revoke dan foreign denied             |
| G03 | Bank soal CRUD dan versi                          | UNVERIFIED   | CRUD bank dan versi; perubahan tidak merusak snapshot                      |
| G04 | Empat tipe objektif termasuk PG kategori          | UNVERIFIED   | empat tipe objektif; validasi jawaban masing-masing                        |
| G05 | Partial credit                                    | UNVERIFIED   | kredit penuh/parsial/nol sesuai konfigurasi                                |
| G06 | Short answer                                      | UNVERIFIED   | short answer validasi dan normalisasi sesuai aturan                        |
| G07 | Essay                                             | UNVERIFIED   | essay rubric dan manual grading                                            |
| G08 | Preview soal                                      | UNVERIFIED   | preview sama render siswa tanpa bocor kunci                                |
| G09 | Rich text dan sanitasi                            | UNVERIFIED   | HTML berbahaya disanitasi; format aman bertahan                            |
| G10 | Gambar privat                                     | UNVERIFIED   | media privat; akses role/attempt/foreign ditolak                           |
| G11 | Tabel dan rumus                                   | UNVERIFIED   | tabel dan rumus tampil di editor dan ujian                                 |
| G12 | Stimulus bersama                                  | UNVERIFIED   | stimulus bersama tetap terikat versi                                       |
| G13 | Import Excel soal                                 | UNVERIFIED   | Excel soal preview/commit/rollback termasuk gambar                         |
| G14 | Import Word soal                                  | UNVERIFIED   | Word soal preview/commit/rollback termasuk gambar                          |
| G15 | Proteksi versi terpakai                           | UNVERIFIED   | versi terpakai immutable; revisi baru terpisah                             |
| G16 | Monitoring sesi ditugaskan                        | UNVERIFIED   | monitor sesi ditugaskan; sesi lain ditolak                                 |
| G17 | Pelanggaran dan recovery sesuai wewenang          | UNVERIFIED   | tindakan pelanggaran/recovery hanya pengawas sah                           |
| G18 | Koreksi jawaban tertulis                          | UNVERIFIED   | grade jawaban tertulis sesuai assignment dan batas                         |
| G19 | Akses laporan sesuai requirement                  | UNVERIFIED   | akses laporan mengikuti keputusan klien; default deny                      |
| S01 | Login dan dashboard                               | UNVERIFIED   | login siswa dan dashboard; nonaktif ditolak                                |
| S02 | Jadwal sesi sendiri                               | UNVERIFIED   | hanya sesi roster sendiri; jadwal lokal benar                              |
| S03 | Kartu periode sendiri dan cetak                   | UNVERIFIED   | kartu sendiri semua sesi; student override ditolak                         |
| S04 | Pembatasan perangkat                              | PARTIAL      | mobile jelas ditolak; desktop valid; dokumentasikan spoofing               |
| S05 | Token bila diwajibkan                             | UNVERIFIED   | token benar/expired/rotated; rate limit                                    |
| S06 | Admission dan aturan sesi                         | UNVERIFIED   | admission waktu, roster, lisensi, browser binding                          |
| S07 | Latihan bila tersedia                             | UNVERIFIED   | latihan wajib jika ada; tidak masuk skor utama                             |
| S08 | Ujian utama enam tipe soal                        | UNVERIFIED   | enam tipe soal render/simpan tanpa kunci                                   |
| S09 | Timer server                                      | UNVERIFIED   | deadline server; refresh tidak reset; timeout tepat batas                  |
| S10 | Navigasi dan flag                                 | UNVERIFIED   | free/sequential; flag dan posisi resume benar                              |
| S11 | Autosave dan idempotensi                          | UNVERIFIED   | retry idempotent; stale conflict; rollback receipt                         |
| S12 | Heartbeat dan reconnect                           | UNVERIFIED   | offline/reconnect; heartbeat tidak mengubah jawaban                        |
| S13 | Pelanggaran dan toleransi                         | UNVERIFIED   | event dedup; toleransi tepat batas; offline bukan pelanggaran              |
| S14 | Pemulihan akses                                   | UNVERIFIED   | recovery mempertahankan jawaban/flag/deadline; browser lama ditolak        |
| S15 | Submit manual dan timeout                         | UNVERIFIED   | manual/timeout submit satu kali; scheduler tanpa browser                   |
| S16 | Status selesai dan cegah submit ulang             | UNVERIFIED   | completion terminal read-only; tidak bisa edit/submit ulang                |
| S17 | Hasil resmi sendiri dan revisi terbaru            | DISCONNECTED | tautan hasil sendiri; show_result off/ belum publish/stale/foreign ditolak |
| X01 | Login logout dan session                          | UNVERIFIED   | login/logout session rotation dan invalidation                             |
| X02 | Role middleware dan akun nonaktif                 | PARTIAL      | role dan akun nonaktif seluruh endpoint termasuk reporting                 |
| X03 | Tenant isolation seluruh CRUD                     | PARTIAL      | dua sekolah CRUD dan direct ID; tidak ada bocor atau write                 |
| X04 | Tenant isolation media dan export                 | UNVERIFIED   | media/export lintas sekolah ditolak; no-store                              |
| X05 | CSRF dan validasi input                           | UNVERIFIED   | CSRF request mutasi; payload invalid tidak menulis                         |
| X06 | FK unique dan integritas sekolah                  | UNVERIFIED   | MySQL FK composite dan unique menolak data inkonsisten                     |
| X07 | Transaksi dan concurrency                         | UNVERIFIED   | dua koneksi nyata autosave/submit/publish; rollback dan deadlock retry     |
| X08 | Audit trail dan riwayat                           | UNVERIFIED   | audit actor/waktu/revisi; data lama immutable                              |
| X09 | Dark mode layout navigasi                         | UNVERIFIED   | light/dark semua role; active menu dan keyboard                            |
| X10 | Empty error dan forbidden states                  | UNVERIFIED   | empty/invalid/403/404/409 tanpa stack trace                                |
| X11 | Data privacy dan no-store                         | UNVERIFIED   | cache header dan response tanpa token/kunci/PII asing                      |
| X12 | Konsistensi alur ujian sampai laporan             | PARTIAL      | E2E dua sesi dari master data sampai hasil siswa                           |
| X13 | Dokumentasi dan coverage test                     | PARTIAL      | semua ID punya test dan evidence aktual; handoff lengkap                   |
| X14 | Import PDF soal sebagai kebutuhan lanjutan        | MISSING      | PDF hanya jika scope disetujui; preview/rollback dan file invalid          |

## 5. Eksekusi Phase 8 (setelah F.8)

1.  Siapkan database testing terisolasi, dua sekolah sintetis, akun tiga
    role, dua sesi satu periode, enam tipe soal, fixture kredit parsial
    dan essay. Jangan gunakan data produksi.
2.  Jalankan `php artisan test`, `node --test`, `npm run build`; simpan
    exit code dan output. Cocokkan kandidat test lampiran dengan
    assertion dan tambahkan test yang belum ada. Jangan menganggap nama
    test sebagai coverage.
3.  E2E browser: admin master data → guru soal → admin
    paket/sesi/kartu/token → siswa admission/latihan/ujian → pengawas
    monitoring/recovery → grading → scoring → publikasi/report/export →
    siswa hasil. Gunakan konteks browser terpisah, bukan satu login
    bergantian untuk pengujian simultan.
4.  Jalankan negative paths dan tenant isolation, concurrency MySQL dua
    koneksi, load, recovery, backup/restore, security, UAT. F.8
    menentukan script dan target terukur; belum ada hasil.
5.  Release gate: P0/P1 selesai atau blocker dinyatakan, requirement
    disetujui, test evidence lengkap, rollback/deployment tervalidasi.
    Metode alternatif belum disetujui tidak boleh dinyatakan siap
    produksi.

## 6. F.6 — keputusan klien yang diperlukan

Formula/skala penilaian alternatif dan dataset referensi; akses laporan
guru; format kartu dan filter kelas; batas device detection; PDF awal
atau lanjutan; acceptance bisnis. Gunakan requirement primer bila
tersedia, bedakan keputusan klien dan asumsi developer.

## 7. Penyimpanan dan acceptance F.5

Simpan file ini sebagai `docs/F5_FEATURE_AUDIT_REPORT.md`. Lampiran di
bawah adalah laporan deep sebelumnya yang memuat baseline awal; bagian
1–7 di atas mengendalikan keputusan final jika ada perbedaan. Tidak
perlu commit ZIP atau source dump.

``` powershell
git status
git add docs/F5_FEATURE_AUDIT_REPORT.md
git diff --cached --stat
git diff --cached --check
git commit -m "Finalize static feature audit and Phase 8 acceptance mapping"
git push origin main
git status
```

Checklist: \[ \] dokumen disimpan; \[ \] backlog diterima; \[ \] runtime
PENDING dipahami; \[ \] commit/push berhasil; \[ \] lanjut F.6. Tidak
ada tahap audit tambahan F.5.

------------------------------------------------------------------------

# Lampiran evidence — laporan deep sebelumnya (historis)

# Feature Audit Report F.5 — Review statis lanjutan

Snapshot ce93b3375424467d0fad86df8d57209c6a0c1f46. Arsip diverifikasi
CRC dan setiap byte hasil ekstraksi dibandingkan kembali.

## Metode dan batas

87 kelompok dari laporan awal dipertahankan. Setiap kelompok di bawah
mempunyai pemetaan source aktual, deklarasi method, pemanggilan
controller, indikator guard, migration dan nama test yang dipilih. Ini
adalah ekstraksi statis terarah, bukan pembuktian semantik seluruh
cabang. Nama test dan constraint bukan bukti eksekusi. Pemetaan kandidat
dapat mencakup test modul yang tidak menguji fitur spesifik. Status awal
dipertahankan bila belum ada bukti cukup untuk mengubahnya. Tidak ada
runtime PASS.

## Matriks status

| ID  | Fitur                                             | Status       | Prioritas |
|-----|---------------------------------------------------|--------------|-----------|
| A01 | Dashboard analytics                               | UNVERIFIED   | —         |
| A02 | Identitas dan branding sekolah                    | UNVERIFIED   | —         |
| A03 | Lisensi dan kuota                                 | UNVERIFIED   | —         |
| A04 | Tahun ajaran                                      | UNVERIFIED   | —         |
| A05 | Semester                                          | UNVERIFIED   | —         |
| A06 | Mata pelajaran                                    | UNVERIFIED   | —         |
| A07 | Kelas                                             | UNVERIFIED   | —         |
| A08 | Akun guru dan reset password                      | UNVERIFIED   | —         |
| A09 | Penugasan guru                                    | UNVERIFIED   | —         |
| A10 | Akun siswa dan enrollment                         | UNVERIFIED   | —         |
| A11 | Import siswa Excel preview commit rollback        | UNVERIFIED   | —         |
| A12 | Bank soal akses admin                             | UNVERIFIED   | —         |
| A13 | Periode ujian                                     | UNVERIFIED   | —         |
| A14 | Paket ujian                                       | UNVERIFIED   | —         |
| A15 | Versi dan publikasi paket                         | UNVERIFIED   | —         |
| A16 | Aturan waktu dan navigasi                         | UNVERIFIED   | —         |
| A17 | Aturan toleransi pelanggaran                      | UNVERIFIED   | —         |
| A18 | Sesi dan penjadwalan                              | UNVERIFIED   | —         |
| A19 | Roster kelas dan peserta                          | UNVERIFIED   | —         |
| A20 | Penugasan pengawas                                | UNVERIFIED   | —         |
| A21 | Token dan akses                                   | UNVERIFIED   | —         |
| A22 | Kartu per periode individual dan bulk             | PARTIAL      | P2        |
| A23 | Monitoring progres dan heartbeat                  | UNVERIFIED   | —         |
| A24 | Pengawasan pelanggaran                            | UNVERIFIED   | —         |
| A25 | Pemulihan akses                                   | UNVERIFIED   | —         |
| A26 | Koreksi uraian                                    | UNVERIFIED   | —         |
| A27 | Penilaian reguler                                 | UNVERIFIED   | —         |
| A28 | Pilihan penilaian alternatif dan guard resmi      | PARTIAL      | P1        |
| A29 | Kesiapan cohort lintas sesi                       | UNVERIFIED   | —         |
| A30 | Publikasi hasil                                   | UNVERIFIED   | —         |
| A31 | Hitung ulang dan revisi                           | UNVERIFIED   | —         |
| A32 | Riwayat publikasi                                 | UNVERIFIED   | —         |
| A33 | Laporan nilai dan pagination                      | UNVERIFIED   | —         |
| A34 | Analisis jawaban dan statistik                    | UNVERIFIED   | —         |
| A35 | Export Excel nilai                                | UNVERIFIED   | —         |
| A36 | Export Excel analisis                             | UNVERIFIED   | —         |
| A37 | Pengaturan akhir                                  | UNVERIFIED   | P2        |
| G01 | Dashboard                                         | UNVERIFIED   | —         |
| G02 | Akses mata pelajaran kelas siswa sesuai penugasan | UNVERIFIED   | —         |
| G03 | Bank soal CRUD dan versi                          | UNVERIFIED   | —         |
| G04 | Empat tipe objektif termasuk PG kategori          | UNVERIFIED   | —         |
| G05 | Partial credit                                    | UNVERIFIED   | —         |
| G06 | Short answer                                      | UNVERIFIED   | —         |
| G07 | Essay                                             | UNVERIFIED   | —         |
| G08 | Preview soal                                      | UNVERIFIED   | —         |
| G09 | Rich text dan sanitasi                            | UNVERIFIED   | —         |
| G10 | Gambar privat                                     | UNVERIFIED   | —         |
| G11 | Tabel dan rumus                                   | UNVERIFIED   | —         |
| G12 | Stimulus bersama                                  | UNVERIFIED   | —         |
| G13 | Import Excel soal                                 | UNVERIFIED   | —         |
| G14 | Import Word soal                                  | UNVERIFIED   | —         |
| G15 | Proteksi versi terpakai                           | UNVERIFIED   | —         |
| G16 | Monitoring sesi ditugaskan                        | UNVERIFIED   | —         |
| G17 | Pelanggaran dan recovery sesuai wewenang          | UNVERIFIED   | —         |
| G18 | Koreksi jawaban tertulis                          | UNVERIFIED   | —         |
| G19 | Akses laporan sesuai requirement                  | UNVERIFIED   | P2        |
| S01 | Login dan dashboard                               | UNVERIFIED   | —         |
| S02 | Jadwal sesi sendiri                               | UNVERIFIED   | —         |
| S03 | Kartu periode sendiri dan cetak                   | UNVERIFIED   | —         |
| S04 | Pembatasan perangkat                              | PARTIAL      | P2        |
| S05 | Token bila diwajibkan                             | UNVERIFIED   | —         |
| S06 | Admission dan aturan sesi                         | UNVERIFIED   | —         |
| S07 | Latihan bila tersedia                             | UNVERIFIED   | —         |
| S08 | Ujian utama enam tipe soal                        | UNVERIFIED   | —         |
| S09 | Timer server                                      | UNVERIFIED   | —         |
| S10 | Navigasi dan flag                                 | UNVERIFIED   | —         |
| S11 | Autosave dan idempotensi                          | UNVERIFIED   | —         |
| S12 | Heartbeat dan reconnect                           | UNVERIFIED   | —         |
| S13 | Pelanggaran dan toleransi                         | UNVERIFIED   | —         |
| S14 | Pemulihan akses                                   | UNVERIFIED   | —         |
| S15 | Submit manual dan timeout                         | UNVERIFIED   | —         |
| S16 | Status selesai dan cegah submit ulang             | UNVERIFIED   | —         |
| S17 | Hasil resmi sendiri dan revisi terbaru            | DISCONNECTED | P1        |
| X01 | Login logout dan session                          | UNVERIFIED   | —         |
| X02 | Role middleware dan akun nonaktif                 | PARTIAL      | P1        |
| X03 | Tenant isolation seluruh CRUD                     | PARTIAL      | P1        |
| X04 | Tenant isolation media dan export                 | UNVERIFIED   | —         |
| X05 | CSRF dan validasi input                           | UNVERIFIED   | —         |
| X06 | FK unique dan integritas sekolah                  | UNVERIFIED   | —         |
| X07 | Transaksi dan concurrency                         | UNVERIFIED   | —         |
| X08 | Audit trail dan riwayat                           | UNVERIFIED   | —         |
| X09 | Dark mode layout navigasi                         | UNVERIFIED   | —         |
| X10 | Empty error dan forbidden states                  | UNVERIFIED   | —         |
| X11 | Data privacy dan no-store                         | UNVERIFIED   | —         |
| X12 | Konsistensi alur ujian sampai laporan             | PARTIAL      | P1        |
| X13 | Dokumentasi dan coverage test                     | PARTIAL      | P2        |
| X14 | Import PDF soal sebagai kebutuhan lanjutan        | MISSING      | P3        |

Ringkasan: {‘UNVERIFIED’: 78, ‘PARTIAL’: 7, ‘DISCONNECTED’: 1,
‘MISSING’: 1} \## Evidence per kelompok \### A01 — Dashboard analytics
Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/DashboardController.php`

``` text
L16: public function __invoke(
L25: $user = $request->user();
L28: $current = $calendar->current($school);
L31: 'licenseSummary' => $user->isAdmin()
L32: ? $licenses->summary($school)
L37: 'masterSummary' => $user->isAdmin()
L38: ? $catalog->summary(
L44: 'teacherSummary' => $user->isAdmin()
L45: ? $teachers->summary($school)
L48: 'teachingSummary' => $user->isTeacher()
L49: ? $assignments->summary($user)
L52: 'studentSummary' => $user->isAdmin()
L53: ? $students->summary($school)
L56: 'rosterCount' => $user->isTeacher()
L57: ? $students->teacherRoster($user)->count()
L60: 'studentEnrollment' => $user->isStudent()
L61: ? $students->currentEnrollment($user)
```

**Service/guard:**
`app/Services/Diagnostics/AdminDashboardAnalytics.php`

``` text
L14: public function __construct(private readonly ResultPublicationAccess $access) {}
L16: public function summarize(User $actor): array
L19: $fresh = User::query()->where('school_id', $school)->findOrFail($actor->id);
L22: $scoped = static fn (string $table) => DB::table($table)->where('school_id', $school);
```

**Test kandidat:** `tests/Feature/LayoutFoundationTest.php`

``` text
L29: public function test_admin_dashboard_uses_staff_layout(): void
L46: public function test_teacher_menu_is_restricted(): void
L63: public function test_student_dashboard_uses_student_layout(): void
L82: public function test_dashboard_menu_has_active_state(): void
L96: public function test_pending_modules_are_disabled(): void
```

**Route kandidat:**

``` text
L151: Route::get('/dashboard', DashboardController::class)
L586: Route::get('/dashboard', DashboardController::class)
L712: Route::get('/dashboard', DashboardController::class)
```

**Migration kandidat:** `2026_11_30_124859_create_schools_table.php`,
`2026_11_30_155306_add_branding_to_schools_table.php`

``` text
L11: Schema::create('schools', function (Blueprint $table) {
L14: $table->string('code', 50)->unique();
L23: Schema::dropIfExists('schools');
```

``` text
L11: Schema::table('schools', function (Blueprint $table) {
L19: Schema::table('schools', function (Blueprint $table) {
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### A02 — Identitas dan branding sekolah

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/Admin/SchoolSettingsController.php`

``` text
L16: public function edit(
L20: $school = $request->user()->school;
L26: 'licenseSummary' => $licenses->summary($school),
L30: public function update(
L34: $data = $request->validated();
L36: $branding->update(
L37: school: $request->user()->school,
L40: logo: $request->file('logo'),
L41: removeLogo: $request->boolean('remove_logo')
```

**Service/guard:** `app/Services/Schools/SchoolBrandingService.php`

``` text
L14: public function update(
L39: $oldPath = DB::transaction(
L40: function () use (
L48: ->lockForUpdate()
```

**Test kandidat:** `tests/Feature/SchoolSettingsTest.php`

``` text
L50: public function test_admin_can_open_school_settings(): void
L64: public function test_admin_can_update_school_branding(): void
L103: public function test_admin_can_upload_school_logo(): void
L138: public function test_replacing_logo_removes_old_file(): void
L173: public function test_admin_can_remove_school_logo(): void
L206: public function test_invalid_logo_file_is_rejected(): void
L229: public function test_admin_cannot_modify_protected_settings(): void
L276: public function test_teacher_and_student_cannot_manage_settings(): void
L300: public function test_operator_can_create_and_update_license(): void
L341: public function test_license_expiry_respects_school_timezone(): void
L392: public function test_unconfigured_license_is_not_active(): void
L417: public function test_student_quota_is_school_scoped(): void
L462: public function test_public_logo_is_school_scoped(): void
```

**Route kandidat:**

``` text
L187: SchoolSettingsController::class,
L192: SchoolSettingsController::class,
```

**Migration kandidat:**
`2026_11_30_155306_add_branding_to_schools_table.php`

``` text
L11: Schema::table('schools', function (Blueprint $table) {
L19: Schema::table('schools', function (Blueprint $table) {
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### A03 — Lisensi dan kuota

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/Admin/SchoolSettingsController.php`

``` text
L16: public function edit(
L20: $school = $request->user()->school;
L26: 'licenseSummary' => $licenses->summary($school),
L30: public function update(
L34: $data = $request->validated();
L36: $branding->update(
L37: school: $request->user()->school,
L40: logo: $request->file('logo'),
L41: removeLogo: $request->boolean('remove_logo')
```

**Service/guard:** `app/Services/Schools/LicenseService.php`

``` text
L11: public function summary(School $school): array
L67: public function allowsNewExam(School $school): bool
```

**Test kandidat:** `tests/Feature/SchoolSettingsTest.php`

``` text
L50: public function test_admin_can_open_school_settings(): void
L64: public function test_admin_can_update_school_branding(): void
L103: public function test_admin_can_upload_school_logo(): void
L138: public function test_replacing_logo_removes_old_file(): void
L173: public function test_admin_can_remove_school_logo(): void
L206: public function test_invalid_logo_file_is_rejected(): void
L229: public function test_admin_cannot_modify_protected_settings(): void
L276: public function test_teacher_and_student_cannot_manage_settings(): void
L300: public function test_operator_can_create_and_update_license(): void
L341: public function test_license_expiry_respects_school_timezone(): void
L392: public function test_unconfigured_license_is_not_active(): void
L417: public function test_student_quota_is_school_scoped(): void
L462: public function test_public_logo_is_school_scoped(): void
```

**Route kandidat:**

``` text
L187: SchoolSettingsController::class,
L192: SchoolSettingsController::class,
```

**Migration kandidat:**
`2026_11_30_155307_create_school_licenses_table.php`

``` text
L11: Schema::create('school_licenses', function (Blueprint $table) {
L14: $table->foreignId('school_id')
L15: ->unique()
L29: Schema::dropIfExists('school_licenses');
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### A04 — Tahun ajaran

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/Admin/AcademicYearController.php`

``` text
L16: public function __construct(
L21: private function school(Request $request): School
L23: $school = $request->user()->school;
L33: public function index(Request $request): View
L35: $school = $this->school($request);
L37: $filters = $request->validate([
L52: $years = $school->academicYears()
L79: public function create(Request $request): View
L81: $this->school($request);
L88: public function store(
L92: $this->school($request),
L93: $request->validated()
L101: public function edit(
L106: $this->school($request),
L110: $record->load([
L121: public function update(
L126: $this->school($request),
L127: $request->validated(),
L136: public function activate(
L141: $this->school($request),
L151: public function destroy(
L156: $this->school($request),
```

**Service/guard:** `app/Services/Academic/AcademicCalendarService.php`

``` text
L10: use Illuminate\Validation\ValidationException;
L14: public function year(
L22: public function semester(
L32: public function current(School $school): array
L51: private function mutate(
L55: return DB::transaction(function () use ($school, $callback) {
L57: ->lockForUpdate()
L64: public function saveYear(
L71: function (School $school) use ($data, $yearId) {
L87: throw ValidationException::withMessages([
L108: throw ValidationException::withMessages([
L120: throw ValidationException::withMessages([
L130: ->where(function ($query) use ($start, $end) {
L137: throw ValidationException::withMessages([
L144: $year->school_id = $school->id;
L159: public function activateYear(
L165: function (School $school) use ($yearId) {
L186: public function deleteYear(
L192: function (School $school) use ($yearId) {
L196: throw ValidationException::withMessages([
L203: throw ValidationException::withMessages([
L211: throw ValidationException::withMessages([
L219: throw ValidationException::withMessages([
L231: public function saveSemester(
L239: function (School $school) use ($yearId, $data, $semesterId) {
L258: throw ValidationException::withMessages([
L266: ->where('school_id', $school->id)
L276: throw ValidationException::withMessages([
L293: throw ValidationException::withMessages([
L301: $semester->school_id = $school->id;
L317: public function activateSemester(
L324: function (School $school) use ($yearId, $semesterId) {
L334: throw ValidationException::withMessages([
L351: public function deleteSemester(
L358: function (School $school) use ($yearId, $semesterId) {
```

**Test kandidat:** `tests/Feature/AcademicCalendarTest.php`

``` text
L82: public function test_admin_can_open_academic_year_pages(): void
L95: public function test_admin_can_create_and_update_year(): void
L140: public function test_search_and_status_filter_work(): void
L176: public function test_duplicate_and_overlapping_years_are_rejected(): void
L204: public function test_invalid_academic_year_dates_are_rejected(): void
L227: public function test_admin_can_create_and_update_semesters(): void
L306: public function test_invalid_semester_periods_are_rejected(): void
L343: public function test_year_activation_preserves_school_isolation(): void
L389: public function test_semester_activation_requires_active_year(): void
L435: public function test_year_cannot_exclude_existing_semester_dates(): void
L457: public function test_active_and_referenced_periods_cannot_be_deleted(): void
L499: public function test_inactive_periods_can_be_deleted(): void
L528: public function test_cross_school_resources_are_not_accessible(): void
L560: public function test_protected_fields_and_non_admin_access_are_rejected(): void
```

**Route kandidat:**

``` text
L203: AcademicYearController::class,
L208: AcademicYearController::class,
L213: AcademicYearController::class,
L218: AcademicYearController::class,
L223: AcademicYearController::class,
L228: AcademicYearController::class,
L233: AcademicYearController::class,
```

**Migration kandidat:**
`2026_11_30_161837_create_academic_years_table.php`

``` text
L11: Schema::create('academic_years', function (Blueprint $table) {
L14: $table->foreignId('school_id')
L27: $table->unique(['school_id', 'label']);
L29: $table->unique(['school_id', 'id']);
L31: $table->index(['school_id', 'is_active']);
L37: Schema::dropIfExists('academic_years');
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### A05 — Semester

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/Admin/SemesterController.php`

``` text
L16: public function __construct(
L21: private function school(Request $request): School
L23: $school = $request->user()->school;
L33: public function create(
L38: $this->school($request),
L48: public function store(
L53: $this->school($request),
L55: $request->validated()
L63: public function edit(
L68: $school = $this->school($request);
L82: public function update(
L88: $this->school($request),
L90: $request->validated(),
L99: public function activate(
L105: $this->school($request),
L116: public function destroy(
L122: $this->school($request),
```

**Service/guard:** `app/Services/Academic/AcademicCalendarService.php`

``` text
L10: use Illuminate\Validation\ValidationException;
L14: public function year(
L22: public function semester(
L32: public function current(School $school): array
L51: private function mutate(
L55: return DB::transaction(function () use ($school, $callback) {
L57: ->lockForUpdate()
L64: public function saveYear(
L71: function (School $school) use ($data, $yearId) {
L87: throw ValidationException::withMessages([
L108: throw ValidationException::withMessages([
L120: throw ValidationException::withMessages([
L130: ->where(function ($query) use ($start, $end) {
L137: throw ValidationException::withMessages([
L144: $year->school_id = $school->id;
L159: public function activateYear(
L165: function (School $school) use ($yearId) {
L186: public function deleteYear(
L192: function (School $school) use ($yearId) {
L196: throw ValidationException::withMessages([
L203: throw ValidationException::withMessages([
L211: throw ValidationException::withMessages([
L219: throw ValidationException::withMessages([
L231: public function saveSemester(
L239: function (School $school) use ($yearId, $data, $semesterId) {
L258: throw ValidationException::withMessages([
L266: ->where('school_id', $school->id)
L276: throw ValidationException::withMessages([
L293: throw ValidationException::withMessages([
L301: $semester->school_id = $school->id;
L317: public function activateSemester(
L324: function (School $school) use ($yearId, $semesterId) {
L334: throw ValidationException::withMessages([
L351: public function deleteSemester(
L358: function (School $school) use ($yearId, $semesterId) {
```

**Test kandidat:** `tests/Feature/AcademicCalendarTest.php`

``` text
L82: public function test_admin_can_open_academic_year_pages(): void
L95: public function test_admin_can_create_and_update_year(): void
L140: public function test_search_and_status_filter_work(): void
L176: public function test_duplicate_and_overlapping_years_are_rejected(): void
L204: public function test_invalid_academic_year_dates_are_rejected(): void
L227: public function test_admin_can_create_and_update_semesters(): void
L306: public function test_invalid_semester_periods_are_rejected(): void
L343: public function test_year_activation_preserves_school_isolation(): void
L389: public function test_semester_activation_requires_active_year(): void
L435: public function test_year_cannot_exclude_existing_semester_dates(): void
L457: public function test_active_and_referenced_periods_cannot_be_deleted(): void
L499: public function test_inactive_periods_can_be_deleted(): void
L528: public function test_cross_school_resources_are_not_accessible(): void
L560: public function test_protected_fields_and_non_admin_access_are_rejected(): void
```

**Route kandidat:**

``` text
L242: SemesterController::class,
L247: SemesterController::class,
L252: SemesterController::class,
L257: SemesterController::class,
L262: SemesterController::class,
L267: SemesterController::class,
```

**Migration kandidat:** `2026_11_30_161838_create_semesters_table.php`

``` text
L11: Schema::create('semesters', function (Blueprint $table) {
L14: $table->foreignId('school_id')
L29: $table->foreign([
L32: ])->references([
L38: $table->unique([
L43: $table->index([
L52: Schema::dropIfExists('semesters');
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### A06 — Mata pelajaran

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/Admin/SubjectController.php`

``` text
L16: public function __construct(
L21: private function school(Request $request): School
L23: $school = $request->user()->school;
L30: public function index(Request $request): View
L32: $school = $this->school($request);
L34: $filters = $request->validate([
L42: $records = $school->subjects()
L50: function ($query) use ($search) {
L51: $query->where(function ($query) use ($search) {
L76: public function create(Request $request): View
L78: $this->school($request);
L86: public function store(
L90: $this->school($request),
L91: $request->validated()
L102: public function edit(
L107: $this->school($request),
L117: public function update(
L122: $this->school($request),
L123: $request->validated(),
L135: public function destroy(
L140: $this->school($request),
```

**Service/guard:** `app/Services/Academic/MasterCatalogService.php`

``` text
L11: use Illuminate\Validation\ValidationException;
L15: private function mutate(
L19: return DB::transaction(function () use ($school, $callback) {
L21: ->lockForUpdate()
L28: public function subject(
L35: public function schoolClass(
L42: public function saveSubject(
L49: function (School $school) use ($data, $id) {
L66: throw ValidationException::withMessages([
L72: $subject->school_id = $school->id;
L87: public function deleteSubject(
L93: function (School $school) use ($id) {
L97: throw ValidationException::withMessages([
L105: throw ValidationException::withMessages([
L116: throw ValidationException::withMessages([
L128: public function saveSchoolClass(
L135: function (School $school) use ($data, $id) {
L148: throw ValidationException::withMessages([
L172: throw ValidationException::withMessages([
L179: $class->school_id = $school->id;
L195: public function deleteSchoolClass(
L201: function (School $school) use ($id) {
L205: throw ValidationException::withMessages([
L212: throw ValidationException::withMessages([
L220: throw ValidationException::withMessages([
L231: public function summary(
```

**Test kandidat:** `tests/Feature/MasterCatalogTest.php`

``` text
L104: public function test_admin_can_open_master_data_pages(): void
L120: public function test_admin_can_create_and_update_subject(): void
L163: public function test_duplicate_subject_code_is_school_scoped(): void
L188: public function test_invalid_and_protected_subject_fields_are_rejected(): void
L209: public function test_subject_must_be_inactive_before_deletion(): void
L237: public function test_subject_search_filter_and_pagination_are_scoped(): void
L288: public function test_admin_can_create_and_update_class(): void
L345: public function test_duplicate_class_is_scoped_by_grade_year_and_school(): void
L383: public function test_invalid_class_grade_and_foreign_year_are_rejected(): void
L406: public function test_class_cannot_be_moved_to_another_year(): void
L430: public function test_class_must_be_inactive_before_deletion(): void
L462: public function test_year_with_existing_class_cannot_be_deleted(): void
L481: public function test_class_search_and_year_filter_work(): void
L511: public function test_cross_school_master_resources_are_not_accessible(): void
```

**Route kandidat:**

``` text
L277: SubjectController::class,
L282: SubjectController::class,
L287: SubjectController::class,
L292: SubjectController::class,
L297: SubjectController::class,
L302: SubjectController::class,
```

**Migration kandidat:** `2026_11_30_163646_create_subjects_table.php`

``` text
L11: Schema::create('subjects', function (Blueprint $table) {
L14: $table->foreignId('school_id')
L25: $table->unique(['school_id', 'code']);
L27: $table->unique(['school_id', 'id']);
L29: $table->index(['school_id', 'is_active']);
L35: Schema::dropIfExists('subjects');
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### A07 — Kelas

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/Admin/SchoolClassController.php`

``` text
L16: public function __construct(
L21: private function school(Request $request): School
L23: $school = $request->user()->school;
L30: public function index(Request $request): View
L32: $school = $this->school($request);
L34: $filters = $request->validate([
L52: $school->academicYears()->findOrFail($yearId);
L55: $records = $school->schoolClasses()
L68: function ($query) use ($search) {
L69: $query->where(function ($query) use ($search) {
L70: $query->where(
L77: $query->orWhere(
L90: $query->orWhere(
L91: function ($query) use ($parts) {
L124: 'years' => $school->academicYears()
L130: public function create(Request $request): View
L132: $school = $this->school($request);
L138: 'years' => $school->academicYears()
L142: 'defaultYearId' => $school->academicYears()
L148: public function store(
L152: $this->school($request),
L153: $request->validated()
```

**Service/guard:** `app/Services/Academic/MasterCatalogService.php`

``` text
L11: use Illuminate\Validation\ValidationException;
L15: private function mutate(
L19: return DB::transaction(function () use ($school, $callback) {
L21: ->lockForUpdate()
L28: public function subject(
L35: public function schoolClass(
L42: public function saveSubject(
L49: function (School $school) use ($data, $id) {
L66: throw ValidationException::withMessages([
L72: $subject->school_id = $school->id;
L87: public function deleteSubject(
L93: function (School $school) use ($id) {
L97: throw ValidationException::withMessages([
L105: throw ValidationException::withMessages([
L116: throw ValidationException::withMessages([
L128: public function saveSchoolClass(
L135: function (School $school) use ($data, $id) {
L148: throw ValidationException::withMessages([
L172: throw ValidationException::withMessages([
L179: $class->school_id = $school->id;
L195: public function deleteSchoolClass(
L201: function (School $school) use ($id) {
L205: throw ValidationException::withMessages([
L212: throw ValidationException::withMessages([
L220: throw ValidationException::withMessages([
L231: public function summary(
```

**Test kandidat:** `tests/Feature/MasterCatalogTest.php`

``` text
L104: public function test_admin_can_open_master_data_pages(): void
L120: public function test_admin_can_create_and_update_subject(): void
L163: public function test_duplicate_subject_code_is_school_scoped(): void
L188: public function test_invalid_and_protected_subject_fields_are_rejected(): void
L209: public function test_subject_must_be_inactive_before_deletion(): void
L237: public function test_subject_search_filter_and_pagination_are_scoped(): void
L288: public function test_admin_can_create_and_update_class(): void
L345: public function test_duplicate_class_is_scoped_by_grade_year_and_school(): void
L383: public function test_invalid_class_grade_and_foreign_year_are_rejected(): void
L406: public function test_class_cannot_be_moved_to_another_year(): void
L430: public function test_class_must_be_inactive_before_deletion(): void
L462: public function test_year_with_existing_class_cannot_be_deleted(): void
L481: public function test_class_search_and_year_filter_work(): void
L511: public function test_cross_school_master_resources_are_not_accessible(): void
```

**Route kandidat:**

``` text
L311: SchoolClassController::class,
L316: SchoolClassController::class,
L321: SchoolClassController::class,
L326: SchoolClassController::class,
L331: SchoolClassController::class,
L336: SchoolClassController::class,
```

**Migration kandidat:**
`2026_11_30_163646_create_school_classes_table.php`

``` text
L11: Schema::create('school_classes', function (Blueprint $table) {
L14: $table->foreignId('school_id')
L28: $table->foreign([
L31: ])->references([
L37: $table->unique([
L43: $table->unique(['school_id', 'id']);
L45: $table->index([
L55: Schema::dropIfExists('school_classes');
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### A08 — Akun guru dan reset password

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/Admin/TeacherController.php`

``` text
L17: public function __construct(
L22: private function school(Request $request): School
L24: $school = $request->user()->school;
L31: public function index(Request $request): View
L33: $school = $this->school($request);
L35: $filters = $request->validate([
L43: $teachers = $school->teachers()
L47: function ($query) use ($search) {
L48: $query->where(function ($query) use ($search) {
L72: public function create(Request $request): View
L74: $this->school($request);
L81: public function store(
L85: $this->school($request),
L86: $request->validated()
L94: public function edit(
L98: $school = $this->school($request);
L105: $assignments = $record->teachingAssignments()
L122: 'subjects' => $school->subjects()
L127: 'semesters' => $school->semesters()
L133: 'classes' => $school->schoolClasses()
L143: public function update(
L148: $this->school($request),
```

**Service/guard:** `app/Services/Teachers/TeacherService.php`

``` text
L11: use Illuminate\Validation\ValidationException;
L16: public function teacher(
L23: public function save(
L29: return DB::transaction(function () use (
L35: ->lockForUpdate()
L56: throw ValidationException::withMessages([
L71: $teacher->school_id = $lockedSchool->id;
L108: throw ValidationException::withMessages([
L118: public function resetPassword(
L123: DB::transaction(function () use (
L129: ->lockForUpdate()
L144: private function revokeCredentials(User $teacher): void
L157: public function summary(School $school): array
```

**Test kandidat:** `tests/Feature/TeacherManagementTest.php`

``` text
L208: public function test_admin_can_open_teacher_pages(): void
L229: public function test_admin_can_create_teacher_with_hashed_password(): void
L273: public function test_admin_can_update_teacher_without_changing_password(): void
L311: public function test_teacher_email_is_globally_unique(): void
L340: public function test_invalid_credentials_and_protected_fields_are_rejected(): void
L388: public function test_password_reset_revokes_stored_sessions_and_remember_token(): void
L434: public function test_deactivated_teacher_cannot_login(): void
L471: public function test_teacher_management_rejects_other_schools_and_roles(): void
L510: public function test_teacher_list_search_filter_and_pagination_are_scoped(): void
L567: public function test_admin_can_create_teacher_assignment(): void
L604: public function test_duplicate_assignments_are_rejected_but_team_teaching_is_allowed(): void
L635: public function test_assignment_rejects_cross_school_resources(): void
L676: public function test_assignment_rejects_class_from_different_academic_year(): void
L695: public function test_assignment_rejects_inactive_teachers_subjects_and_classes(): void
```

**Route kandidat:**

``` text
L345: TeacherController::class,
L350: TeacherController::class,
L355: TeacherController::class,
L360: TeacherController::class,
L365: TeacherController::class,
L370: TeacherController::class,
```

**Migration kandidat:**
`2026_11_30_124934_add_identity_fields_to_users_table.php`

``` text
L18: Schema::table('users', function (Blueprint $table) {
L19: $table->foreignId('school_id')
L35: $table->unique(['school_id', 'nisn']);
L37: $table->index([
L53: Schema::table('users', function (Blueprint $table) {
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### A09 — Penugasan guru

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/Admin/TeacherAssignmentController.php`

``` text
L15: public function __construct(
L20: private function school(Request $request): School
L22: $school = $request->user()->school;
L29: public function store(
L34: $this->school($request),
L36: $request->validated()
L47: public function updateStatus(
L52: $school = $this->school($request);
L54: $request->validate([
L62: $request->boolean('is_active')
```

**Service/guard:** `app/Services/Teachers/TeacherAssignmentService.php`

``` text
L11: use Illuminate\Validation\ValidationException;
L15: public function __construct(
L20: private function resolveReferences(
L28: throw ValidationException::withMessages([
L39: throw ValidationException::withMessages([
L49: throw ValidationException::withMessages([
L64: throw ValidationException::withMessages([
L74: public function create(
L79: return DB::transaction(function () use (
L85: ->lockForUpdate()
L103: ->where('school_id', $lockedSchool->id)
L110: throw ValidationException::withMessages([
L119: $assignment->school_id = $lockedSchool->id;
L136: public function setStatus(
L142: DB::transaction(function () use (
L149: ->lockForUpdate()
L158: ->where('school_id', $lockedSchool->id)
L176: public function effective(User $teacher): Builder
L178: abort_unless(
L185: ->where('school_id', $teacher->school_id)
L189: ->whereHas('teacher', function ($query) {
L195: ->whereHas('school', function ($query) {
L199: ->whereHas('subject', function ($query) {
L203: ->whereHas('schoolClass', function ($query) {
L207: ->whereHas('academicYear', function ($query) {
L211: ->whereHas('semester', function ($query) {
L216: public function allows(
L229: public function summary(User $teacher): array
```

**Test kandidat:** `tests/Feature/TeacherManagementTest.php`

``` text
L208: public function test_admin_can_open_teacher_pages(): void
L229: public function test_admin_can_create_teacher_with_hashed_password(): void
L273: public function test_admin_can_update_teacher_without_changing_password(): void
L311: public function test_teacher_email_is_globally_unique(): void
L340: public function test_invalid_credentials_and_protected_fields_are_rejected(): void
L388: public function test_password_reset_revokes_stored_sessions_and_remember_token(): void
L434: public function test_deactivated_teacher_cannot_login(): void
L471: public function test_teacher_management_rejects_other_schools_and_roles(): void
L510: public function test_teacher_list_search_filter_and_pagination_are_scoped(): void
L567: public function test_admin_can_create_teacher_assignment(): void
L604: public function test_duplicate_assignments_are_rejected_but_team_teaching_is_allowed(): void
L635: public function test_assignment_rejects_cross_school_resources(): void
L676: public function test_assignment_rejects_class_from_different_academic_year(): void
L695: public function test_assignment_rejects_inactive_teachers_subjects_and_classes(): void
```

**Route kandidat:**

``` text
L375: TeacherAssignmentController::class,
L383: TeacherAssignmentController::class,
```

**Migration kandidat:**
`2026_11_30_171921_create_teacher_assignments_table.php`

``` text
L11: Schema::create('teacher_assignments', function (Blueprint $table) {
L14: $table->foreignId('school_id')
L28: $table->foreign(
L31: )->references(['school_id', 'id'])
L35: $table->foreign(
L38: )->references(['school_id', 'id'])
L42: $table->foreign(
L45: )->references(['school_id', 'id'])
L49: $table->foreign(
L52: )->references(['school_id', 'academic_year_id', 'id'])
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### A10 — Akun siswa dan enrollment

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/Teacher/StudentController.php`

``` text
L13: public function index(
L18: $teacher = $request->user();
L20: $classIds = $assignments->effective($teacher)
L23: $records = $students->teacherRoster($teacher)
```

**Service/guard:** `app/Services/Students/StudentService.php`

``` text
L17: use Illuminate\Validation\ValidationException;
L21: public function __construct(
L26: private function mutate(
L30: return DB::transaction(function () use ($school, $callback) {
L32: ->lockForUpdate()
L39: public function student(
L46: public function ensureCapacity(
L56: throw ValidationException::withMessages([
L63: throw ValidationException::withMessages([
L71: public function activeClasses(School $school): Builder
L74: ->where('school_id', $school->id)
L76: ->whereHas('academicYear', function ($query) {
L81: private function resolveClass(
L89: throw ValidationException::withMessages([
L98: private function ensureUniqueNisn(
L112: throw ValidationException::withMessages([
L118: public function create(
L124: function (School $school) use ($data) {
L139: $student->school_id = $school->id;
L166: public function update(
L173: function (School $school) use ($id, $data) {
L201: public function resetPassword(
L208: function (School $school) use ($id, $password) {
L219: private function revokeSessions(User $student): void
L229: public function place(
L236: function (School $school) use ($studentId, $classId) {
L256: private function placeWithinTransaction(
L262: ->where('school_id', $school->id)
L287: $enrollment->school_id = $school->id;
L303: public function currentEnrollment(
L307: ->where('school_id', $student->school_id)
L309: ->whereHas('academicYear', function ($query) {
L316: public function teacherRoster(
L324: ->where('school_id', $teacher->school_id)
L327: ->whereHas('enrollments', function ($query) use (
```

**Test kandidat:** `tests/Feature/StudentManagementTest.php`

``` text
L128: public function test_admin_can_open_student_pages(): void
L149: public function test_student_creation_preserves_nisn_and_allows_login(): void
L193: public function test_nisn_uniqueness_is_scoped_to_school(): void
L221: public function test_invalid_and_protected_student_fields_are_rejected(): void
L252: public function test_student_update_and_deactivation_preserve_password_hash(): void
L285: public function test_password_reset_revokes_student_sessions(): void
L319: public function test_unconfigured_and_expired_licenses_reject_new_students(): void
L344: public function test_inactive_students_still_consume_license_quota(): void
L370: public function test_class_transfer_preserves_enrollment_history(): void
L410: public function test_new_academic_year_preserves_previous_enrollment(): void
L449: public function test_inactive_or_foreign_classes_are_rejected(): void
L491: public function test_student_management_is_school_and_role_scoped(): void
L532: public function test_teacher_sees_only_students_in_effective_assigned_classes(): void
L602: public function test_class_with_enrollment_history_cannot_be_deleted(): void
```

**Route kandidat:**

``` text
L395: AdminStudentController::class,
L400: AdminStudentController::class,
L405: AdminStudentController::class,
L432: AdminStudentController::class,
L437: AdminStudentController::class,
L442: AdminStudentController::class,
L447: AdminStudentController::class,
L632: TeacherStudentController::class,
```

**Migration kandidat:**
`2026_12_01_130128_create_student_enrollments_table.php`

``` text
L11: Schema::create('student_enrollments', function (Blueprint $table) {
L14: $table->foreignId('school_id')
L31: $table->foreign(
L34: )->references(['school_id', 'id'])
L38: $table->foreign(
L41: )->references(['school_id', 'id'])
L45: $table->foreign(
L48: )->references(['school_id', 'academic_year_id', 'id'])
L52: $table->unique(
L59: 'se_current_unique'
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### A11 — Import siswa Excel preview commit rollback

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/Admin/StudentImportController.php`

``` text
L20: private function school(Request $request): School
L22: $school = $request->user()->school;
L29: public function index(
L34: $school = $this->school($request);
L43: 'license' => $licenses->summary($school),
L47: public function template(
L51: $this->school($request);
L53: return $this->download(
L54: $workbooks->template(),
L59: public function preview(
L63: $school = $this->school($request);
L65: $request->validate([
L75: $preview = $imports->preview(
L77: $request->user(),
L78: $request->session()->getId(),
L79: $request->file('file')->getRealPath()
L87: public function commit(
L91: $school = $this->school($request);
L94: $data = $request->validate([
L98: $contents = $imports->commit(
L100: $request->user(),
L101: $request->session()->getId(),
```

**Service/guard:** `app/Services/Students/StudentImportService.php`

``` text
L12: use Illuminate\Validation\ValidationException;
L18: public function __construct(
L24: private function key(string $token): string
L29: public function preview(
L113: } catch (ValidationException $exception) {
L133: 'school_id' => $school->id,
L149: throw ValidationException::withMessages([
L164: public function commit(
L175: throw ValidationException::withMessages([
L189: throw ValidationException::withMessages([
L194: abort_unless(
L195: (int) $payload['school_id'] === (int) $school->id
L201: $contents = DB::transaction(
L202: function () use ($school, $admin, $token, $payload) {
L204: ->lockForUpdate()
L207: abort_unless(
L223: throw ValidationException::withMessages([
L236: throw ValidationException::withMessages([
L262: throw ValidationException::withMessages([
L295: 'school_id' => $lockedSchool->id,
```

**Test kandidat:** `tests/Feature/StudentImportTest.php`

``` text
L187: public function test_admin_can_download_excel_template(): void
L208: public function test_valid_preview_and_commit_create_students_and_credentials_once(): void
L288: public function test_preview_rejects_duplicate_nisn_and_unknown_classes(): void
L311: public function test_numeric_nisn_and_formula_cells_are_rejected(): void
L342: public function test_preview_rejects_import_exceeding_license_quota(): void
L357: public function test_commit_rechecks_quota_after_preview(): void
L386: public function test_commit_rolls_back_all_rows_when_a_duplicate_appears(): void
L426: public function test_another_admin_cannot_commit_someone_elses_preview(): void
L450: public function test_commit_rejects_changed_academic_year(): void
```

**Route kandidat:**

``` text
L410: StudentImportController::class,
L415: StudentImportController::class,
L420: StudentImportController::class,
L426: StudentImportController::class,
```

**Migration kandidat:**
`2026_12_01_130128_create_student_imports_table.php`

``` text
L11: Schema::create('student_imports', function (Blueprint $table) {
L14: $table->foreignId('school_id')
L20: $table->uuid('token')->unique();
L26: $table->foreign(
L29: )->references(['school_id', 'id'])
L37: Schema::dropIfExists('student_imports');
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### A12 — Bank soal akses admin

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/QuestionBankController.php`

``` text
L18: public function __construct(
L23: private function routePrefix(User $user): string
L25: return $user->isAdmin()
L30: public function index(Request $request): View
L32: $actor = $request->user();
L34: $filters = $request->validate([
L50: Rule::enum(QuestionType::class),
L84: function ($query) use ($search) {
L85: $query->whereHas(
L87: function ($versionQuery) use ($search) {
L88: $versionQuery->where(
L89: function ($textQuery) use ($search) {
L123: 'routePrefix' => $this->routePrefix($actor),
L131: public function create(Request $request): View
L133: $actor = $request->user();
L146: 'routePrefix' => $this->routePrefix($actor),
L150: public function store(
L153: $actor = $request->user();
L157: $request->validated()
L162: $this->routePrefix($actor) . '.edit',
L168: public function edit(
L174: $actor = $request->user();
```

**Service/guard:** `app/Services/Questions/QuestionBankService.php`

``` text
L17: use Illuminate\Validation\ValidationException;
L21: public function __construct(
L26: private function authorizeActor(User $actor): void
L28: abort_unless(
L35: Gate::forUser($actor)->authorize(
L42: private function mutate(
L46: return DB::transaction(function () use ($actor, $callback) {
L48: ->lockForUpdate()
L49: ->findOrFail($actor->school_id);
L54: abort_unless(
L61: $this->authorizeActor($freshActor);
L67: public function availableSubjects(
L71: $this->authorizeActor($actor);
L74: ->where('school_id', $actor->school_id);
L91: public function visible(User $actor): Builder
L93: $this->authorizeActor($actor);
L96: ->where('school_id', $actor->school_id);
L111: public function find(
L124: public function createDraft(
L130: function (User $actor) use ($data) {
L136: throw ValidationException::withMessages([
L145: $question->school_id = $actor->school_id;
L157: $version->school_id = $question->school_id;
L183: public function updateDraftMetadata(
L190: function (User $actor) use ($id, $data) {
L196: ->lockForUpdate()
L200: throw ValidationException::withMessages([
L225: public function mutateDraft(
L233: function (User $actor) use ($id, $expectedVersionId, $callback) {
L238: ->lockForUpdate()
L242: throw ValidationException::withMessages([
L250: throw ValidationException::withMessages([
L269: public function revisePublished(User $actor, int $id, string $expected): Question
L271: return $this->mutate($actor, function (User $actor) use ($id, $expected) {
L273: $previous = $question->versions()->orderByDesc('version_number')->lockForUpdate()->firstOrFail();
```

**Test kandidat:** `tests/Feature/QuestionBankFoundationTest.php`

``` text
L228: public function test_admin_and_teacher_can_open_question_bank_pages(): void
L248: public function test_admin_can_create_drafts_for_all_six_question_types(): void
L300: public function test_admin_can_update_draft_metadata_without_creating_new_version(): void
L340: public function test_invalid_and_protected_question_fields_are_rejected(): void
L395: public function test_inactive_and_foreign_subjects_cannot_be_used_for_new_drafts(): void
L426: public function test_teacher_can_create_questions_only_for_effective_assigned_subjects(): void
L462: public function test_teacher_without_assignments_cannot_create_questions(): void
L485: public function test_teacher_can_only_view_and_edit_own_questions(): void
L541: public function test_revoking_assignment_removes_teacher_access_but_preserves_questions(): void
L581: public function test_semester_switch_restricts_question_access_without_deleting_history(): void
L614: public function test_admin_cannot_access_questions_from_another_school(): void
L658: public function test_students_cannot_access_question_bank_routes(): void
L697: public function test_question_search_filters_and_pagination_work(): void
L755: public function test_published_version_metadata_cannot_be_updated(): void
```

**Route kandidat:**

``` text
L458: QuestionBankController::class,
L463: QuestionBankController::class,
L468: QuestionBankController::class,
L473: QuestionBankController::class,
L478: QuestionBankController::class,
L642: QuestionBankController::class,
L647: QuestionBankController::class,
L652: QuestionBankController::class,
L657: QuestionBankController::class,
L662: QuestionBankController::class,
```

**Migration kandidat:**
`2026_12_03_071323_create_question_bank_tables.php`

``` text
L17: Schema::create('questions', function (Blueprint $table) {
L20: $table->foreignId('school_id')
L38: $table->foreign(
L41: )->references(['school_id', 'id'])
L45: $table->foreign(
L48: )->references(['school_id', 'id'])
L52: $table->unique(
L54: 'qb_school_subject_identity_unique'
L57: $table->index(
L62: $table->index(
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### A13 — Periode ujian

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/Admin/ExamPeriodController.php`

``` text
L13: public function __construct(private readonly ExamFoundationService $exams) {}
L15: public function index(Request $request): View
L17: $data = $request->validate(['q' => ['nullable','string','max:150'],
L21: $records = $this->exams->periods($request->user())
L23: ->when($q !== '', fn ($builder) => $builder->where(fn ($query) => $query
L25: ->when($state === 'open', fn ($builder) => $builder->whereNull('archived_at'),
L26: fn ($builder) => $builder->whereNotNull('archived_at'))
L31: public function create(Request $request): View
L33: $actor = $request->user();
L40: public function store(Request $request): RedirectResponse
L42: $period = $this->exams->createPeriod($request->user(), $request->all());
L46: public function edit(Request $request, int $period): View
L48: $period = $this->exams->periods($request->user())->with(['academicYear','semester'])->withCount('packages')->findOrFail($period);
L52: public function update(Request $request, int $period): RedirectResponse
L54: $this->exams->updatePeriod($request->user(), $period, $request->all());
L58: public function archive(Request $request, int $period): RedirectResponse
L60: $this->exams->archivePeriod($request->user(), $period, $request->all());
```

**Service/guard:** `app/Services/Exams/ExamFoundationService.php`

``` text
L9: use Illuminate\Validation\ValidationException;
L13: private function authorize(User $actor): void
L15: abort_unless($actor->isAdmin() && $actor->canAccessSchool(), 403);
L16: Gate::forUser($actor)->authorize('manageMasterData', $actor->school);
L19: private function mutate(User $actor, Closure $operation): mixed
L21: $this->authorize($actor);
L22: return DB::transaction(function () use ($actor, $operation) {
L23: $school = School::query()->lockForUpdate()->findOrFail($actor->school_id);
L26: $this->authorize($fresh);
L31: private function invalid(string $field, string $message): never
L33: throw ValidationException::withMessages([$field => $message]);
L37: public function periods(User $actor): Builder
L39: $this->authorize($actor);
L40: return ExamPeriod::query()->where('school_id', $actor->school_id);
L43: public function packages(User $actor): Builder
L45: $this->authorize($actor);
L46: return ExamPackage::query()->where('school_id', $actor->school_id);
L49: public function semesters(User $actor): Builder
L51: $this->authorize($actor);
L52: return Semester::query()->where('school_id', $actor->school_id);
L55: public function subjects(User $actor): Builder
L57: $this->authorize($actor);
L58: return Subject::query()->where('school_id', $actor->school_id)->where('is_active', true);
L61: private function periodRules(bool $creating): array
L70: 'school_id' => ['missing'],
L78: private function checkDates(Semester $semester, string $start, string $end): void
L85: public function createPeriod(User $actor, array $input): ExamPeriod
L87: return $this->mutate($actor, function (User $actor) use ($input) {
L96: $period->school_id = $actor->school_id;
L112: public function updatePeriod(User $actor, int $id, array $input): ExamPeriod
L114: return $this->mutate($actor, function (User $actor) use ($id, $input) {
L115: $period = $this->periods($actor)->lockForUpdate()->findOrFail($id);
L117: abort_if($period->revision !== (int) $data['revision'], 409, 'Data sudah berubah. Muat ulang halaman.');
L118: abort_if($period->isArchived(), 409, 'Periode sudah diarsipkan.');
L142: private function assertUsablePeriod(User $actor, ExamPeriod $period): void
```

**Test kandidat:** `tests/Feature/ExamFoundationTest.php`

``` text
L75: public function test_admin_routes_and_empty_pages(): void
L86: public function test_period_creation_uses_server_calendar_and_school(): void
L99: public function test_period_dates_must_fit_semester(): void
L106: public function test_period_rejects_bad_dates_and_code(): void
L112: public function test_duplicate_code_is_rejected_case_insensitively(): void
L119: public function test_overlapping_periods_with_distinct_codes_are_allowed(): void
L125: public function test_period_rejects_server_owned_fields(): void
L130: public function test_period_update_advances_revision(): void
L137: public function test_stale_period_and_missing_revision_are_rejected(): void
L146: public function test_period_identity_cannot_be_reassigned(): void
L151: public function test_empty_period_can_be_archived_with_confirmation(): void
L160: public function test_archived_period_blocks_updates_and_package_creation(): void
L168: public function test_package_creates_exactly_one_draft_version(): void
L177: public function test_nonempty_period_cannot_be_archived_or_have_dates_changed(): void
```

**Route kandidat:**

``` text
L522: Route::get('/', [ExamPeriodController::class, 'index'])->name('index');
L523: Route::get('/tambah', [ExamPeriodController::class, 'create'])->name('create');
L524: Route::post('/', [ExamPeriodController::class, 'store'])->name('store');
L525: Route::get('/{period}/edit', [ExamPeriodController::class, 'edit'])->whereNumber('period')->name('edit');
L526: Route::patch('/{period}', [ExamPeriodController::class, 'update'])->whereNumber('period')->name('update');
L527: Route::patch('/{period}/archive', [ExamPeriodController::class, 'archive'])->whereNumber('period')->name('archive');
```

**Migration kandidat:**
`2026_12_03_164654_create_exam_foundation_tables.php`

``` text
L10: Schema::create('exam_periods', function (Blueprint $table) {
L12: $table->foreignId('school_id')->constrained()->restrictOnDelete();
L23: $table->unique(['school_id', 'id'], 'ep_school_id_unique');
L24: $table->unique(['school_id', 'semester_id', 'code'], 'ep_sem_code_unique');
L25: $table->foreign(['school_id', 'academic_year_id'], 'ep_year_fk')
L26: ->references(['school_id', 'id'])->on('academic_years')->restrictOnDelete();
L27: $table->foreign(['school_id', 'academic_year_id', 'semester_id'], 'ep_sem_fk')
L28: ->references(['school_id', 'academic_year_id', 'id'])->on('semesters')->restrictOnDelete();
L29: $table->foreign(['school_id', 'created_by'], 'ep_creator_fk')
L30: ->references(['school_id', 'id'])->on('users')->restrictOnDelete();
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### A14 — Paket ujian

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/Admin/ExamPackageController.php`

``` text
L12: public function __construct(private readonly ExamFoundationService $exams) {}
L14: public function index(Request $request): View
L16: $actor = $request->user();
L17: $filters = $request->validate(['q'=>['nullable','string','max:150'], 'period_id'=>['nullable','integer','min:1']]);
L22: ->when($periodId !== null, fn ($builder) => $builder->where('exam_period_id', $periodId))
L23: ->when($q !== '', fn ($builder) => $builder->whereHas('latestVersion', fn ($v) => $v->where('title','like','%'.$q.'%')))
L28: public function create(Request $request): View
L30: $actor = $request->user();
L38: public function store(Request $request): RedirectResponse
L40: $package = $this->exams->createPackage($request->user(), $request->all());
L44: public function edit(Request $request, int $package): View
L46: $package = $this->exams->packages($request->user())->with(['period','subject','latestVersion'])->findOrFail($package);
L48: abort_unless($version, 404);
L52: public function update(Request $request, int $package): RedirectResponse
L54: $this->exams->updatePackage($request->user(), $package, $request->all());
```

**Service/guard:** `app/Services/Exams/ExamFoundationService.php`

``` text
L9: use Illuminate\Validation\ValidationException;
L13: private function authorize(User $actor): void
L15: abort_unless($actor->isAdmin() && $actor->canAccessSchool(), 403);
L16: Gate::forUser($actor)->authorize('manageMasterData', $actor->school);
L19: private function mutate(User $actor, Closure $operation): mixed
L21: $this->authorize($actor);
L22: return DB::transaction(function () use ($actor, $operation) {
L23: $school = School::query()->lockForUpdate()->findOrFail($actor->school_id);
L26: $this->authorize($fresh);
L31: private function invalid(string $field, string $message): never
L33: throw ValidationException::withMessages([$field => $message]);
L37: public function periods(User $actor): Builder
L39: $this->authorize($actor);
L40: return ExamPeriod::query()->where('school_id', $actor->school_id);
L43: public function packages(User $actor): Builder
L45: $this->authorize($actor);
L46: return ExamPackage::query()->where('school_id', $actor->school_id);
L49: public function semesters(User $actor): Builder
L51: $this->authorize($actor);
L52: return Semester::query()->where('school_id', $actor->school_id);
L55: public function subjects(User $actor): Builder
L57: $this->authorize($actor);
L58: return Subject::query()->where('school_id', $actor->school_id)->where('is_active', true);
L61: private function periodRules(bool $creating): array
L70: 'school_id' => ['missing'],
L78: private function checkDates(Semester $semester, string $start, string $end): void
L85: public function createPeriod(User $actor, array $input): ExamPeriod
L87: return $this->mutate($actor, function (User $actor) use ($input) {
L96: $period->school_id = $actor->school_id;
L112: public function updatePeriod(User $actor, int $id, array $input): ExamPeriod
L114: return $this->mutate($actor, function (User $actor) use ($id, $input) {
L115: $period = $this->periods($actor)->lockForUpdate()->findOrFail($id);
L117: abort_if($period->revision !== (int) $data['revision'], 409, 'Data sudah berubah. Muat ulang halaman.');
L118: abort_if($period->isArchived(), 409, 'Periode sudah diarsipkan.');
L142: private function assertUsablePeriod(User $actor, ExamPeriod $period): void
```

**Test kandidat:** `tests/Feature/ExamFoundationTest.php`

``` text
L75: public function test_admin_routes_and_empty_pages(): void
L86: public function test_period_creation_uses_server_calendar_and_school(): void
L99: public function test_period_dates_must_fit_semester(): void
L106: public function test_period_rejects_bad_dates_and_code(): void
L112: public function test_duplicate_code_is_rejected_case_insensitively(): void
L119: public function test_overlapping_periods_with_distinct_codes_are_allowed(): void
L125: public function test_period_rejects_server_owned_fields(): void
L130: public function test_period_update_advances_revision(): void
L137: public function test_stale_period_and_missing_revision_are_rejected(): void
L146: public function test_period_identity_cannot_be_reassigned(): void
L151: public function test_empty_period_can_be_archived_with_confirmation(): void
L160: public function test_archived_period_blocks_updates_and_package_creation(): void
L168: public function test_package_creates_exactly_one_draft_version(): void
L177: public function test_nonempty_period_cannot_be_archived_or_have_dates_changed(): void
```

**Route kandidat:**

``` text
L531: Route::get('/', [ExamPackageController::class, 'index'])->name('index');
L532: Route::get('/tambah', [ExamPackageController::class, 'create'])->name('create');
L533: Route::post('/', [ExamPackageController::class, 'store'])->name('store');
L534: Route::get('/{package}/edit', [ExamPackageController::class, 'edit'])->whereNumber('package')->name('edit');
L535: Route::patch('/{package}', [ExamPackageController::class, 'update'])->whereNumber('package')->name('update');
```

**Migration kandidat:**
`2026_12_03_164654_create_exam_foundation_tables.php`

``` text
L10: Schema::create('exam_periods', function (Blueprint $table) {
L12: $table->foreignId('school_id')->constrained()->restrictOnDelete();
L23: $table->unique(['school_id', 'id'], 'ep_school_id_unique');
L24: $table->unique(['school_id', 'semester_id', 'code'], 'ep_sem_code_unique');
L25: $table->foreign(['school_id', 'academic_year_id'], 'ep_year_fk')
L26: ->references(['school_id', 'id'])->on('academic_years')->restrictOnDelete();
L27: $table->foreign(['school_id', 'academic_year_id', 'semester_id'], 'ep_sem_fk')
L28: ->references(['school_id', 'academic_year_id', 'id'])->on('semesters')->restrictOnDelete();
L29: $table->foreign(['school_id', 'created_by'], 'ep_creator_fk')
L30: ->references(['school_id', 'id'])->on('users')->restrictOnDelete();
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### A15 — Versi dan publikasi paket

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/Admin/ExamLifecycleController.php`

``` text
L11: public function __construct(private readonly ExamFoundationService $foundation,
L13: public function publish(Request $request,int $package): RedirectResponse
L15: $this->lifecycle->publish($request->user(),$package,$request->all());
L18: public function revise(Request $request,int $package): RedirectResponse
L20: $this->lifecycle->revise($request->user(),$package,$request->all());
L23: public function index(Request $request,int $package): View
L25: $package=$this->foundation->packages($request->user())->with(['period','subject'])->findOrFail($package);
L26: $versions=$package->versions()->orderByDesc('version_number')->paginate(15);
L29: public function show(Request $request,int $package,int $version): View
L31: $package=$this->foundation->packages($request->user())->with(['period','subject'])->findOrFail($package);
L32: $version=$package->versions()->with(['targetClasses','questionAssignments.questionVersion.question',
```

**Service/guard:** `app/Services/Exams/ExamLifecycleService.php`

``` text
L6: use Illuminate\Validation\ValidationException;
L10: public function __construct(private readonly ExamFoundationService $foundation,
L13: private function request(array $input): array
L16: if ($unknown!==[]) throw ValidationException::withMessages(array_fill_keys($unknown,'Field tidak dapat diubah.'));
L20: public function publish(User $actor,int $id,array $input): ExamPackage
L30: public function revise(User $actor,int $id,array $input): ExamPackage
```

**Test kandidat:** `tests/Feature/ExamManagementIntegrationTest.php`

``` text
L255: public function test_lifecycle_routes_forms_and_history(): void
L264: public function test_publish_preserves_config_and_assignments_and_increments_revision(): void
L283: public function test_incomplete_package_and_missing_confirmation_are_rejected(): void
L289: public function test_corrupt_config_is_rejected_without_revision_change(): void
L299: public function test_missing_practice_is_rejected(): void
L304: public function test_missing_main_questions_are_rejected(): void
L309: public function test_composition_mismatch_blocks_publication(): void
L319: public function test_unpublished_question_reference_blocks_publication(): void
L325: public function test_corrupt_question_scoring_blocks_publication(): void
L331: public function test_overlap_and_noncontiguous_positions_block_publication(): void
L341: public function test_published_package_rejects_all_existing_write_routes(): void
L352: public function test_revision_copies_all_rows_and_old_version_remains_immutable(): void
L368: public function test_stale_publish_and_repeat_revision_are_rejected(): void
L380: public function test_history_is_scoped_to_package_school_and_role(): void
```

**Route kandidat:**

``` text
L555: Route::post('/{package}/publish', [ExamLifecycleController::class, 'publish'])->whereNumber('package')->name('publish');
L556: Route::post('/{package}/revise', [ExamLifecycleController::class, 'revise'])->whereNumber('package')->name('revise');
L557: Route::get('/{package}/versions', [ExamLifecycleController::class, 'index'])->whereNumber('package')->name('versions.index');
L558: Route::get('/{package}/versions/{version}', [ExamLifecycleController::class, 'show'])->whereNumber('package')->whereNumber('version')->name('versions.show');
```

**Migration kandidat:**
`2026_12_03_164654_create_exam_foundation_tables.php`

``` text
L10: Schema::create('exam_periods', function (Blueprint $table) {
L12: $table->foreignId('school_id')->constrained()->restrictOnDelete();
L23: $table->unique(['school_id', 'id'], 'ep_school_id_unique');
L24: $table->unique(['school_id', 'semester_id', 'code'], 'ep_sem_code_unique');
L25: $table->foreign(['school_id', 'academic_year_id'], 'ep_year_fk')
L26: ->references(['school_id', 'id'])->on('academic_years')->restrictOnDelete();
L27: $table->foreign(['school_id', 'academic_year_id', 'semester_id'], 'ep_sem_fk')
L28: ->references(['school_id', 'academic_year_id', 'id'])->on('semesters')->restrictOnDelete();
L29: $table->foreign(['school_id', 'created_by'], 'ep_creator_fk')
L30: ->references(['school_id', 'id'])->on('users')->restrictOnDelete();
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### A16 — Aturan waktu dan navigasi

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/Admin/ExamConfigurationController.php`

``` text
L12: public function __construct(
L17: public function edit(Request $request, int $package): View
L19: $actor = $request->user();
L22: abort_unless($version, 404);
L25: $selectedIds = $version->targetClasses()->pluck('school_classes.id')->map(fn ($id) => (string) $id)->all();
L27: $readOnly = ! $version->isDraft() || $package->period->isArchived() || ! $package->subject->is_active;
L31: public function update(Request $request, int $package): RedirectResponse
L33: $this->configuration->save($request->user(), $package, $request->all());
```

**Service/guard:** `app/Services/Exams/ExamConfigurationService.php`

``` text
L9: use Illuminate\Validation\ValidationException;
L14: public function __construct(private readonly ExamFoundationService $exams)
L18: public function classes(User $actor, ExamPackage $package): Builder
L22: return SchoolClass::query()->where('school_id', $actor->school_id)
L26: public function defaults(): array
L47: private function invalid(string $field, string $message): never
L49: throw ValidationException::withMessages([$field => $message]);
L52: private function validated(array $input): array
L102: throw ValidationException::withMessages($errors);
L110: if (count($ids) !== count(array_unique($ids))) {
L148: public function validateStored(ExamVersion $version, ExamPeriod $period): void
L176: $sort = function (array $data) use (&$sort): array {
L187: SchoolClass::query()->where('school_id', $version->school_id)->where('academic_year_id', $period->academic_year_id)
L194: public function save(User $actor, int $packageId, array $input): ExamPackage
L200: function (User $actor, ExamPackage $package, ExamVersion $version, ExamPeriod $period) use ($input) {
L202: $found = SchoolClass::query()->where('school_id', $actor->school_id)
L209: DB::table('exam_version_classes')->where('school_id', $actor->school_id)
L212: 'school_id' => $actor->school_id,
```

**Test kandidat:** `tests/Feature/ExamConfigurationTest.php`

``` text
L123: public function test_configuration_routes_and_initial_page(): void
L136: public function test_configuration_saves_multiple_classes_and_canonical_types(): void
L152: public function test_class_replacement_does_not_create_new_version(): void
L164: public function test_invalid_class_lists_are_rejected(): void
L176: public function test_inactive_class_is_rejected(): void
L183: public function test_class_from_different_year_is_rejected_and_hidden(): void
L192: public function test_class_from_other_school_is_rejected_and_hidden(): void
L200: public function test_duration_boundaries_and_integer_validation(): void
L213: public function test_minimum_submit_time_is_saved_and_validated(): void
L225: public function test_switch_to_flexible_or_blocking_removes_minimum(): void
L238: public function test_navigation_and_randomization_flags_are_validated_and_persisted(): void
L249: public function test_equal_and_per_question_modes_do_not_accept_type_weights(): void
L261: public function test_type_weights_are_saved_with_exact_total(): void
L271: public function test_invalid_type_weight_total_keys_and_values_are_rejected(): void
```

**Route kandidat:**

``` text
L536: Route::get('/{package}/configuration', [ExamConfigurationController::class, 'edit'])
L538: Route::patch('/{package}/configuration', [ExamConfigurationController::class, 'update'])
```

**Migration kandidat:**
`2026_12_03_171152_add_exam_configuration_and_class_targets.php`

``` text
L10: Schema::table('exam_versions', function (Blueprint $table) {
L14: Schema::create('exam_version_classes', function (Blueprint $table) {
L19: $table->foreign(['school_id', 'exam_version_id'], 'evc_version_fk')
L20: ->references(['school_id', 'id'])->on('exam_versions')->restrictOnDelete();
L21: $table->foreign(['school_id', 'school_class_id'], 'evc_class_fk')
L22: ->references(['school_id', 'id'])->on('school_classes')->restrictOnDelete();
L23: $table->index(['school_id', 'school_class_id'], 'evc_class_idx');
L29: Schema::dropIfExists('exam_version_classes');
L30: Schema::table('exam_versions', function (Blueprint $table) {
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### A17 — Aturan toleransi pelanggaran

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/Admin/ExamConfigurationController.php`

``` text
L12: public function __construct(
L17: public function edit(Request $request, int $package): View
L19: $actor = $request->user();
L22: abort_unless($version, 404);
L25: $selectedIds = $version->targetClasses()->pluck('school_classes.id')->map(fn ($id) => (string) $id)->all();
L27: $readOnly = ! $version->isDraft() || $package->period->isArchived() || ! $package->subject->is_active;
L31: public function update(Request $request, int $package): RedirectResponse
L33: $this->configuration->save($request->user(), $package, $request->all());
```

**Service/guard:** `app/Services/Exams/ExamConfigurationService.php`

``` text
L9: use Illuminate\Validation\ValidationException;
L14: public function __construct(private readonly ExamFoundationService $exams)
L18: public function classes(User $actor, ExamPackage $package): Builder
L22: return SchoolClass::query()->where('school_id', $actor->school_id)
L26: public function defaults(): array
L47: private function invalid(string $field, string $message): never
L49: throw ValidationException::withMessages([$field => $message]);
L52: private function validated(array $input): array
L102: throw ValidationException::withMessages($errors);
L110: if (count($ids) !== count(array_unique($ids))) {
L148: public function validateStored(ExamVersion $version, ExamPeriod $period): void
L176: $sort = function (array $data) use (&$sort): array {
L187: SchoolClass::query()->where('school_id', $version->school_id)->where('academic_year_id', $period->academic_year_id)
L194: public function save(User $actor, int $packageId, array $input): ExamPackage
L200: function (User $actor, ExamPackage $package, ExamVersion $version, ExamPeriod $period) use ($input) {
L202: $found = SchoolClass::query()->where('school_id', $actor->school_id)
L209: DB::table('exam_version_classes')->where('school_id', $actor->school_id)
L212: 'school_id' => $actor->school_id,
```

**Test kandidat:** `tests/Feature/ExamConfigurationTest.php`

``` text
L123: public function test_configuration_routes_and_initial_page(): void
L136: public function test_configuration_saves_multiple_classes_and_canonical_types(): void
L152: public function test_class_replacement_does_not_create_new_version(): void
L164: public function test_invalid_class_lists_are_rejected(): void
L176: public function test_inactive_class_is_rejected(): void
L183: public function test_class_from_different_year_is_rejected_and_hidden(): void
L192: public function test_class_from_other_school_is_rejected_and_hidden(): void
L200: public function test_duration_boundaries_and_integer_validation(): void
L213: public function test_minimum_submit_time_is_saved_and_validated(): void
L225: public function test_switch_to_flexible_or_blocking_removes_minimum(): void
L238: public function test_navigation_and_randomization_flags_are_validated_and_persisted(): void
L249: public function test_equal_and_per_question_modes_do_not_accept_type_weights(): void
L261: public function test_type_weights_are_saved_with_exact_total(): void
L271: public function test_invalid_type_weight_total_keys_and_values_are_rejected(): void
```

**Route kandidat:**

``` text
L536: Route::get('/{package}/configuration', [ExamConfigurationController::class, 'edit'])
L538: Route::patch('/{package}/configuration', [ExamConfigurationController::class, 'update'])
```

**Migration kandidat:**
`2026_12_03_171152_add_exam_configuration_and_class_targets.php`

``` text
L10: Schema::table('exam_versions', function (Blueprint $table) {
L14: Schema::create('exam_version_classes', function (Blueprint $table) {
L19: $table->foreign(['school_id', 'exam_version_id'], 'evc_version_fk')
L20: ->references(['school_id', 'id'])->on('exam_versions')->restrictOnDelete();
L21: $table->foreign(['school_id', 'school_class_id'], 'evc_class_fk')
L22: ->references(['school_id', 'id'])->on('school_classes')->restrictOnDelete();
L23: $table->index(['school_id', 'school_class_id'], 'evc_class_idx');
L29: Schema::dropIfExists('exam_version_classes');
L30: Schema::table('exam_versions', function (Blueprint $table) {
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### A18 — Sesi dan penjadwalan

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/Admin/ExamSessionController.php`

``` text
L12: public function __construct(private readonly ExamSessionService $sessions, private readonly ExamFoundationService $foundation)
L15: public function index(Request $request): View
L17: $actor = $request->user();
L18: $filters = $request->validate([
L28: ->when($periodId !== null, fn($b) => $b->where('exam_period_id', $periodId))
L29: ->when($state !== null, fn($b) => $b->where('status', $state))
L30: ->when($q !== '', fn($b) => $b->where(fn($w) => $w->where('name', 'like', '%' . $q . '%')->orWhere('code', 'like', '%' . $q . '%')))
L34: public function create(Request $request): View
L36: $actor = $request->user();
L37: $data = $request->validate(['period_id' => ['nullable', 'integer', 'min:1']]);
L45: public function store(Request $request): RedirectResponse
L47: $s = $this->sessions->save($request->user(), null, $request->all());
L50: public function edit(Request $request, int $session): View
L52: $record = $this->sessions->find($request->user(), $session);
L56: $choices = $record->isDraft() ? $this->sessions->choices($request->user(), $period) : ['versions' => collect(), 'classes' => collect(), 'teachers' => collect(), 'roster' => collect()];
L59: public function update(Request $request, int $session): RedirectResponse
L61: $this->sessions->save($request->user(), $session, $request->all());
L65: public function schedule(Request $request, int $session): RedirectResponse
L67: $this->sessions->schedule($request->user(), $session, $request->all());
L70: public function cancel(Request $request, int $session): RedirectResponse
L72: $this->sessions->cancel($request->user(), $session, $request->all());
L75: public function issueToken(Request $request, int $session): View
```

**Service/guard:** `app/Services/Exams/ExamSessionService.php`

``` text
L11: use Illuminate\Validation\ValidationException;
L17: public function __construct(
L24: private function invalid(string $field, string $message): never
L26: throw ValidationException::withMessages([$field => $message]);
L29: public function sessions(User $actor): Builder
L33: return ExamSession::query()->where('school_id', $actor->school_id);
L35: private function mutate(User $actor, Closure $operation): mixed
L38: return DB::transaction(function () use ($actor, $operation) {
L39: $school = School::query()->lockForUpdate()->findOrFail($actor->school_id);
L46: public function find(User $actor, int $id): ExamSession
L57: private function period(User $actor, int $id): ExamPeriod
L68: public function choices(User $actor, ExamPeriod $period): array
L71: $versions = ExamVersion::query()->where('school_id', $actor->school_id)
L81: 'classes' => SchoolClass::query()->where('school_id', $actor->school_id)
L85: 'teachers' => User::query()->where('school_id', $actor->school_id)->where('role', 'teacher')
L89: private function strictFields(array $input, array $allowed): void
L93: throw ValidationException::withMessages(array_fill_keys($unknown, 'Field tidak dapat diubah.'));
L95: private function timezone(string $name): DateTimeZone
L103: private function localDate(string $value, DateTimeZone $tz, string $field): DateTimeImmutable
L109: $offsets = array_unique(array_column($tz->getTransitions($t - 172800, $t + 172800) ?: [], 'offset'));
L120: private function dates(ExamPeriod $period, string $zone, array $data): array
L134: private function refs(array $refs): array
L145: private function activeRoster(User $actor, ExamPeriod $period): \Illuminate\Database\Query\Builder
L147: return DB::table('student_enrollments as e')->join('users as u', function ($join) {
L148: $join->on('u.id', '=', 'e.student_id')->on('u.school_id', '=', 'e.school_id');
L149: })->join('school_classes as c', function ($join) {
L150: $join->on('c.id', '=', 'e.school_class_id')->on('c.school_id', '=', 'e.school_id');
L151: })->where('e.school_id', $actor->school_id)->where('e.academic_year_id', $period->academic_year_id)
L155: private function plan(User $actor, ExamPeriod $period, array $data, int $minutes): array
L158: $versions = ExamVersion::query()->where('school_id', $actor->school_id)
L162: if (count($classIds) !== count(array_unique($classIds)) || count($teachers) !== count(array_unique($teachers))) {
L166: SchoolClass::query()->where('school_id', $actor->school_id)->where('academic_year_id', $period->academic_year_id)
L172: User::query()->where('school_id', $actor->school_id)->where('role', 'teacher')->where('is_active', true)
L189: abort_if($version->draft_revision !== $revision, 409, 'Paket ujian telah berubah. Pilih ulang versi paket.');
L228: $selected !== null && (count($selected) !== count(array_unique($selected)) ||
```

**Test kandidat:** `tests/Feature/ExamSessionTest.php`

``` text
L199: public function test_admin_routes_empty_index_and_create_form(): void
L205: public function test_session_creation_pins_order_duration_and_utc(): void
L218: public function test_http_create_and_search(): void
L225: public function test_enrollment_snapshots_active_students_and_supports_class_splitting(): void
L244: public function test_schedule_must_include_practice_and_all_main_exams(): void
L251: public function test_schedule_must_fit_period_and_be_positive(): void
L256: public function test_invalid_datetime_and_token_ttl_are_rejected(): void
L260: public function test_duplicate_code_is_case_insensitive(): void
L265: public function test_duplicate_and_invalid_version_refs_are_rejected(): void
L296: public function test_unconfigured_package_and_wrong_period_are_rejected(): void
L303: public function test_all_classes_must_be_targeted_by_every_package(): void
L310: public function test_inactive_or_empty_classes_are_rejected(): void
L318: public function test_only_active_same_school_teachers_can_supervise(): void
L327: public function test_overlapping_participant_schedules_are_rejected(): void
```

**Route kandidat:**

``` text
L565: Route::get('/', [ExamSessionController::class, 'index'])->name('index');
L568: Route::get('/tambah', [ExamSessionController::class, 'create'])->name('create');
L569: Route::post('/', [ExamSessionController::class, 'store'])->name('store');
L570: Route::get('/{session}/edit', [ExamSessionController::class, 'edit'])->whereNumber('session')->name('edit');
L571: Route::patch('/{session}', [ExamSessionController::class, 'update'])->whereNumber('session')->name('update');
L572: Route::patch('/{session}/cancel', [ExamSessionController::class, 'cancel'])->whereNumber('session')->name('cancel');
L573: Route::post('/{session}/token', [ExamSessionController::class, 'issueToken'])->whereNumber('session')
L575: Route::post('/{session}/schedule', [ExamSessionController::class, 'schedule'])->whereNumber('session')->name('schedule');
```

**Migration kandidat:**
`2026_12_04_051224_create_exam_session_admissions_table.php`,
`2026_12_03_185159_create_exam_session_tables.php`

``` text
L10: Schema::create('exam_session_admissions', function (Blueprint $table) {
L18: $table->unique(['exam_session_id', 'student_id'], 'esa_student_unique');
L19: $table->unique(['school_id', 'id'], 'esa_school_id_unique');
L20: $table->index(['school_id', 'student_id'], 'esa_student_idx');
L21: $table->foreign(['school_id', 'exam_session_id'], 'esa_session_fk')
L22: ->references(['school_id', 'id'])->on('exam_sessions')->restrictOnDelete();
L23: $table->foreign(['school_id', 'student_id'], 'esa_user_fk')
L24: ->references(['school_id', 'id'])->on('users')->restrictOnDelete();
L25: $table->foreign(['exam_session_id', 'student_id'], 'esa_participant_fk')
L26: ->references(['exam_session_id', 'student_id'])->on('exam_session_participants')->restrictOnDelete();
```

``` text
L10: Schema::create('exam_sessions', function (Blueprint $table) {
L12: $table->foreignId('school_id')->constrained()->restrictOnDelete();
L28: $table->unique(['school_id','id'], 'es_school_id_unique');
L29: $table->unique(['school_id','exam_period_id','code'], 'es_period_code_unique');
L30: $table->index(['school_id','status','starts_at','ends_at'], 'es_window_idx');
L31: $table->foreign(['school_id','exam_period_id'], 'es_period_fk')->references(['school_id','id'])->on('exam_periods')->restrictOnDelete();
L32: $table->foreign(['school_id','created_by'], 'es_creator_fk')->references(['school_id','id'])->on('users')->restrictOnDelete();
L34: Schema::create('exam_session_exams', function (Blueprint $table) {
L43: $table->unique(['exam_session_id','position'], 'ese_position_unique');
L44: $table->unique(['exam_session_id','exam_version_id'], 'ese_version_unique');
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### A19 — Roster kelas dan peserta

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/Admin/ExamSessionController.php`

``` text
L12: public function __construct(private readonly ExamSessionService $sessions, private readonly ExamFoundationService $foundation)
L15: public function index(Request $request): View
L17: $actor = $request->user();
L18: $filters = $request->validate([
L28: ->when($periodId !== null, fn($b) => $b->where('exam_period_id', $periodId))
L29: ->when($state !== null, fn($b) => $b->where('status', $state))
L30: ->when($q !== '', fn($b) => $b->where(fn($w) => $w->where('name', 'like', '%' . $q . '%')->orWhere('code', 'like', '%' . $q . '%')))
L34: public function create(Request $request): View
L36: $actor = $request->user();
L37: $data = $request->validate(['period_id' => ['nullable', 'integer', 'min:1']]);
L45: public function store(Request $request): RedirectResponse
L47: $s = $this->sessions->save($request->user(), null, $request->all());
L50: public function edit(Request $request, int $session): View
L52: $record = $this->sessions->find($request->user(), $session);
L56: $choices = $record->isDraft() ? $this->sessions->choices($request->user(), $period) : ['versions' => collect(), 'classes' => collect(), 'teachers' => collect(), 'roster' => collect()];
L59: public function update(Request $request, int $session): RedirectResponse
L61: $this->sessions->save($request->user(), $session, $request->all());
L65: public function schedule(Request $request, int $session): RedirectResponse
L67: $this->sessions->schedule($request->user(), $session, $request->all());
L70: public function cancel(Request $request, int $session): RedirectResponse
L72: $this->sessions->cancel($request->user(), $session, $request->all());
L75: public function issueToken(Request $request, int $session): View
```

**Service/guard:** `app/Services/Exams/ExamSessionService.php`

``` text
L11: use Illuminate\Validation\ValidationException;
L17: public function __construct(
L24: private function invalid(string $field, string $message): never
L26: throw ValidationException::withMessages([$field => $message]);
L29: public function sessions(User $actor): Builder
L33: return ExamSession::query()->where('school_id', $actor->school_id);
L35: private function mutate(User $actor, Closure $operation): mixed
L38: return DB::transaction(function () use ($actor, $operation) {
L39: $school = School::query()->lockForUpdate()->findOrFail($actor->school_id);
L46: public function find(User $actor, int $id): ExamSession
L57: private function period(User $actor, int $id): ExamPeriod
L68: public function choices(User $actor, ExamPeriod $period): array
L71: $versions = ExamVersion::query()->where('school_id', $actor->school_id)
L81: 'classes' => SchoolClass::query()->where('school_id', $actor->school_id)
L85: 'teachers' => User::query()->where('school_id', $actor->school_id)->where('role', 'teacher')
L89: private function strictFields(array $input, array $allowed): void
L93: throw ValidationException::withMessages(array_fill_keys($unknown, 'Field tidak dapat diubah.'));
L95: private function timezone(string $name): DateTimeZone
L103: private function localDate(string $value, DateTimeZone $tz, string $field): DateTimeImmutable
L109: $offsets = array_unique(array_column($tz->getTransitions($t - 172800, $t + 172800) ?: [], 'offset'));
L120: private function dates(ExamPeriod $period, string $zone, array $data): array
L134: private function refs(array $refs): array
L145: private function activeRoster(User $actor, ExamPeriod $period): \Illuminate\Database\Query\Builder
L147: return DB::table('student_enrollments as e')->join('users as u', function ($join) {
L148: $join->on('u.id', '=', 'e.student_id')->on('u.school_id', '=', 'e.school_id');
L149: })->join('school_classes as c', function ($join) {
L150: $join->on('c.id', '=', 'e.school_class_id')->on('c.school_id', '=', 'e.school_id');
L151: })->where('e.school_id', $actor->school_id)->where('e.academic_year_id', $period->academic_year_id)
L155: private function plan(User $actor, ExamPeriod $period, array $data, int $minutes): array
L158: $versions = ExamVersion::query()->where('school_id', $actor->school_id)
L162: if (count($classIds) !== count(array_unique($classIds)) || count($teachers) !== count(array_unique($teachers))) {
L166: SchoolClass::query()->where('school_id', $actor->school_id)->where('academic_year_id', $period->academic_year_id)
L172: User::query()->where('school_id', $actor->school_id)->where('role', 'teacher')->where('is_active', true)
L189: abort_if($version->draft_revision !== $revision, 409, 'Paket ujian telah berubah. Pilih ulang versi paket.');
L228: $selected !== null && (count($selected) !== count(array_unique($selected)) ||
```

**Test kandidat:** `tests/Feature/ExamSessionTest.php`

``` text
L199: public function test_admin_routes_empty_index_and_create_form(): void
L205: public function test_session_creation_pins_order_duration_and_utc(): void
L218: public function test_http_create_and_search(): void
L225: public function test_enrollment_snapshots_active_students_and_supports_class_splitting(): void
L244: public function test_schedule_must_include_practice_and_all_main_exams(): void
L251: public function test_schedule_must_fit_period_and_be_positive(): void
L256: public function test_invalid_datetime_and_token_ttl_are_rejected(): void
L260: public function test_duplicate_code_is_case_insensitive(): void
L265: public function test_duplicate_and_invalid_version_refs_are_rejected(): void
L296: public function test_unconfigured_package_and_wrong_period_are_rejected(): void
L303: public function test_all_classes_must_be_targeted_by_every_package(): void
L310: public function test_inactive_or_empty_classes_are_rejected(): void
L318: public function test_only_active_same_school_teachers_can_supervise(): void
L327: public function test_overlapping_participant_schedules_are_rejected(): void
```

**Route kandidat:**

``` text
L565: Route::get('/', [ExamSessionController::class, 'index'])->name('index');
L568: Route::get('/tambah', [ExamSessionController::class, 'create'])->name('create');
L569: Route::post('/', [ExamSessionController::class, 'store'])->name('store');
L570: Route::get('/{session}/edit', [ExamSessionController::class, 'edit'])->whereNumber('session')->name('edit');
L571: Route::patch('/{session}', [ExamSessionController::class, 'update'])->whereNumber('session')->name('update');
L572: Route::patch('/{session}/cancel', [ExamSessionController::class, 'cancel'])->whereNumber('session')->name('cancel');
L573: Route::post('/{session}/token', [ExamSessionController::class, 'issueToken'])->whereNumber('session')
L575: Route::post('/{session}/schedule', [ExamSessionController::class, 'schedule'])->whereNumber('session')->name('schedule');
```

**Migration kandidat:**
`2026_12_04_051224_create_exam_session_admissions_table.php`,
`2026_12_03_185159_create_exam_session_tables.php`

``` text
L10: Schema::create('exam_session_admissions', function (Blueprint $table) {
L18: $table->unique(['exam_session_id', 'student_id'], 'esa_student_unique');
L19: $table->unique(['school_id', 'id'], 'esa_school_id_unique');
L20: $table->index(['school_id', 'student_id'], 'esa_student_idx');
L21: $table->foreign(['school_id', 'exam_session_id'], 'esa_session_fk')
L22: ->references(['school_id', 'id'])->on('exam_sessions')->restrictOnDelete();
L23: $table->foreign(['school_id', 'student_id'], 'esa_user_fk')
L24: ->references(['school_id', 'id'])->on('users')->restrictOnDelete();
L25: $table->foreign(['exam_session_id', 'student_id'], 'esa_participant_fk')
L26: ->references(['exam_session_id', 'student_id'])->on('exam_session_participants')->restrictOnDelete();
```

``` text
L10: Schema::create('exam_sessions', function (Blueprint $table) {
L12: $table->foreignId('school_id')->constrained()->restrictOnDelete();
L28: $table->unique(['school_id','id'], 'es_school_id_unique');
L29: $table->unique(['school_id','exam_period_id','code'], 'es_period_code_unique');
L30: $table->index(['school_id','status','starts_at','ends_at'], 'es_window_idx');
L31: $table->foreign(['school_id','exam_period_id'], 'es_period_fk')->references(['school_id','id'])->on('exam_periods')->restrictOnDelete();
L32: $table->foreign(['school_id','created_by'], 'es_creator_fk')->references(['school_id','id'])->on('users')->restrictOnDelete();
L34: Schema::create('exam_session_exams', function (Blueprint $table) {
L43: $table->unique(['exam_session_id','position'], 'ese_position_unique');
L44: $table->unique(['exam_session_id','exam_version_id'], 'ese_version_unique');
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### A20 — Penugasan pengawas

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/Admin/ExamSessionController.php`

``` text
L12: public function __construct(private readonly ExamSessionService $sessions, private readonly ExamFoundationService $foundation)
L15: public function index(Request $request): View
L17: $actor = $request->user();
L18: $filters = $request->validate([
L28: ->when($periodId !== null, fn($b) => $b->where('exam_period_id', $periodId))
L29: ->when($state !== null, fn($b) => $b->where('status', $state))
L30: ->when($q !== '', fn($b) => $b->where(fn($w) => $w->where('name', 'like', '%' . $q . '%')->orWhere('code', 'like', '%' . $q . '%')))
L34: public function create(Request $request): View
L36: $actor = $request->user();
L37: $data = $request->validate(['period_id' => ['nullable', 'integer', 'min:1']]);
L45: public function store(Request $request): RedirectResponse
L47: $s = $this->sessions->save($request->user(), null, $request->all());
L50: public function edit(Request $request, int $session): View
L52: $record = $this->sessions->find($request->user(), $session);
L56: $choices = $record->isDraft() ? $this->sessions->choices($request->user(), $period) : ['versions' => collect(), 'classes' => collect(), 'teachers' => collect(), 'roster' => collect()];
L59: public function update(Request $request, int $session): RedirectResponse
L61: $this->sessions->save($request->user(), $session, $request->all());
L65: public function schedule(Request $request, int $session): RedirectResponse
L67: $this->sessions->schedule($request->user(), $session, $request->all());
L70: public function cancel(Request $request, int $session): RedirectResponse
L72: $this->sessions->cancel($request->user(), $session, $request->all());
L75: public function issueToken(Request $request, int $session): View
```

**Service/guard:** `app/Services/Exams/ExamSessionService.php`

``` text
L11: use Illuminate\Validation\ValidationException;
L17: public function __construct(
L24: private function invalid(string $field, string $message): never
L26: throw ValidationException::withMessages([$field => $message]);
L29: public function sessions(User $actor): Builder
L33: return ExamSession::query()->where('school_id', $actor->school_id);
L35: private function mutate(User $actor, Closure $operation): mixed
L38: return DB::transaction(function () use ($actor, $operation) {
L39: $school = School::query()->lockForUpdate()->findOrFail($actor->school_id);
L46: public function find(User $actor, int $id): ExamSession
L57: private function period(User $actor, int $id): ExamPeriod
L68: public function choices(User $actor, ExamPeriod $period): array
L71: $versions = ExamVersion::query()->where('school_id', $actor->school_id)
L81: 'classes' => SchoolClass::query()->where('school_id', $actor->school_id)
L85: 'teachers' => User::query()->where('school_id', $actor->school_id)->where('role', 'teacher')
L89: private function strictFields(array $input, array $allowed): void
L93: throw ValidationException::withMessages(array_fill_keys($unknown, 'Field tidak dapat diubah.'));
L95: private function timezone(string $name): DateTimeZone
L103: private function localDate(string $value, DateTimeZone $tz, string $field): DateTimeImmutable
L109: $offsets = array_unique(array_column($tz->getTransitions($t - 172800, $t + 172800) ?: [], 'offset'));
L120: private function dates(ExamPeriod $period, string $zone, array $data): array
L134: private function refs(array $refs): array
L145: private function activeRoster(User $actor, ExamPeriod $period): \Illuminate\Database\Query\Builder
L147: return DB::table('student_enrollments as e')->join('users as u', function ($join) {
L148: $join->on('u.id', '=', 'e.student_id')->on('u.school_id', '=', 'e.school_id');
L149: })->join('school_classes as c', function ($join) {
L150: $join->on('c.id', '=', 'e.school_class_id')->on('c.school_id', '=', 'e.school_id');
L151: })->where('e.school_id', $actor->school_id)->where('e.academic_year_id', $period->academic_year_id)
L155: private function plan(User $actor, ExamPeriod $period, array $data, int $minutes): array
L158: $versions = ExamVersion::query()->where('school_id', $actor->school_id)
L162: if (count($classIds) !== count(array_unique($classIds)) || count($teachers) !== count(array_unique($teachers))) {
L166: SchoolClass::query()->where('school_id', $actor->school_id)->where('academic_year_id', $period->academic_year_id)
L172: User::query()->where('school_id', $actor->school_id)->where('role', 'teacher')->where('is_active', true)
L189: abort_if($version->draft_revision !== $revision, 409, 'Paket ujian telah berubah. Pilih ulang versi paket.');
L228: $selected !== null && (count($selected) !== count(array_unique($selected)) ||
```

**Test kandidat:** `tests/Feature/ExamSessionTest.php`

``` text
L199: public function test_admin_routes_empty_index_and_create_form(): void
L205: public function test_session_creation_pins_order_duration_and_utc(): void
L218: public function test_http_create_and_search(): void
L225: public function test_enrollment_snapshots_active_students_and_supports_class_splitting(): void
L244: public function test_schedule_must_include_practice_and_all_main_exams(): void
L251: public function test_schedule_must_fit_period_and_be_positive(): void
L256: public function test_invalid_datetime_and_token_ttl_are_rejected(): void
L260: public function test_duplicate_code_is_case_insensitive(): void
L265: public function test_duplicate_and_invalid_version_refs_are_rejected(): void
L296: public function test_unconfigured_package_and_wrong_period_are_rejected(): void
L303: public function test_all_classes_must_be_targeted_by_every_package(): void
L310: public function test_inactive_or_empty_classes_are_rejected(): void
L318: public function test_only_active_same_school_teachers_can_supervise(): void
L327: public function test_overlapping_participant_schedules_are_rejected(): void
```

**Route kandidat:**

``` text
L565: Route::get('/', [ExamSessionController::class, 'index'])->name('index');
L568: Route::get('/tambah', [ExamSessionController::class, 'create'])->name('create');
L569: Route::post('/', [ExamSessionController::class, 'store'])->name('store');
L570: Route::get('/{session}/edit', [ExamSessionController::class, 'edit'])->whereNumber('session')->name('edit');
L571: Route::patch('/{session}', [ExamSessionController::class, 'update'])->whereNumber('session')->name('update');
L572: Route::patch('/{session}/cancel', [ExamSessionController::class, 'cancel'])->whereNumber('session')->name('cancel');
L573: Route::post('/{session}/token', [ExamSessionController::class, 'issueToken'])->whereNumber('session')
L575: Route::post('/{session}/schedule', [ExamSessionController::class, 'schedule'])->whereNumber('session')->name('schedule');
```

**Migration kandidat:**
`2026_12_04_051224_create_exam_session_admissions_table.php`,
`2026_12_03_185159_create_exam_session_tables.php`

``` text
L10: Schema::create('exam_session_admissions', function (Blueprint $table) {
L18: $table->unique(['exam_session_id', 'student_id'], 'esa_student_unique');
L19: $table->unique(['school_id', 'id'], 'esa_school_id_unique');
L20: $table->index(['school_id', 'student_id'], 'esa_student_idx');
L21: $table->foreign(['school_id', 'exam_session_id'], 'esa_session_fk')
L22: ->references(['school_id', 'id'])->on('exam_sessions')->restrictOnDelete();
L23: $table->foreign(['school_id', 'student_id'], 'esa_user_fk')
L24: ->references(['school_id', 'id'])->on('users')->restrictOnDelete();
L25: $table->foreign(['exam_session_id', 'student_id'], 'esa_participant_fk')
L26: ->references(['exam_session_id', 'student_id'])->on('exam_session_participants')->restrictOnDelete();
```

``` text
L10: Schema::create('exam_sessions', function (Blueprint $table) {
L12: $table->foreignId('school_id')->constrained()->restrictOnDelete();
L28: $table->unique(['school_id','id'], 'es_school_id_unique');
L29: $table->unique(['school_id','exam_period_id','code'], 'es_period_code_unique');
L30: $table->index(['school_id','status','starts_at','ends_at'], 'es_window_idx');
L31: $table->foreign(['school_id','exam_period_id'], 'es_period_fk')->references(['school_id','id'])->on('exam_periods')->restrictOnDelete();
L32: $table->foreign(['school_id','created_by'], 'es_creator_fk')->references(['school_id','id'])->on('users')->restrictOnDelete();
L34: Schema::create('exam_session_exams', function (Blueprint $table) {
L43: $table->unique(['exam_session_id','position'], 'ese_position_unique');
L44: $table->unique(['exam_session_id','exam_version_id'], 'ese_version_unique');
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### A21 — Token dan akses

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/Admin/ExamSessionController.php`

``` text
L12: public function __construct(private readonly ExamSessionService $sessions, private readonly ExamFoundationService $foundation)
L15: public function index(Request $request): View
L17: $actor = $request->user();
L18: $filters = $request->validate([
L28: ->when($periodId !== null, fn($b) => $b->where('exam_period_id', $periodId))
L29: ->when($state !== null, fn($b) => $b->where('status', $state))
L30: ->when($q !== '', fn($b) => $b->where(fn($w) => $w->where('name', 'like', '%' . $q . '%')->orWhere('code', 'like', '%' . $q . '%')))
L34: public function create(Request $request): View
L36: $actor = $request->user();
L37: $data = $request->validate(['period_id' => ['nullable', 'integer', 'min:1']]);
L45: public function store(Request $request): RedirectResponse
L47: $s = $this->sessions->save($request->user(), null, $request->all());
L50: public function edit(Request $request, int $session): View
L52: $record = $this->sessions->find($request->user(), $session);
L56: $choices = $record->isDraft() ? $this->sessions->choices($request->user(), $period) : ['versions' => collect(), 'classes' => collect(), 'teachers' => collect(), 'roster' => collect()];
L59: public function update(Request $request, int $session): RedirectResponse
L61: $this->sessions->save($request->user(), $session, $request->all());
L65: public function schedule(Request $request, int $session): RedirectResponse
L67: $this->sessions->schedule($request->user(), $session, $request->all());
L70: public function cancel(Request $request, int $session): RedirectResponse
L72: $this->sessions->cancel($request->user(), $session, $request->all());
L75: public function issueToken(Request $request, int $session): View
```

**Service/guard:** `app/Services/Exams/ExamAdmissionService.php`

``` text
L10: use Illuminate\Validation\ValidationException;
L14: public function __construct(private readonly ExamReadinessService $readiness) {}
L16: private function authorize(User $actor): void
L18: abort_unless($actor->isStudent() && $actor->canAccessSchool(), 403);
L20: abort_unless(config('app.timezone') === 'UTC' && date_default_timezone_get() === 'UTC',
L24: private function invalid(string $field, string $message): never
L26: throw ValidationException::withMessages([$field => $message]);
L29: private function mutate(User $actor, Closure $callback): mixed
L31: $this->authorize($actor);
L32: return DB::transaction(function () use ($actor, $callback) {
L33: $school = School::query()->lockForUpdate()->findOrFail($actor->school_id);
L36: $this->authorize($fresh);
L41: private function sessions(User $actor): Builder
L43: $this->authorize($actor);
L44: return ExamSession::query()->where('school_id', $actor->school_id)
L47: ->where('school_id', $actor->school_id)->where('student_id', $actor->id));
L50: private function grants(User $actor): Builder
L52: return ExamSessionAdmission::query()->where('school_id', $actor->school_id)
L56: private function browserHash(string $browserSessionId): string
L59: abort_unless($key !== '' && strlen($browserSessionId) >= 32, 503,
L64: private function desktop(?string $agent): void
L72: private function window(ExamSession $session): string
L81: private function summary(ExamSession $session): array
L95: public function listing(User $actor): LengthAwarePaginator
L102: public function detail(User $actor, int $id, string $browserSessionId): array
L107: $this->browserHash($browserSessionId)) ? 'authorized' : 'other_browser');
L118: private function eligible(User $actor, ExamSession $session, bool $continuing = false): int
L137: $participant = ExamSessionParticipant::query()->where('school_id', $actor->school_id)
L144: $current = DB::table('student_enrollments as e')->join('school_classes as c', function ($join) {
L145: $join->on('c.id', '=', 'e.school_class_id')->on('c.school_id', '=', 'e.school_id');
L146: })->where('e.school_id', $actor->school_id)->where('e.student_id', $actor->id)
L153: if (!$session->supervisors()->where('users.school_id', $actor->school_id)
L168: if (!$p || (int) $v->school_id !== (int) $actor->school_id ||
L169: (int) $p->school_id !== (int) $actor->school_id ||
L171: (int) $p->subject->school_id !== (int) $actor->school_id ||
```

**Test kandidat:** `tests/Feature/ExamAdmissionTest.php`

``` text
L258: public function test_student_dashboard_link_and_empty_list(): void
L264: public function test_only_scheduled_enrolled_sessions_are_visible(): void
L278: public function test_detail_shows_wib_and_order_without_question_content(): void
L285: public function test_other_student_cannot_read_or_join_session(): void
L295: public function test_foreign_school_student_cannot_access_session(): void
L305: public function test_staff_roles_cannot_use_student_admission(): void
L314: public function test_early_access_is_rejected(): void
L320: public function test_end_is_exclusive_and_session_cannot_be_joined(): void
L327: public function test_draft_and_cancelled_sessions_cannot_be_joined(): void
L336: public function test_correct_token_creates_one_hashed_browser_binding(): void
L347: public function test_wrong_and_malformed_tokens_are_rejected(): void
L357: public function test_expired_token_at_exact_boundary_is_rejected(): void
L364: public function test_rotated_token_old_fails_new_succeeds(): void
L372: public function test_no_token_issued_and_not_yet_valid_are_rejected(): void
```

**Route kandidat:**

``` text
L565: Route::get('/', [ExamSessionController::class, 'index'])->name('index');
L568: Route::get('/tambah', [ExamSessionController::class, 'create'])->name('create');
L569: Route::post('/', [ExamSessionController::class, 'store'])->name('store');
L570: Route::get('/{session}/edit', [ExamSessionController::class, 'edit'])->whereNumber('session')->name('edit');
L571: Route::patch('/{session}', [ExamSessionController::class, 'update'])->whereNumber('session')->name('update');
L572: Route::patch('/{session}/cancel', [ExamSessionController::class, 'cancel'])->whereNumber('session')->name('cancel');
L573: Route::post('/{session}/token', [ExamSessionController::class, 'issueToken'])->whereNumber('session')
L575: Route::post('/{session}/schedule', [ExamSessionController::class, 'schedule'])->whereNumber('session')->name('schedule');
```

**Migration kandidat:**
`2026_12_04_051224_create_exam_session_admissions_table.php`,
`2026_12_03_185159_create_exam_session_tables.php`

``` text
L10: Schema::create('exam_session_admissions', function (Blueprint $table) {
L18: $table->unique(['exam_session_id', 'student_id'], 'esa_student_unique');
L19: $table->unique(['school_id', 'id'], 'esa_school_id_unique');
L20: $table->index(['school_id', 'student_id'], 'esa_student_idx');
L21: $table->foreign(['school_id', 'exam_session_id'], 'esa_session_fk')
L22: ->references(['school_id', 'id'])->on('exam_sessions')->restrictOnDelete();
L23: $table->foreign(['school_id', 'student_id'], 'esa_user_fk')
L24: ->references(['school_id', 'id'])->on('users')->restrictOnDelete();
L25: $table->foreign(['exam_session_id', 'student_id'], 'esa_participant_fk')
L26: ->references(['exam_session_id', 'student_id'])->on('exam_session_participants')->restrictOnDelete();
```

``` text
L10: Schema::create('exam_sessions', function (Blueprint $table) {
L12: $table->foreignId('school_id')->constrained()->restrictOnDelete();
L28: $table->unique(['school_id','id'], 'es_school_id_unique');
L29: $table->unique(['school_id','exam_period_id','code'], 'es_period_code_unique');
L30: $table->index(['school_id','status','starts_at','ends_at'], 'es_window_idx');
L31: $table->foreign(['school_id','exam_period_id'], 'es_period_fk')->references(['school_id','id'])->on('exam_periods')->restrictOnDelete();
L32: $table->foreign(['school_id','created_by'], 'es_creator_fk')->references(['school_id','id'])->on('users')->restrictOnDelete();
L34: Schema::create('exam_session_exams', function (Blueprint $table) {
L43: $table->unique(['exam_session_id','position'], 'ese_position_unique');
L44: $table->unique(['exam_session_id','exam_version_id'], 'ese_version_unique');
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### A22 — Kartu per periode individual dan bulk

Status: **PARTIAL**.
`app/Services/Exams/PeriodParticipantCardService.php`. Kartu periode
individual/semua tersedia; filter kelas tidak ada; tautan kartu sesi
lama masih tampil. Uji periode multi-sesi dan kapasitas.
**Controller/entry:**
`app/Http/Controllers/PeriodParticipantCardController.php`

``` text
L10: public function index(Request $request, PeriodParticipantCardService $service)
L12: $role = $request->routeIs('admin.*') ? 'admin' : 'student';
L13: $input = $request->validate(['period_id' => ['nullable', 'integer', 'min:1']]);
L14: $periods = $service->periods($request->user(), $role);
L16: $data = $periodId ? $service->cards($request->user(), $role, $periodId) : ['cards' => collect()];
L21: public function print(Request $request, int $period, PeriodParticipantCardService $service)
L23: $role = $request->routeIs('admin.*') ? 'admin' : 'student';
L24: $input = $request->validate(['student' => ['nullable', 'integer', 'min:1']]);
L25: abort_if($role === 'student' && isset($input['student']), 403);
L26: $data = $service->cards($request->user(), $role, $period, isset($input['student']) ? (int) $input['student'] : null);
```

**Service/guard:** `app/Services/Exams/PeriodParticipantCardService.php`

``` text
L13: public function __construct(private ResultPublicationAccess $access) {}
L15: private function scoped(User $actor, string $role, callable $work): mixed
L18: return DB::transaction(function () use ($actor, $role, $schoolId, $work) {
L19: $school = School::query()->lockForUpdate()->findOrFail($schoolId);
L20: $fresh = User::query()->where('school_id', $schoolId)->findOrFail($actor->id);
L26: private function roster(int $schoolId, ?int $studentId)
L29: ->join('exam_sessions as s', function ($j) {
L30: $j->on('s.id', '=', 'r.exam_session_id')->on('s.school_id', '=', 'r.school_id');
L32: ->where('r.school_id', $schoolId)->where('s.status', 'scheduled')
L36: public function periods(User $actor, string $role)
L38: return $this->scoped($actor, $role, function ($school, $fresh) use ($role) {
L41: return DB::table('exam_periods')->where('school_id', $school->id)
L47: public function cards(User $actor, string $role, int $periodId, ?int $studentId = null): array
L49: return $this->scoped($actor, $role, function ($school, $fresh) use ($role, $periodId, $studentId) {
L52: $period = DB::table('exam_periods')->where('school_id', $sid)->where('id', $periodId)->first();
L53: abort_unless($period, 404);
L56: abort_if($members->isEmpty(), 404, 'Peserta tidak ditemukan.');
L57: abort_if($members->count() > 2000, 409, 'Pilih peserta secara individual.');
L58: $rows = (clone $base)->join('users as u', function ($j) {
L59: $j->on('u.id', '=', 'r.student_id')->on('u.school_id', '=', 'r.school_id');
L60: })->join('school_classes as c', function ($j) {
L61: $j->on('c.id', '=', 'r.school_class_id')->on('c.school_id', '=', 'r.school_id');
L66: abort_if($rows->count() > 20000 || $rows->pluck('student_id')->unique()->count() !== $members->count(), 409, 'Data peserta memerlukan peninjauan.');
L67: abort_unless($rows->count() === (clone $base)->count(), 409, 'Data kepesertaan tidak konsisten.');
L68: $sessions = $rows->pluck('session_id')->unique()->values();
L70: ->join('exam_versions as v', function ($j) { $j->on('v.id', '=', 'e.exam_version_id')->on('v.school_id', '=', 'e.school_id'); })
L71: ->join('exam_packages as p', function ($j) { $j->on('p.id', '=', 'v.exam_package_id')->on('p.school_id', '=', 'v.school_id'); })
L72: ->join('subjects as m', function ($j) { $j->on('m.id', '=', 'p.subject_id')->on('m.school_id', '=', 'p.school_id'); })
L73: ->where('e.school_id', $sid)->where('p.exam_period_id', $periodId)->whereIn('e.exam_session_id', $sessions)
L76: abort_if($exams->count() > 20000 || $exams->count() !== DB::table('exam_session_exams')->where('school_id', $sid)->whereIn('exam_session_id', $sessions)->count(), 409, 'Jadwal memerlukan peninjauan.');
L78: $cards = $rows->groupBy('student_id')->map(function ($group) use ($bySession) {
L81: 'sessions' => $group->map(function ($row) use ($bySession) {
L83: abort_if(!$items || $items->isEmpty(), 409, 'Jadwal ujian belum lengkap.');
```

**Test kandidat:** Tidak terpetakan; bukan bukti tidak ada implementasi.

``` text
Tidak ditemukan pada pemetaan ini.
```

**Route kandidat:**

``` text
L561: Route::get('/kartu-peserta', [\App\Http\Controllers\PeriodParticipantCardController::class, 'index'])->name('exam-cards.index');
L562: Route::get('/kartu-peserta/{period}/cetak', [\App\Http\Controllers\PeriodParticipantCardController::class, 'print'])->whereNumber('period')->middleware('throttle:10,1')->name('exam-cards.print');
L714: Route::get('/kartu-peserta', [\App\Http\Controllers\PeriodParticipantCardController::class, 'index'])->name('exam-cards.index');
L715: Route::get('/kartu-peserta/{period}/cetak', [\App\Http\Controllers\PeriodParticipantCardController::class, 'print'])->whereNumber('period')->middleware('throttle:10,1')->name('exam-cards.print');
```

**Migration kandidat:**
`2026_12_04_051224_create_exam_session_admissions_table.php`,
`2026_12_03_185159_create_exam_session_tables.php`

``` text
L10: Schema::create('exam_session_admissions', function (Blueprint $table) {
L18: $table->unique(['exam_session_id', 'student_id'], 'esa_student_unique');
L19: $table->unique(['school_id', 'id'], 'esa_school_id_unique');
L20: $table->index(['school_id', 'student_id'], 'esa_student_idx');
L21: $table->foreign(['school_id', 'exam_session_id'], 'esa_session_fk')
L22: ->references(['school_id', 'id'])->on('exam_sessions')->restrictOnDelete();
L23: $table->foreign(['school_id', 'student_id'], 'esa_user_fk')
L24: ->references(['school_id', 'id'])->on('users')->restrictOnDelete();
L25: $table->foreign(['exam_session_id', 'student_id'], 'esa_participant_fk')
L26: ->references(['exam_session_id', 'student_id'])->on('exam_session_participants')->restrictOnDelete();
```

``` text
L10: Schema::create('exam_sessions', function (Blueprint $table) {
L12: $table->foreignId('school_id')->constrained()->restrictOnDelete();
L28: $table->unique(['school_id','id'], 'es_school_id_unique');
L29: $table->unique(['school_id','exam_period_id','code'], 'es_period_code_unique');
L30: $table->index(['school_id','status','starts_at','ends_at'], 'es_window_idx');
L31: $table->foreign(['school_id','exam_period_id'], 'es_period_fk')->references(['school_id','id'])->on('exam_periods')->restrictOnDelete();
L32: $table->foreign(['school_id','created_by'], 'es_creator_fk')->references(['school_id','id'])->on('users')->restrictOnDelete();
L34: Schema::create('exam_session_exams', function (Blueprint $table) {
L43: $table->unique(['exam_session_id','position'], 'ese_position_unique');
L44: $table->unique(['exam_session_id','exam_version_id'], 'ese_version_unique');
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### A23 — Monitoring progres dan heartbeat

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/Staff/ExamMonitoringController.php`

``` text
L11: private function prefix(Request $r): string
L12: { return $r->user()->isAdmin()?'admin.exam-monitoring.':'teacher.exam-monitoring.'; }
L14: private function snapshot(Request $r,int $session,ExamMonitoringService $service): array
L16: $data=$r->validate(['page'=>['sometimes','integer','min:1','max:1000']]);
L17: $out=$service->snapshot($r->user(),$session,(int)($data['page']??1));
L18: foreach($out['rows'] as &$row) $row['detail_url']=route($this->prefix($r).'participant',[$session,$row['student_id']]);
L23: public function index(Request $r,ExamMonitoringService $service): View
L24: { return view('staff.exam-monitoring.index',$service->listing($r->user())+['prefix'=>$this->prefix($r)]); }
L26: public function show(Request $r,int $session,ExamMonitoringService $service): View
L27: { return view('staff.exam-monitoring.show',['snapshot'=>$this->snapshot($r,$session,$service),'prefix'=>$this->prefix($r),'labels'=>ExamMonitoringService::LABELS]); }
L29: public function poll(Request $r,int $session,ExamMonitoringService $service): JsonResponse
L30: { return response()->json($this->snapshot($r,$session,$service))->header('Cache-Control','private, no-store, max-age=0'); }
L32: public function participant(Request $r,int $session,int $student,ExamMonitoringService $service): View
L34: return view('staff.exam-monitoring.participant',$service->participant($r->user(),$session,$student)+[
L35: 'prefix'=>$this->prefix($r),'securityPrefix'=>$r->user()->isAdmin()?'admin.exam-security.':'teacher.exam-security.']);
```

**Service/guard:** `app/Services/Exams/ExamMonitoringService.php`

``` text
L19: private function visible(User $actor): Builder
L21: abort_unless(($actor->isAdmin() || $actor->isTeacher()) && $actor->canAccessSchool(),403);
L22: abort_unless(config('app.timezone')==='UTC' && date_default_timezone_get()==='UTC',503);
L23: $q=ExamSession::query()->where('school_id',$actor->school_id)->where('status','scheduled');
L25: $q->whereHas('supervisors',fn($u)=>$u->where('users.id',$actor->id)->where('users.school_id',$actor->school_id));
L30: public function listing(User $actor): array
L32: $sessions=$this->visible($actor)->select(['id','school_id','name','code','timezone','starts_at','ends_at'])
L37: private function session(User $actor,int $id): ExamSession
L38: { return $this->visible($actor)->select('id','school_id','name','code','timezone','starts_at','ends_at','status')->findOrFail($id); }
L40: private function iso($date): ?string
L43: private function latest(array $values): ?string
L50: private function stats(string $table,ExamSession $s,bool $main)
L52: $q=DB::table($table)->where('school_id',$s->school_id)
L53: ->whereIn('exam_attempt_id',ExamAttempt::query()->select('id')->where('school_id',$s->school_id)->where('exam_session_id',$s->id))
L59: private function collect(ExamSession $s): array
L62: $plan=$s->exams()->where('school_id',$s->school_id)->with(['examVersion'=>fn($q)=>$q->select('id','school_id','title')->withCount(['practiceAssignments','questionAssignments'])])->get();
L63: $roster=$s->participants()->where('school_id',$s->school_id)->with(['student'=>fn($q)=>$q->select('id','school_id','name','nisn','is_active'),
L64: 'schoolClass'=>fn($q)=>$q->select('id','school_id','grade','name')])->orderBy('student_id')->get();
L65: $grants=ExamSessionAdmission::query()->where('school_id',$s->school_id)->where('exam_session_id',$s->id)
L67: $attempts=ExamAttempt::query()->where('school_id',$s->school_id)->where('exam_session_id',$s->id)
L71: $j->on('h.exam_attempt_id','=','a.id')->on('h.school_id','=','a.school_id');
L73: $j->on('g.school_id','=','a.school_id')->on('g.exam_session_id','=','a.exam_session_id')->on('g.student_id','=','a.student_id');
L74: })->where('a.school_id',$s->school_id)->where('a.exam_session_id',$s->id)->whereColumn('h.binding_hash','g.browser_hash')
L78: $events=DB::table('exam_security_events')->where('school_id',$s->school_id)
L79: ->whereIn('exam_attempt_id',ExamAttempt::query()->select('id')->where('school_id',$s->school_id)->where('exam_session_id',$s->id))
L81: $recoveries=DB::table('exam_admission_recoveries')->where('school_id',$s->school_id)
L82: ->whereIn('exam_session_admission_id',ExamSessionAdmission::query()->select('id')->where('school_id',$s->school_id)->where('exam_session_id',$s->id))
L97: $invalid=$invalid || !$v || (int)$v->school_id!==(int)$s->school_id || ($a && (!$grant || $a->planned_revision!==$planned->planned_revision))
L136: public function snapshot(User $actor,int $session,int $page=1): array
L150: public function participant(User $actor,int $session,int $student): array
L153: abort_unless($s->participants()->where('school_id',$s->school_id)->where('student_id',$student)->exists(),404);
L155: abort_unless($row,404);
L157: $events=ExamSecurityEvent::query()->where('school_id',$s->school_id)->whereIn('exam_attempt_id',$ids)
L159: $grant=ExamSessionAdmission::query()->where('school_id',$s->school_id)->where('exam_session_id',$s->id)->where('student_id',$student)->first(['id','admitted_at']);
L160: $recovery=$grant?ExamAdmissionRecovery::query()->where('school_id',$s->school_id)->where('exam_session_admission_id',$grant->id)->latest('id')->limit(15)->get(['status','created_at','decided_at','expires_at']):collect();
```

**Test kandidat:** `tests/Feature/ExamMonitoringTest.php`

``` text
L308: public function test_admin_lists_scheduled_sessions_not_drafts(): void
L315: public function test_assigned_teacher_can_list_view_poll_and_view_detail(): void
L323: public function test_unassigned_teacher_cannot_access_any_session_endpoint(): void
L331: public function test_student_cannot_open_staff_monitoring_routes(): void
L340: public function test_foreign_school_staff_cannot_list_or_access_session(): void
L349: public function test_non_roster_student_cannot_be_accessed_by_detail_id(): void
L354: public function test_roster_includes_students_without_grant_or_attempt(): void
L361: public function test_admission_without_preparation_is_not_started_with_admitted_flag(): void
L367: public function test_prepared_attempt_has_no_running_countdown(): void
L372: public function test_practice_counts_saved_practice_answers_only(): void
L381: public function test_completed_practice_is_not_completed_exam(): void
L387: public function test_main_counts_answers_flags_and_remaining_time(): void
L394: public function test_due_main_is_not_complete_until_worker_commits(): void
L400: public function test_blocked_state_and_security_counter_visible(): void
```

**Route kandidat:**

``` text
L171: Route::get('/', [ExamMonitoringController::class, 'index'])->name('index');
L172: Route::get('/{session}/data', [ExamMonitoringController::class, 'poll'])->whereNumber('session')->middleware('throttle:60,1')->name('poll');
L173: Route::get('/{session}/peserta/{student}', [ExamMonitoringController::class, 'participant'])->whereNumber(['session', 'student'])->name('participant');
L174: Route::get('/{session}', [ExamMonitoringController::class, 'show'])->whereNumber('session')->name('show');
L606: Route::get('/', [ExamMonitoringController::class, 'index'])->name('index');
L607: Route::get('/{session}/data', [ExamMonitoringController::class, 'poll'])->whereNumber('session')->middleware('throttle:60,1')->name('poll');
L608: Route::get('/{session}/peserta/{student}', [ExamMonitoringController::class, 'participant'])->whereNumber(['session', 'student'])->name('participant');
L609: Route::get('/{session}', [ExamMonitoringController::class, 'show'])->whereNumber('session')->name('show');
```

**Migration kandidat:**
`2026_12_04_094427_add_practice_engine_to_exam_attempts.php`,
`2026_12_04_083826_create_exam_attempts_and_admission_recoveries_tables.php`,
`2026_12_05_053904_add_main_exam_engine_to_exam_attempts.php`,
`2026_12_06_051207_add_supervisor_controls_to_exam_attempts.php`,
`2026_12_06_125838_add_answer_evaluation_to_exam_attempts_and_questions.php`

``` text
L9: Schema::table('exam_attempts', function (Blueprint $table) {
L16: Schema::create('exam_practice_answers', function (Blueprint $table) {
L24: $table->unique(['exam_attempt_id','question_version_id'],'epa_attempt_question_unique');
L25: $table->foreign(['school_id','exam_attempt_id'],'epa_attempt_fk')
L26: ->references(['school_id','id'])->on('exam_attempts')->restrictOnDelete();
L27: $table->foreign(['school_id','question_version_id'],'epa_question_fk')
L28: ->references(['school_id','id'])->on('question_versions')->restrictOnDelete();
L33: Schema::dropIfExists('exam_practice_answers');
L34: Schema::table('exam_attempts', function (Blueprint $table) {
```

``` text
L10: Schema::create('exam_attempts', function (Blueprint $table) {
L21: $table->unique(['exam_session_id','student_id','exam_version_id'], 'ea_student_exam_unique');
L22: $table->unique(['school_id','id'], 'ea_school_id_unique');
L23: $table->index(['school_id','student_id','status'], 'ea_student_idx');
L24: $table->foreign(['school_id','exam_session_id'], 'ea_session_fk')
L25: ->references(['school_id','id'])->on('exam_sessions')->restrictOnDelete();
L26: $table->foreign(['school_id','student_id'], 'ea_user_fk')
L27: ->references(['school_id','id'])->on('users')->restrictOnDelete();
L28: $table->foreign(['school_id','exam_version_id'], 'ea_version_fk')
L29: ->references(['school_id','id'])->on('exam_versions')->restrictOnDelete();
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### A24 — Pengawasan pelanggaran

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/Staff/ExamSecurityController.php`

``` text
L10: private function prefix(Request $r): string
L12: return $r->user()->isAdmin() ? 'admin.exam-security.' : 'teacher.exam-security.';
L14: public function index(Request $r, ExamSecurityService $service): View
L16: return view('staff.exam-security.index', $service->listing($r->user()) + ['prefix' => $this->prefix($r)]);
L18: public function show(Request $r, int $attempt, ExamSecurityService $service): View
L20: return view('staff.exam-security.show', $service->history($r->user(), $attempt) + ['prefix' => $this->prefix($r)]);
L22: public function block(Request $r, int $attempt, ExamSecurityService $service): RedirectResponse
L24: $service->manualBlock($r->user(), $attempt, $r->all());
L25: return redirect()->route($this->prefix($r) . 'show', $attempt)->with('success', 'Akses ujian diblokir. Waktu tetap berjalan.');
L27: public function extend(Request $r, int $attempt, ExamSecurityService $service): RedirectResponse
L29: $service->extend($r->user(), $attempt, $r->all());
L30: return redirect()->route($this->prefix($r) . 'show', $attempt)->with('success', 'Tambahan waktu tercatat.');
L32: public function unblock(Request $r, int $attempt, ExamSecurityService $service): RedirectResponse
L34: $service->unblock($r->user(), $attempt, $r->all());
L35: return redirect()->route($this->prefix($r) . 'show', $attempt)->with('success', 'Akses ujian dibuka kembali. Waktu ujian tetap berjalan.');
```

**Service/guard:** `app/Services/Exams/ExamSecurityService.php`

``` text
L6: use Illuminate\Validation\ValidationException;
L9: public function __construct(private readonly ExamAdmissionService $admission,private readonly ExamAttemptService $attempts) {}
L10: public static function tolerance(ExamAttempt $a): int
L14: abort_unless(is_int($n)&&$n>=0&&$n<=20&&($c['fullscreen_required']??null)===true,409,'Aturan pengawasan tidak konsisten.');
L17: public static function state(ExamAttempt $a): array
L22: private function input(array $input,array $rules): array
L25: throw ValidationException::withMessages(['request'=>'Data permintaan tidak valid.']);
L28: private function event(ExamAttempt $a,User $actor,?string $id,string $kind,bool $counted,?string $reason=null): void
L31: $e->forceFill(['school_id'=>$a->school_id,'exam_attempt_id'=>$a->id,'actor_id'=>$actor->id,
L37: public function report(User $actor,int $session,string $browser,?string $agent,array $input): array
L44: abort_unless((int)$d['attempt_id']===(int)$a->id&&$a->status===ExamAttempt::IN_PROGRESS&&now('UTC')<$a->main_deadline_at,409,'Ujian tidak aktif.');
L47: abort_unless((int)$d['epoch']===$a->security_epoch,409,'Akses telah berubah. Muat ulang halaman.');
L48: $prior=ExamSecurityEvent::query()->where('school_id',$a->school_id)->where('exam_attempt_id',$a->id)->where('event_id',$d['event_id'])->first();
L50: abort_unless($prior->kind===$d['kind']&&$prior->security_epoch===$a->security_epoch,409,'Referensi pelanggaran tidak sesuai.');
L67: private function staff(User $actor): void
L69: abort_unless(($actor->isAdmin()||$actor->isTeacher())&&$actor->canAccessSchool(),403);
L70: abort_unless(config('app.timezone')==='UTC'&&date_default_timezone_get()==='UTC',503);
L72: private function visible(User $actor): Builder
L75: return ExamAttempt::query()->where('school_id',$actor->school_id)->whereHas('session',function($q)use($actor){
L76: $q->where('school_id',$actor->school_id);
L77: if($actor->isTeacher()) $q->whereHas('supervisors',fn($s)=>$s->where('users.id',$actor->id)->where('users.school_id',$actor->school_id));
L80: public function listing(User $actor): array
L86: public function history(User $actor,int $attempt): array
L89: return ['attempt'=>$a,'events'=>ExamSecurityEvent::query()->where('school_id',$a->school_id)->where('exam_attempt_id',$a->id)->with('actor')->latest('id')->paginate(30)];
L91: private function activeStaffAttempt(User $actor,int $attempt,\Closure $callback): ExamAttempt
L94: return DB::transaction(function()use($actor,$attempt,$callback){
L95: $school=School::query()->lockForUpdate()->findOrFail($actor->school_id);
L97: $a=$this->visible($fresh)->lockForUpdate()->findOrFail($attempt); $s=$a->session;
L98: abort_unless($s->status==='scheduled' && $a->status===ExamAttempt::IN_PROGRESS && $a->main_deadline_at && now('UTC')<$a->main_deadline_at && now('UTC')<$s->ends_at,409,'Ujian tidak aktif.');
L99: $row=$s->exams()->where('school_id',$a->school_id)->where('exam_version_id',$a->exam_version_id)->with('examVersion')->firstOrFail();
L100: abort_unless($row->planned_revision===$a->planned_revision && $row->examVersion->draft_revision===$a->planned_revision && $row->examVersion->status==='published' && $row->examVersion->published_at!==null,409,'Versi ujian tidak konsisten.');
L102: abort_unless($student->isStudent() && $s->participants()->where('school_id',$a->school_id)->where('student_id',$a->student_id)->exists(),409,'Peserta tidak sesuai jadwal.');
L104: abort_unless((int)$current->id===(int)$a->id,409,'Urutan ujian tidak sesuai.');
L110: public function manualBlock(User $actor,int $attempt,array $input): ExamAttempt
L113: $reason=trim($d['reason']); if($reason==='') throw ValidationException::withMessages(['reason'=>'Alasan wajib diisi.']);
```

**Test kandidat:** `tests/Feature/ExamSecurityTest.php`

``` text
L270: public function test_main_page_has_fullscreen_gate_and_published_tolerance(): void
L277: public function test_first_report_is_counted_and_uses_server_time(): void
L283: public function test_same_event_id_replayed_without_increment(): void
L290: public function test_event_id_reuse_with_different_kind_is_rejected(): void
L296: public function test_clustered_fullscreen_and_visibility_are_deduplicated(): void
L302: public function test_suppressed_event_retry_never_becomes_counted(): void
L308: public function test_boundary_three_seconds_counts_new_report(): void
L313: public function test_tolerance_two_blocks_third_not_second(): void
L321: public function test_zero_tolerance_blocks_first_and_more_events_do_not_increment(): void
L327: public function test_block_hides_questions_and_keeps_deadline(): void
L334: public function test_block_rejects_manual_sync_and_start_retry(): void
L342: public function test_block_rejects_media_before_lookup(): void
L347: public function test_block_rejects_receipt_replay_and_preserves_answer_flag_position(): void
L355: public function test_report_strict_payload_and_network_not_violation(): void
```

**Route kandidat:**

``` text
L163: Route::get('/', [ExamSecurityController::class, 'index'])->name('index');
L164: Route::get('/{attempt}', [ExamSecurityController::class, 'show'])->whereNumber('attempt')->name('show');
L165: Route::post('/{attempt}/unblock', [ExamSecurityController::class, 'unblock'])->whereNumber('attempt')->name('unblock');
L166: Route::post('/{attempt}/block', [ExamSecurityController::class, 'block'])->whereNumber('attempt')->middleware('throttle:20,1,exam-supervisor')->name('block');
L167: Route::post('/{attempt}/extend', [ExamSecurityController::class, 'extend'])->whereNumber('attempt')->middleware('throttle:20,1,exam-supervisor')->name('extend');
L598: Route::get('/', [ExamSecurityController::class, 'index'])->name('index');
L599: Route::get('/{attempt}', [ExamSecurityController::class, 'show'])->whereNumber('attempt')->name('show');
L600: Route::post('/{attempt}/unblock', [ExamSecurityController::class, 'unblock'])->whereNumber('attempt')->name('unblock');
L601: Route::post('/{attempt}/block', [ExamSecurityController::class, 'block'])->whereNumber('attempt')->middleware('throttle:20,1,exam-supervisor')->name('block');
L602: Route::post('/{attempt}/extend', [ExamSecurityController::class, 'extend'])->whereNumber('attempt')->middleware('throttle:20,1,exam-supervisor')->name('extend');
L745: Route::post('/{session}/ujian/pengawasan/laporan', [StudentExamSecurityController::class, 'report'])
```

**Migration kandidat:**
`2026_12_05_072141_add_exam_security_to_attempts.php`

``` text
L8: Schema::table('exam_attempts',function(Blueprint $table){
L15: Schema::create('exam_security_events',function(Blueprint $table){
L22: $table->unique(['exam_attempt_id','event_id'],'ese_event_unique');
L23: $table->index(['school_id','exam_attempt_id','id'],'ese_history_idx');
L24: $table->foreign(['school_id','exam_attempt_id'],'ese_attempt_fk')->references(['school_id','id'])->on('exam_attempts')->restrictOnDelete();
L25: $table->foreign(['school_id','actor_id'],'ese_actor_fk')->references(['school_id','id'])->on('users')->restrictOnDelete();
L30: Schema::dropIfExists('exam_security_events');
L31: Schema::table('exam_attempts',fn(Blueprint $table)=>$table->dropColumn(['violation_total','violation_cycle','security_epoch','blocked_at','last_violation_at']));
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### A25 — Pemulihan akses

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/Staff/ExamRecoveryController.php`

``` text
L12: private function prefix(Request $request): string
L13: { return $request->user()->isAdmin()?'admin.exam-recoveries.':'teacher.exam-recoveries.'; }
L14: public function index(Request $request,ExamRecoveryService $recovery): View
L16: return view('staff.exam-recoveries.index',['records'=>$recovery->listing($request->user()),'prefix'=>$this->prefix($request)]);
L18: public function approve(Request $request,int $recovery,ExamRecoveryService $service): RedirectResponse
L20: $service->decide($request->user(),$recovery,$request->all(),true);
L21: return redirect()->route($this->prefix($request).'index')->with('success','Akses browser berhasil dipindahkan.');
L23: public function reject(Request $request,int $recovery,ExamRecoveryService $service): RedirectResponse
L25: $service->decide($request->user(),$recovery,$request->all(),false);
L26: return redirect()->route($this->prefix($request).'index')->with('success','Permintaan pemulihan ditolak.');
```

**Service/guard:** `app/Services/Exams/ExamRecoveryService.php`

``` text
L10: use Illuminate\Validation\ValidationException;
L14: public function __construct(private readonly ExamAdmissionService $admission,
L17: private function reason(array $input,bool $staff=false): string
L21: throw ValidationException::withMessages(['request'=>'Data permintaan tidak valid.']);
L27: if ($reason==='') throw ValidationException::withMessages(['reason'=>'Alasan wajib diisi.']);
L31: private function assertRecoverable(User $student,ExamSession $session,int $minutes): void
L38: private function queue(ExamSessionAdmission $grant): Builder
L40: return ExamAdmissionRecovery::query()->where('school_id',$grant->school_id)
L44: public function request(User $student,int $id,string $browser,?string $agent,array $input): ExamAdmissionRecovery
L55: throw ValidationException::withMessages(['reason'=>'Terlalu banyak permintaan aktif. Hubungi pengawas.']);
L58: $r->school_id=$grant->school_id;
L72: public function studentHistory(User $student,int $id,string $browser,?string $agent): array
L83: private function staff(User $actor): void
L85: abort_unless(($actor->isAdmin() || $actor->isTeacher()) && $actor->canAccessSchool(),403);
L86: abort_unless(config('app.timezone')==='UTC' && date_default_timezone_get()==='UTC',503);
L89: private function visible(User $actor): Builder
L92: return ExamAdmissionRecovery::query()->where('school_id',$actor->school_id)
L94: $q->where('school_id',$actor->school_id);
L96: ->where('users.school_id',$actor->school_id));
L99: private function mutate(User $actor,Closure $callback): mixed
L102: return DB::transaction(function() use ($actor,$callback) {
L103: $school=School::query()->lockForUpdate()->findOrFail($actor->school_id);
L110: public function listing(User $actor): LengthAwarePaginator
L117: public function decide(User $actor,int $id,array $input,bool $approve): ExamAdmissionRecovery
L121: $r=$this->visible($actor)->lockForUpdate()->findOrFail($id);
L122: abort_unless($r->effectiveStatus()==='pending',409,'Permintaan tidak lagi aktif.');
L123: $grant=ExamSessionAdmission::query()->where('school_id',$actor->school_id)
L124: ->lockForUpdate()->findOrFail($r->exam_session_admission_id);
L125: abort_unless(hash_equals($grant->browser_hash,$r->from_browser_hash)
L127: $session=ExamSession::query()->where('school_id',$actor->school_id)->lockForUpdate()->findOrFail($grant->exam_session_id);
L128: abort_unless($session->status==='scheduled' && now('UTC') >= $session->starts_at && now('UTC') < $session->ends_at,409,
```

**Test kandidat:** `tests/Feature/ExamAttemptRecoveryTest.php`

``` text
L189: public function test_preparation_link_and_attempt_page_require_grant(): void
L198: public function test_prepare_pins_version_and_never_starts_timer(): void
L211: public function test_get_never_creates_attempt_and_output_has_no_question_content(): void
L220: public function test_repeated_prepare_and_token_rotation_keep_attempt(): void
L229: public function test_client_cannot_choose_version_or_status_and_must_confirm(): void
L237: public function test_first_exam_selected_and_later_exam_locked(): void
L265: public function test_new_version_of_package_does_not_replace_pinned_attempt(): void
L281: public function test_attempt_rechecks_remaining_time_and_license(): void
L291: public function test_other_browser_cannot_prepare_or_read_attempt(): void
L299: public function test_attempt_scope_other_student_and_staff(): void
L306: public function test_recovery_requires_existing_grant_and_different_browser(): void
L314: public function test_recovery_request_is_bound_and_idempotent_without_transfer(): void
L328: public function test_recovery_status_is_visible_only_to_requesting_browser(): void
L336: public function test_admin_approval_transfers_grant_and_keeps_prepared_attempt(): void
```

**Route kandidat:**

``` text
L155: Route::get('/', [ExamRecoveryController::class, 'index'])->name('index');
L156: Route::post('/{recovery}/approve', [ExamRecoveryController::class, 'approve'])
L158: Route::post('/{recovery}/reject', [ExamRecoveryController::class, 'reject'])
L590: Route::get('/', [ExamRecoveryController::class, 'index'])->name('index');
L591: Route::post('/{recovery}/approve', [ExamRecoveryController::class, 'approve'])
L593: Route::post('/{recovery}/reject', [ExamRecoveryController::class, 'reject'])
```

**Migration kandidat:** Tidak terpetakan langsung. **Acceptance belum
dijalankan:** jalankan jalur valid fitur ini, input invalid, role yang
tidak berhak dan sekolah lain jika relevan; periksa perubahan
DB/rollback untuk mutasi, serta tampilan dan jalur navigasi. Cocokkan
assertion test dengan kebutuhan spesifik sebelum menyatakan COMPLETE.

### A26 — Koreksi uraian

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/Staff/EssayGradingController.php`

``` text
L17: private function prefix(Request $request): string
L19: return $request->user()->isAdmin() ? 'admin.essay-grading.' : 'teacher.essay-grading.';
L22: public function index(Request $request, EssayGradingAccess $access): View
L24: $filters = $request->validate([
L30: return view('staff.essay-grading.index', $access->listing($request->user(), $filters) + ['prefix' => $this->prefix($request)]);
L33: public function show(Request $request, int $attempt, EssayGradingService $grading): View
L35: $prefix = $this->prefix($request);
L36: return view('staff.essay-grading.show', $grading->show($request->user(), $attempt, $prefix) + compact('prefix'));
L39: public function media(Request $request, int $attempt, int $version, int $media, EssayGradingService $grading): StreamedResponse
L41: return $grading->media($request->user(), $attempt, $version, $media);
L44: public function store(Request $request, int $attempt, int $version, EssayGradingAccess $access, EssayGradingService $grading): RedirectResponse
L47: $access->record($request->user(), $attempt);
L48: $data = $request->validate([
L57: $grading->grade($request->user(), $attempt, $version, $data);
L58: return redirect()->route($this->prefix($request).'show', $attempt)->with('success', 'Koreksi berhasil disimpan.');
```

**Service/guard:** `app/Services/Exams/EssayGradingService.php`

``` text
L16: use Illuminate\Validation\ValidationException;
L22: public function __construct(
L30: private function history(ExamAttemptQuestion $question): Builder
L33: ->where('exam_essay_grades.school_id', $question->school_id)
L38: private function essays(ExamAttempt $attempt): Collection
L45: private function essay(Collection $rows, int $versionId): ExamAttemptQuestion
L48: abort_unless($question, 404);
L52: private function formatCredit(float $value): string
L54: abort_unless(is_finite($value) && $value >= 0 && $value <= 1, 409);
L58: private function current(ExamAttempt $attempt, ExamAttemptQuestion $question): array
L63: } catch (LogicException|ValidationException|\JsonException $e) {
L66: abort_unless($result['status'] === ExamAttemptQuestion::PENDING_MANUAL && $result['credit'] === null, 409);
L69: abort_unless($question->evaluation_status === ExamAttemptQuestion::PENDING_MANUAL
L79: } catch (LogicException|ValidationException|\JsonException $e) {
L82: abort_unless($question->evaluation_status === ExamAttemptQuestion::EVALUATED
L91: private function attempt(User $actor, int $id): ExamAttempt
L93: return ExamAttempt::query()->where('school_id', $actor->school_id)->findOrFail($id);
L96: public function show(User $actor, int $id, string $prefix): array
L106: ->join('users as grader', function ($j) {
L108: ->on('grader.school_id', '=', 'exam_essay_grades.school_id');
L125: abort_if($rows === [], 404);
L129: public function media(User $actor, int $id, int $versionId, int $mediaId): StreamedResponse
L137: public function grade(User $actor, int $id, int $versionId, array $data): void
L140: DB::transaction(function () use ($actor, $id, $versionId, $data) {
L141: School::query()->lockForUpdate()->findOrFail($actor->school_id);
L144: $attempt = ExamAttempt::query()->where('school_id', $fresh->school_id)->lockForUpdate()->findOrFail($id);
L145: ExamAttemptQuestion::query()->where('school_id', $fresh->school_id)
L146: ->where('exam_attempt_id', $id)->orderBy('id')->lockForUpdate()->get(['id']);
L149: abort_unless($current['revision'] === (int) $data['revision'], 409,
L156: throw ValidationException::withMessages(['points' => 'Poin harus berupa bilangan bulat.']);
L162: throw ValidationException::withMessages(['points' => 'Jawaban kosong harus diberi nol pada seluruh kriteria.']);
L166: throw ValidationException::withMessages(['reason' => 'Alasan koreksi ulang wajib diisi.']);
L169: throw ValidationException::withMessages(['points' => 'Poin tidak berubah. Tidak ada koreksi baru untuk disimpan.']);
L173: 'school_id' => $fresh->school_id,
```

**Test kandidat:** `tests/Support/EssayGradingCases.php`

``` text
L66: public function test_essay_grading_admin_list_and_detail_show_pinned_rubric(): void
L77: public function test_essay_grading_initial_credit_preserves_answer_and_attempt(): void
L97: public function test_essay_grading_regrade_appends_history(): void
L111: public function test_essay_grading_rejects_stale_revision(): void
L121: public function test_essay_grading_regrade_requires_reason_and_changed_points(): void
L131: public function test_essay_grading_rejects_invalid_points_and_keys(): void
L146: public function test_essay_grading_empty_answer_can_only_receive_zero(): void
L156: public function test_essay_grading_teacher_assignment_allows_read_and_write(): void
L166: public function test_essay_grading_supervisor_without_assignment_cannot_access(): void
L175: public function test_essay_grading_revoked_assignment_denies_stale_form(): void
L185: public function test_essay_grading_assignment_to_other_class_is_not_enough(): void
L195: public function test_essay_grading_school_isolation_at_service_boundary(): void
L203: public function test_essay_grading_student_cannot_access_staff_routes(): void
L212: public function test_essay_grading_closed_session_required(): void
```

**Route kandidat:**

``` text
L178: Route::get('/', [EssayGradingController::class, 'index'])->name('index');
L179: Route::get('/{attempt}', [EssayGradingController::class, 'show'])->whereNumber('attempt')->name('show');
L180: Route::get('/{attempt}/soal/{version}/media/{media}', [EssayGradingController::class, 'media'])
L182: Route::post('/{attempt}/soal/{version}', [EssayGradingController::class, 'store'])
L613: Route::get('/', [EssayGradingController::class, 'index'])->name('index');
L614: Route::get('/{attempt}', [EssayGradingController::class, 'show'])->whereNumber('attempt')->name('show');
L615: Route::get('/{attempt}/soal/{version}/media/{media}', [EssayGradingController::class, 'media'])
L617: Route::post('/{attempt}/soal/{version}', [EssayGradingController::class, 'store'])
```

**Migration kandidat:**
`2026_12_06_131517_create_exam_essay_grades_table.php`

``` text
L11: Schema::create('exam_essay_grades', function (Blueprint $table) {
L23: $table->unique(['exam_attempt_id', 'question_version_id', 'revision'], 'eeg_revision_unique');
L24: $table->index(['school_id', 'exam_attempt_id', 'question_version_id'], 'eeg_school_attempt_idx');
L25: $table->foreign(['school_id', 'exam_attempt_id'], 'eeg_attempt_fk')
L26: ->references(['school_id', 'id'])->on('exam_attempts')->restrictOnDelete();
L27: $table->foreign(['exam_attempt_id', 'question_version_id'], 'eeg_snapshot_fk')
L28: ->references(['exam_attempt_id', 'question_version_id'])->on('exam_attempt_questions')->restrictOnDelete();
L29: $table->foreign(['school_id', 'question_version_id'], 'eeg_version_fk')
L30: ->references(['school_id', 'id'])->on('question_versions')->restrictOnDelete();
L31: $table->foreign(['school_id', 'actor_id'], 'eeg_actor_fk')
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### A27 — Penilaian reguler

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Console/Commands/CalculateRegularScores.php`

``` text
L14: public function handle(RegularExamScoringService $service): int
L16: $school = $this->option('school');
L17: $attempt = $this->option('attempt');
L23: $this->error('Both valid school and attempt IDs are required.');
L26: $status = $service->calculate($s, $a);
L27: $this->info('Regular scoring: '.$status);
L30: $c = $service->sweep();
L31: $this->info('Created: '.$c['created'].' | Unchanged: '.$c['unchanged']
L35: $this->error('Regular scoring unavailable or inconsistent input.');
```

**Service/guard:** `app/Services/Exams/RegularExamScoringService.php`

``` text
L27: public function __construct(
L34: private function requireValid(bool $valid): void
L41: private function utc(): void
L47: private function reference(ExamAttempt $attempt): array
L49: $session = ExamSession::query()->where('school_id', $attempt->school_id)
L51: $assignment = $session->exams()->where('school_id', $attempt->school_id)
L58: && (int) $version->school_id === (int) $attempt->school_id
L59: && (int) $package->school_id === (int) $attempt->school_id
L73: private function decimal(float $value): string
L79: private function essayHistory(ExamAttemptQuestion $q): Builder
L81: return DB::table('exam_essay_grades')->where('school_id', $q->school_id)
L86: private function item(ExamAttempt $attempt, ExamAttemptQuestion $q): ?array
L133: private function canonical(array $value): array
L147: private function encode(array $value): string
L152: private function ledger(int $schoolId, int $attemptId): Builder
L154: return DB::table('exam_regular_scores')->where('school_id', $schoolId)
L159: public function calculate(int $schoolId, int $attemptId): string
L162: return DB::transaction(function () use ($schoolId, $attemptId) {
L163: if (!School::query()->lockForUpdate()->find($schoolId)) {
L166: $attempt = ExamAttempt::query()->where('school_id', $schoolId)
L167: ->lockForUpdate()->find($attemptId);
L177: ExamAttemptQuestion::query()->where('school_id', $schoolId)
L178: ->where('exam_attempt_id', $attemptId)->orderBy('id')->lockForUpdate()->get(['id']);
L203: 'school_id' => $schoolId,
L221: && ($previous['school_id'] ?? null) === $schoolId
L254: 'school_id' => $schoolId,
L268: public function sweep(): array
L272: DB::table('exam_attempts as a')->join('exam_versions as v', function ($j) {
L273: $j->on('v.id', '=', 'a.exam_version_id')->on('v.school_id', '=', 'a.school_id');
L274: })->select('a.id as id', 'a.school_id')
L279: ->whereNotExists(function (Builder $q) {
L281: ->whereColumn('eq.school_id', 'a.school_id')
L284: })->whereNotExists(function (Builder $q) {
L286: ->whereColumn('rs.school_id', 'a.school_id')
L288: ->whereRaw('rs.essay_grade_watermark >= COALESCE((SELECT MAX(g.id) FROM exam_essay_grades g WHERE g.school_id = a.school_id AND g.exam_attempt_id = a.id), 0)');
```

**Test kandidat:** `tests/Support/RegularScoringCases.php`

``` text
L81: public function test_regular_scoring_equal_and_partial_credit(): void
L88: public function test_regular_scoring_by_type_uses_published_configuration(): void
L96: public function test_regular_scoring_individual_weights_from_snapshot(): void
L103: public function test_regular_scoring_blank_objective_is_zero(): void
L110: public function test_regular_scoring_waits_for_essay_and_scheduler_calculates_after_grade(): void
L122: public function test_regular_scoring_blank_essay_waits_for_explicit_zero(): void
L131: public function test_regular_scoring_regrade_same_second_creates_new_revision(): void
L147: public function test_regular_scoring_idempotent_and_preserves_existing_rows(): void
L161: public function test_regular_scoring_skips_active_and_pending_attempts(): void
L170: public function test_regular_scoring_excludes_response_based(): void
L178: public function test_regular_scoring_school_scope(): void
L186: public function test_regular_scoring_rejects_inconsistent_objective_credit(): void
L194: public function test_regular_scoring_ledger_insert_rolls_back_on_failure(): void
L211: public function test_regular_scoring_scheduler_and_student_completion_privacy(): void
```

**Route kandidat:**

``` text
Tidak terpetakan langsung; periksa route group/entry terkait.
```

**Migration kandidat:**
`2026_12_06_135008_create_exam_regular_scores_table.php`

``` text
L11: Schema::create('exam_regular_scores', function (Blueprint $table) {
L22: $table->unique(['exam_attempt_id', 'revision'], 'ers_revision_unique');
L23: $table->index(['school_id', 'exam_attempt_id', 'essay_grade_watermark'], 'ers_school_attempt_watermark_idx');
L24: $table->foreign(['school_id', 'exam_attempt_id'], 'ers_attempt_fk')
L25: ->references(['school_id', 'id'])->on('exam_attempts')->restrictOnDelete();
L31: Schema::dropIfExists('exam_regular_scores');
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### A28 — Pilihan penilaian alternatif dan guard resmi

Status: **PARTIAL**.
`app/Services/Scoring/Research/ResponseResearchService.php`. Pilihan
response_based tersedia; RegularExamScoringService melewati mode ini dan
ResultPublicationService hanya menerima regular. Formula resmi belum
disetujui. Jangan gunakan kandidat riset sebagai nilai resmi.
**Controller/entry:** `app/Console/Commands/RunResponseResearch.php`

``` text
L12: public function handle(ResponseResearchService $service): int
L16: $id=filter_var($this->option($name),FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
L17: if ($id===false) { $this->error('Four positive identifiers required.'); return self::FAILURE; }
L20: try { $result=$service->run(...$ids); $this->line(json_encode($result,JSON_THROW_ON_ERROR)); return $result['status']==='research_only'?self::SUCCESS:self::FAILURE; }
L21: catch(Throwable) { $this->error('Research unavailable or input invalid.'); return self::FAILURE; }
```

**Service/guard:**
`app/Services/Scoring/Research/ResponseResearchService.php`

``` text
L12: public function __construct(private ScoringCohortService $cohorts, private ErbsV1 $engine) {}
L14: public function run(int $school, int $period, int $package, int $version): array
L24: return DB::transaction(function() use($ids,$hash,$manifest,$output,$key) {
L31: 'school_id'=>$ids[0],'exam_period_id'=>$ids[1],'exam_package_id'=>$ids[2],'exam_version_id'=>$ids[3],
```

**Test kandidat:** `tests/Unit/ErbsV1Test.php`

``` text
L20: public function test_difficult_item_contributes_more(): void {
L25: public function test_partial_and_endpoints(): void {
L29: public function test_half_up(): void {
L33: public function test_no_centering(): void {
L36: public function test_regular_rejected(): void {
L40: public function test_duplicate_rejected(): void {
L44: public function test_invalid_credit_rejected(): void {
```

**Route kandidat:**

``` text
Tidak terpetakan langsung; periksa route group/entry terkait.
```

**Migration kandidat:**
`2026_12_06_145354_create_exam_response_research_runs_table.php`

``` text
L7: Schema::create('exam_response_research_runs', function(Blueprint $t) {
L14: $t->char('run_key',64)->unique();
L20: $t->foreign('school_id')->references('id')->on('schools')->restrictOnDelete();
L21: $t->index(['school_id','exam_version_id']);
L24: public function down(): void { Schema::dropIfExists('exam_response_research_runs'); }
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### A29 — Kesiapan cohort lintas sesi

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Console/Commands/InspectScoringCohort.php`

``` text
L16: public function handle(ScoringCohortService $service): int
L20: $id = filter_var($this->option($key), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
L22: $this->error('All four positive identifiers are required.');
L28: $result = $service->inspect(...$ids);
L29: $this->line(json_encode(['status' => $result['status'], 'summary' => $result['summary']], JSON_THROW_ON_ERROR));
L32: $this->error('Cohort inspection failed. Verify scope, integrity and size limits.');
```

**Service/guard:** `app/Services/Exams/ScoringCohortService.php`

``` text
L29: public function __construct(
L34: private function check(bool $condition): void
L41: private function result(string $status, array $summary, ?array $manifest = null): array
L51: public function inspect(int $schoolId, int $periodId, int $packageId, int $versionId): array
L55: return DB::transaction(function () use ($schoolId, $periodId, $packageId, $versionId) {
L56: School::query()->lockForUpdate()->findOrFail($schoolId);
L57: ExamPeriod::query()->where('school_id', $schoolId)->findOrFail($periodId);
L58: $package = ExamPackage::query()->where('school_id', $schoolId)
L60: $version = ExamVersion::query()->where('school_id', $schoolId)
L64: 'school_id' => $schoolId, 'exam_period_id' => $periodId,
L69: $reference->forceFill(['school_id' => $schoolId, 'exam_version_id' => $versionId]);
L82: $sessionQuery = ExamSession::query()->where('school_id', $schoolId)
L83: ->whereHas('exams', fn ($q) => $q->where('school_id', $schoolId)->where('exam_version_id', $versionId));
L104: $assignment = $s->exams()->where('school_id', $schoolId)->where('exam_version_id', $versionId)->sole();
L115: $attemptQuery = ExamAttempt::query()->where('school_id', $schoolId)->where('exam_version_id', $versionId);
L120: $rosterQuery = DB::table('exam_session_participants')->where('school_id', $schoolId)
L150: && !ExamAttemptQuestion::query()->where('school_id', $schoolId)->where('exam_attempt_id', $a->id)->exists());
```

**Test kandidat:** `tests/Support/ScoringCohortCases.php`

``` text
L65: public function test_cohort_merges_two_real_sessions(): void
L83: public function test_cohort_waits_for_session_end_even_after_submission(): void
L93: public function test_cohort_draft_blocks_and_cancelled_is_excluded(): void
L106: public function test_cohort_absent_student_is_not_a_zero_response(): void
L117: public function test_cohort_blank_and_partial_credit_are_distinct(): void
L129: public function test_cohort_pending_evaluation_is_not_excluded(): void
L140: public function test_cohort_historical_null_evaluation_blocks(): void
L148: public function test_cohort_waits_for_manual_grade_and_fingerprint_changes_on_regrade(): void
L163: public function test_cohort_read_only_and_stable_fingerprint(): void
L178: public function test_cohort_response_based_does_not_create_regular_score(): void
L188: public function test_cohort_wrong_school_is_rejected(): void
L196: public function test_cohort_wrong_package_version_pair_is_rejected(): void
L204: public function test_cohort_corrupt_credit_is_rejected(): void
L213: public function test_cohort_duplicate_roster_is_rejected(): void
```

**Route kandidat:**

``` text
Tidak terpetakan langsung; periksa route group/entry terkait.
```

**Migration kandidat:**
`2026_12_04_094427_add_practice_engine_to_exam_attempts.php`,
`2026_12_04_083826_create_exam_attempts_and_admission_recoveries_tables.php`,
`2026_12_05_053904_add_main_exam_engine_to_exam_attempts.php`,
`2026_12_06_051207_add_supervisor_controls_to_exam_attempts.php`,
`2026_12_06_125838_add_answer_evaluation_to_exam_attempts_and_questions.php`

``` text
L9: Schema::table('exam_attempts', function (Blueprint $table) {
L16: Schema::create('exam_practice_answers', function (Blueprint $table) {
L24: $table->unique(['exam_attempt_id','question_version_id'],'epa_attempt_question_unique');
L25: $table->foreign(['school_id','exam_attempt_id'],'epa_attempt_fk')
L26: ->references(['school_id','id'])->on('exam_attempts')->restrictOnDelete();
L27: $table->foreign(['school_id','question_version_id'],'epa_question_fk')
L28: ->references(['school_id','id'])->on('question_versions')->restrictOnDelete();
L33: Schema::dropIfExists('exam_practice_answers');
L34: Schema::table('exam_attempts', function (Blueprint $table) {
```

``` text
L10: Schema::create('exam_attempts', function (Blueprint $table) {
L21: $table->unique(['exam_session_id','student_id','exam_version_id'], 'ea_student_exam_unique');
L22: $table->unique(['school_id','id'], 'ea_school_id_unique');
L23: $table->index(['school_id','student_id','status'], 'ea_student_idx');
L24: $table->foreign(['school_id','exam_session_id'], 'ea_session_fk')
L25: ->references(['school_id','id'])->on('exam_sessions')->restrictOnDelete();
L26: $table->foreign(['school_id','student_id'], 'ea_user_fk')
L27: ->references(['school_id','id'])->on('users')->restrictOnDelete();
L28: $table->foreign(['school_id','exam_version_id'], 'ea_version_fk')
L29: ->references(['school_id','id'])->on('exam_versions')->restrictOnDelete();
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### A30 — Publikasi hasil

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/ResultPublicationController.php`

``` text
L13: public function form(Request $request, ResultPublicationAccess $access, ResultScopeOptions $options)
L15: $access->requireRole($request->user(),'admin');
L16: return response()->view('results.publication',['preview'=>null,'scope'=>$request->only(['period','package','version']),'options'=>$options->forAdmin($request->user())])->header('Cache-Control','private, no-store');
L19: private function scope(Request $request): array
L21: return $request->validate(['period'=>['required','integer','min:1'],
L25: public function preview(Request $request, ResultPublicationService $service, ResultPublicationAccess $access, ResultScopeOptions $options)
L27: $access->requireRole($request->user(),'admin');
L28: $s = $this->scope($request);
L30: $p = $service->preview($request->user(),(int)$s['period'],(int)$s['package'],(int)$s['version']);
L34: return response()->view('results.publication',['preview'=>$p,'scope'=>$s,'options'=>$options->forAdmin($request->user())])->header('Cache-Control','private, no-store');
L37: public function publish(Request $request, ResultPublicationService $service, ResultPublicationAccess $access)
L39: $access->requireRole($request->user(),'admin');
L40: $s = $this->scope($request);
L41: $v = $request->validate(['fingerprint'=>['required','regex:/^[a-f0-9]{64}$/D'],'confirm'=>['accepted'],'previous_id'=>['nullable','integer','min:1'],'reason'=>['nullable','string','min:5','max:500']]);
L43: $service->publish($request->user(),(int)$s['period'],(int)$s['package'],(int)$s['version'],$v['fingerprint'],isset($v['previous_id']) ? (int)$v['previous_id'] : null,$v['reason'] ?? null);
L50: public function recalculate(Request $request, ResultPublicationService $service, ResultPublicationAccess $access)
L52: $access->requireRole($request->user(),'admin');
L53: $s = $this->scope($request);
L54: $request->validate(['confirm'=>['accepted']]);
L56: $service->recalculate($request->user(),(int)$s['period'],(int)$s['package'],(int)$s['version']);
L63: public function history(Request $request, ResultPublicationService $service, ResultPublicationAccess $access, ResultScopeOptions $options)
L65: $access->requireRole($request->user(),'admin');
```

**Service/guard:** `app/Services/Exams/ResultPublicationService.php`

``` text
L8: use Illuminate\Validation\ValidationException;
L12: public function __construct(
L19: private function requireReady(bool $ok): void
L22: throw ValidationException::withMessages(['publication' => 'Hasil belum siap dipublikasikan atau memerlukan peninjauan.']);
L25: private function candidate(int $school, int $period, int $package, int $version, bool $verify): array
L39: $score = DB::table('exam_regular_scores')->where('school_id', $school)
L41: $watermark = (int) DB::table('exam_essay_grades')->where('school_id', $school)
L59: public function preview(User $actor, int $period, int $package, int $version): array
L62: return DB::transaction(function () use ($school, $period, $package, $version) {
L63: School::query()->lockForUpdate()->findOrFail($school);
L75: public function publish(User $actor, int $period, int $package, int $version, string $expected, ?int $previous = null, ?string $reason = null): int
L78: return DB::transaction(function () use ($actor, $school, $period, $package, $version, $expected, $previous, $reason) {
L79: School::query()->lockForUpdate()->findOrFail($school);
L80: $fresh = User::query()->where('school_id', $school)->findOrFail($actor->id);
L93: 'school_id' => $school,
L108: 'school_id' => $school,
L116: private function latest(int $school, int $version, int $revision): ?object
L118: return DB::table('exam_result_publications')->where('school_id', $school)
L123: public function recalculate(User $actor, int $period, int $package, int $version): array
L126: return DB::transaction(function () use ($actor, $school, $period, $package, $version) {
L127: School::query()->lockForUpdate()->findOrFail($school);
L128: $this->access->requireRole(User::query()->where('school_id', $school)->findOrFail($actor->id), 'admin');
L145: public function report(User $actor, int $period, int $package, int $version): array
L148: return DB::transaction(function () use ($actor, $school, $period, $package, $version) {
L149: School::query()->lockForUpdate()->findOrFail($school);
L150: $fresh = User::query()->where('school_id', $school)->findOrFail($actor->id);
L157: $stored = DB::table('exam_published_results')->where('school_id', $school)
L170: $names = User::query()->where('school_id', $school)
L182: public function history(User $actor, int $period, int $package, int $version): array
L185: return DB::transaction(function () use ($school, $period, $package, $version) {
L186: School::query()->lockForUpdate()->findOrFail($school);
L188: $rows = DB::table('exam_result_publications')->where('school_id', $school)
L191: return $rows->map(function ($p) use ($school) {
L197: 'results' => DB::table('exam_published_results')->where('school_id', $school)
L204: public function studentResult(User $actor, int $attempt): array
```

**Test kandidat:** `tests/Support/ResultPublicationCases.php`

``` text
L16: public function test_publication_requires_finished_cohort_and_existing_score(): void
L27: public function test_publication_snapshot_and_idempotency(): void
L48: public function test_publication_rejects_wrong_confirmation_and_roles(): void
L62: public function test_publication_cross_school_and_unpublished_access_denied(): void
L74: public function test_publication_interface_uses_scoped_named_options(): void
```

**Route kandidat:**

``` text
L765: \Illuminate\Support\Facades\Route::get('/admin/result-publication', [\App\Http\Controllers\ResultPublicationController::class, 'form'])->name('results.publication.form');
L766: \Illuminate\Support\Facades\Route::post('/admin/result-publication/preview', [\App\Http\Controllers\ResultPublicationController::class, 'preview'])->name('results.publication.preview');
L767: \Illuminate\Support\Facades\Route::post('/admin/result-publication/publish', [\App\Http\Controllers\ResultPublicationController::class, 'publish'])->name('results.publication.publish');
L768: \Illuminate\Support\Facades\Route::post('/admin/result-publication/recalculate', [\App\Http\Controllers\ResultPublicationController::class, 'recalculate'])->name('results.publication.recalculate');
L769: \Illuminate\Support\Facades\Route::post('/admin/result-publication/history', [\App\Http\Controllers\ResultPublicationController::class, 'history'])->name('results.publication.history');
L774: \Illuminate\Support\Facades\Route::get('/student/results/{attempt}', [\App\Http\Controllers\ResultPublicationController::class, 'student'])->whereNumber('attempt')->name('results.student.show');
```

**Migration kandidat:**
`2026_12_06_160228_add_revision_to_exam_result_publications_table.php`,
`2026_12_06_150439_create_exam_result_publications_tables.php`

``` text
L9: Schema::table('exam_result_publications', function (Blueprint $table) {
L13: $table->unique(['school_id','exam_version_id','planned_revision','publication_revision'],'erp_scope_revision_unique');
L14: $table->foreign(['school_id','previous_publication_id'],'erp_previous_fk')->references(['school_id','id'])->on('exam_result_publications')->restrictOnDelete();
L16: Schema::table('exam_result_publications', fn(Blueprint $table) => $table->dropUnique('erp_scope_unique'));
L23: Schema::table('exam_result_publications', fn(Blueprint $table) => $table->unique(['school_id','exam_version_id','planned_revision'],'erp_scope_unique'));
L24: Schema::table('exam_result_publications', function (Blueprint $table) {
L26: $table->dropUnique('erp_scope_revision_unique');
```

``` text
L10: Schema::create('exam_result_publications', function (Blueprint $table) {
L21: $table->unique(['school_id','exam_version_id','planned_revision'], 'erp_scope_unique');
L22: $table->unique(['school_id','id'], 'erp_school_id_unique');
L23: $table->foreign('school_id')->references('id')->on('schools')->restrictOnDelete();
L24: $table->foreign('published_by')->references('id')->on('users')->restrictOnDelete();
L26: Schema::create('exam_published_results', function (Blueprint $table) {
L35: $table->unique(['publication_id','exam_attempt_id'], 'epr_attempt_unique');
L36: $table->index(['school_id','student_id'], 'epr_student_idx');
L37: $table->foreign(['school_id','publication_id'],'epr_publication_fk')->references(['school_id','id'])->on('exam_result_publications')->restrictOnDelete();
L38: $table->foreign(['school_id','exam_attempt_id'],'epr_attempt_fk')->references(['school_id','id'])->on('exam_attempts')->restrictOnDelete();
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### A31 — Hitung ulang dan revisi

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/ResultPublicationController.php`

``` text
L13: public function form(Request $request, ResultPublicationAccess $access, ResultScopeOptions $options)
L15: $access->requireRole($request->user(),'admin');
L16: return response()->view('results.publication',['preview'=>null,'scope'=>$request->only(['period','package','version']),'options'=>$options->forAdmin($request->user())])->header('Cache-Control','private, no-store');
L19: private function scope(Request $request): array
L21: return $request->validate(['period'=>['required','integer','min:1'],
L25: public function preview(Request $request, ResultPublicationService $service, ResultPublicationAccess $access, ResultScopeOptions $options)
L27: $access->requireRole($request->user(),'admin');
L28: $s = $this->scope($request);
L30: $p = $service->preview($request->user(),(int)$s['period'],(int)$s['package'],(int)$s['version']);
L34: return response()->view('results.publication',['preview'=>$p,'scope'=>$s,'options'=>$options->forAdmin($request->user())])->header('Cache-Control','private, no-store');
L37: public function publish(Request $request, ResultPublicationService $service, ResultPublicationAccess $access)
L39: $access->requireRole($request->user(),'admin');
L40: $s = $this->scope($request);
L41: $v = $request->validate(['fingerprint'=>['required','regex:/^[a-f0-9]{64}$/D'],'confirm'=>['accepted'],'previous_id'=>['nullable','integer','min:1'],'reason'=>['nullable','string','min:5','max:500']]);
L43: $service->publish($request->user(),(int)$s['period'],(int)$s['package'],(int)$s['version'],$v['fingerprint'],isset($v['previous_id']) ? (int)$v['previous_id'] : null,$v['reason'] ?? null);
L50: public function recalculate(Request $request, ResultPublicationService $service, ResultPublicationAccess $access)
L52: $access->requireRole($request->user(),'admin');
L53: $s = $this->scope($request);
L54: $request->validate(['confirm'=>['accepted']]);
L56: $service->recalculate($request->user(),(int)$s['period'],(int)$s['package'],(int)$s['version']);
L63: public function history(Request $request, ResultPublicationService $service, ResultPublicationAccess $access, ResultScopeOptions $options)
L65: $access->requireRole($request->user(),'admin');
```

**Service/guard:** `app/Services/Exams/ResultPublicationService.php`

``` text
L8: use Illuminate\Validation\ValidationException;
L12: public function __construct(
L19: private function requireReady(bool $ok): void
L22: throw ValidationException::withMessages(['publication' => 'Hasil belum siap dipublikasikan atau memerlukan peninjauan.']);
L25: private function candidate(int $school, int $period, int $package, int $version, bool $verify): array
L39: $score = DB::table('exam_regular_scores')->where('school_id', $school)
L41: $watermark = (int) DB::table('exam_essay_grades')->where('school_id', $school)
L59: public function preview(User $actor, int $period, int $package, int $version): array
L62: return DB::transaction(function () use ($school, $period, $package, $version) {
L63: School::query()->lockForUpdate()->findOrFail($school);
L75: public function publish(User $actor, int $period, int $package, int $version, string $expected, ?int $previous = null, ?string $reason = null): int
L78: return DB::transaction(function () use ($actor, $school, $period, $package, $version, $expected, $previous, $reason) {
L79: School::query()->lockForUpdate()->findOrFail($school);
L80: $fresh = User::query()->where('school_id', $school)->findOrFail($actor->id);
L93: 'school_id' => $school,
L108: 'school_id' => $school,
L116: private function latest(int $school, int $version, int $revision): ?object
L118: return DB::table('exam_result_publications')->where('school_id', $school)
L123: public function recalculate(User $actor, int $period, int $package, int $version): array
L126: return DB::transaction(function () use ($actor, $school, $period, $package, $version) {
L127: School::query()->lockForUpdate()->findOrFail($school);
L128: $this->access->requireRole(User::query()->where('school_id', $school)->findOrFail($actor->id), 'admin');
L145: public function report(User $actor, int $period, int $package, int $version): array
L148: return DB::transaction(function () use ($actor, $school, $period, $package, $version) {
L149: School::query()->lockForUpdate()->findOrFail($school);
L150: $fresh = User::query()->where('school_id', $school)->findOrFail($actor->id);
L157: $stored = DB::table('exam_published_results')->where('school_id', $school)
L170: $names = User::query()->where('school_id', $school)
L182: public function history(User $actor, int $period, int $package, int $version): array
L185: return DB::transaction(function () use ($school, $period, $package, $version) {
L186: School::query()->lockForUpdate()->findOrFail($school);
L188: $rows = DB::table('exam_result_publications')->where('school_id', $school)
L191: return $rows->map(function ($p) use ($school) {
L197: 'results' => DB::table('exam_published_results')->where('school_id', $school)
L204: public function studentResult(User $actor, int $attempt): array
```

**Test kandidat:** `tests/Support/ResultHistoryCases.php`

``` text
L7: public function test_result_history_recalculation_is_idempotent(): void
L18: public function test_result_history_regrade_and_republish_preserves_snapshots(): void
L48: public function test_result_history_routes_deny_non_admin(): void
```

**Route kandidat:**

``` text
L765: \Illuminate\Support\Facades\Route::get('/admin/result-publication', [\App\Http\Controllers\ResultPublicationController::class, 'form'])->name('results.publication.form');
L766: \Illuminate\Support\Facades\Route::post('/admin/result-publication/preview', [\App\Http\Controllers\ResultPublicationController::class, 'preview'])->name('results.publication.preview');
L767: \Illuminate\Support\Facades\Route::post('/admin/result-publication/publish', [\App\Http\Controllers\ResultPublicationController::class, 'publish'])->name('results.publication.publish');
L768: \Illuminate\Support\Facades\Route::post('/admin/result-publication/recalculate', [\App\Http\Controllers\ResultPublicationController::class, 'recalculate'])->name('results.publication.recalculate');
L769: \Illuminate\Support\Facades\Route::post('/admin/result-publication/history', [\App\Http\Controllers\ResultPublicationController::class, 'history'])->name('results.publication.history');
L774: \Illuminate\Support\Facades\Route::get('/student/results/{attempt}', [\App\Http\Controllers\ResultPublicationController::class, 'student'])->whereNumber('attempt')->name('results.student.show');
```

**Migration kandidat:**
`2026_12_06_160228_add_revision_to_exam_result_publications_table.php`,
`2026_12_06_150439_create_exam_result_publications_tables.php`

``` text
L9: Schema::table('exam_result_publications', function (Blueprint $table) {
L13: $table->unique(['school_id','exam_version_id','planned_revision','publication_revision'],'erp_scope_revision_unique');
L14: $table->foreign(['school_id','previous_publication_id'],'erp_previous_fk')->references(['school_id','id'])->on('exam_result_publications')->restrictOnDelete();
L16: Schema::table('exam_result_publications', fn(Blueprint $table) => $table->dropUnique('erp_scope_unique'));
L23: Schema::table('exam_result_publications', fn(Blueprint $table) => $table->unique(['school_id','exam_version_id','planned_revision'],'erp_scope_unique'));
L24: Schema::table('exam_result_publications', function (Blueprint $table) {
L26: $table->dropUnique('erp_scope_revision_unique');
```

``` text
L10: Schema::create('exam_result_publications', function (Blueprint $table) {
L21: $table->unique(['school_id','exam_version_id','planned_revision'], 'erp_scope_unique');
L22: $table->unique(['school_id','id'], 'erp_school_id_unique');
L23: $table->foreign('school_id')->references('id')->on('schools')->restrictOnDelete();
L24: $table->foreign('published_by')->references('id')->on('users')->restrictOnDelete();
L26: Schema::create('exam_published_results', function (Blueprint $table) {
L35: $table->unique(['publication_id','exam_attempt_id'], 'epr_attempt_unique');
L36: $table->index(['school_id','student_id'], 'epr_student_idx');
L37: $table->foreign(['school_id','publication_id'],'epr_publication_fk')->references(['school_id','id'])->on('exam_result_publications')->restrictOnDelete();
L38: $table->foreign(['school_id','exam_attempt_id'],'epr_attempt_fk')->references(['school_id','id'])->on('exam_attempts')->restrictOnDelete();
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### A32 — Riwayat publikasi

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/ResultPublicationController.php`

``` text
L13: public function form(Request $request, ResultPublicationAccess $access, ResultScopeOptions $options)
L15: $access->requireRole($request->user(),'admin');
L16: return response()->view('results.publication',['preview'=>null,'scope'=>$request->only(['period','package','version']),'options'=>$options->forAdmin($request->user())])->header('Cache-Control','private, no-store');
L19: private function scope(Request $request): array
L21: return $request->validate(['period'=>['required','integer','min:1'],
L25: public function preview(Request $request, ResultPublicationService $service, ResultPublicationAccess $access, ResultScopeOptions $options)
L27: $access->requireRole($request->user(),'admin');
L28: $s = $this->scope($request);
L30: $p = $service->preview($request->user(),(int)$s['period'],(int)$s['package'],(int)$s['version']);
L34: return response()->view('results.publication',['preview'=>$p,'scope'=>$s,'options'=>$options->forAdmin($request->user())])->header('Cache-Control','private, no-store');
L37: public function publish(Request $request, ResultPublicationService $service, ResultPublicationAccess $access)
L39: $access->requireRole($request->user(),'admin');
L40: $s = $this->scope($request);
L41: $v = $request->validate(['fingerprint'=>['required','regex:/^[a-f0-9]{64}$/D'],'confirm'=>['accepted'],'previous_id'=>['nullable','integer','min:1'],'reason'=>['nullable','string','min:5','max:500']]);
L43: $service->publish($request->user(),(int)$s['period'],(int)$s['package'],(int)$s['version'],$v['fingerprint'],isset($v['previous_id']) ? (int)$v['previous_id'] : null,$v['reason'] ?? null);
L50: public function recalculate(Request $request, ResultPublicationService $service, ResultPublicationAccess $access)
L52: $access->requireRole($request->user(),'admin');
L53: $s = $this->scope($request);
L54: $request->validate(['confirm'=>['accepted']]);
L56: $service->recalculate($request->user(),(int)$s['period'],(int)$s['package'],(int)$s['version']);
L63: public function history(Request $request, ResultPublicationService $service, ResultPublicationAccess $access, ResultScopeOptions $options)
L65: $access->requireRole($request->user(),'admin');
```

**Service/guard:** `app/Services/Exams/ResultPublicationService.php`

``` text
L8: use Illuminate\Validation\ValidationException;
L12: public function __construct(
L19: private function requireReady(bool $ok): void
L22: throw ValidationException::withMessages(['publication' => 'Hasil belum siap dipublikasikan atau memerlukan peninjauan.']);
L25: private function candidate(int $school, int $period, int $package, int $version, bool $verify): array
L39: $score = DB::table('exam_regular_scores')->where('school_id', $school)
L41: $watermark = (int) DB::table('exam_essay_grades')->where('school_id', $school)
L59: public function preview(User $actor, int $period, int $package, int $version): array
L62: return DB::transaction(function () use ($school, $period, $package, $version) {
L63: School::query()->lockForUpdate()->findOrFail($school);
L75: public function publish(User $actor, int $period, int $package, int $version, string $expected, ?int $previous = null, ?string $reason = null): int
L78: return DB::transaction(function () use ($actor, $school, $period, $package, $version, $expected, $previous, $reason) {
L79: School::query()->lockForUpdate()->findOrFail($school);
L80: $fresh = User::query()->where('school_id', $school)->findOrFail($actor->id);
L93: 'school_id' => $school,
L108: 'school_id' => $school,
L116: private function latest(int $school, int $version, int $revision): ?object
L118: return DB::table('exam_result_publications')->where('school_id', $school)
L123: public function recalculate(User $actor, int $period, int $package, int $version): array
L126: return DB::transaction(function () use ($actor, $school, $period, $package, $version) {
L127: School::query()->lockForUpdate()->findOrFail($school);
L128: $this->access->requireRole(User::query()->where('school_id', $school)->findOrFail($actor->id), 'admin');
L145: public function report(User $actor, int $period, int $package, int $version): array
L148: return DB::transaction(function () use ($actor, $school, $period, $package, $version) {
L149: School::query()->lockForUpdate()->findOrFail($school);
L150: $fresh = User::query()->where('school_id', $school)->findOrFail($actor->id);
L157: $stored = DB::table('exam_published_results')->where('school_id', $school)
L170: $names = User::query()->where('school_id', $school)
L182: public function history(User $actor, int $period, int $package, int $version): array
L185: return DB::transaction(function () use ($school, $period, $package, $version) {
L186: School::query()->lockForUpdate()->findOrFail($school);
L188: $rows = DB::table('exam_result_publications')->where('school_id', $school)
L191: return $rows->map(function ($p) use ($school) {
L197: 'results' => DB::table('exam_published_results')->where('school_id', $school)
L204: public function studentResult(User $actor, int $attempt): array
```

**Test kandidat:** `tests/Support/ResultHistoryCases.php`

``` text
L7: public function test_result_history_recalculation_is_idempotent(): void
L18: public function test_result_history_regrade_and_republish_preserves_snapshots(): void
L48: public function test_result_history_routes_deny_non_admin(): void
```

**Route kandidat:**

``` text
L765: \Illuminate\Support\Facades\Route::get('/admin/result-publication', [\App\Http\Controllers\ResultPublicationController::class, 'form'])->name('results.publication.form');
L766: \Illuminate\Support\Facades\Route::post('/admin/result-publication/preview', [\App\Http\Controllers\ResultPublicationController::class, 'preview'])->name('results.publication.preview');
L767: \Illuminate\Support\Facades\Route::post('/admin/result-publication/publish', [\App\Http\Controllers\ResultPublicationController::class, 'publish'])->name('results.publication.publish');
L768: \Illuminate\Support\Facades\Route::post('/admin/result-publication/recalculate', [\App\Http\Controllers\ResultPublicationController::class, 'recalculate'])->name('results.publication.recalculate');
L769: \Illuminate\Support\Facades\Route::post('/admin/result-publication/history', [\App\Http\Controllers\ResultPublicationController::class, 'history'])->name('results.publication.history');
L774: \Illuminate\Support\Facades\Route::get('/student/results/{attempt}', [\App\Http\Controllers\ResultPublicationController::class, 'student'])->whereNumber('attempt')->name('results.student.show');
```

**Migration kandidat:**
`2026_12_06_160228_add_revision_to_exam_result_publications_table.php`,
`2026_12_06_150439_create_exam_result_publications_tables.php`

``` text
L9: Schema::table('exam_result_publications', function (Blueprint $table) {
L13: $table->unique(['school_id','exam_version_id','planned_revision','publication_revision'],'erp_scope_revision_unique');
L14: $table->foreign(['school_id','previous_publication_id'],'erp_previous_fk')->references(['school_id','id'])->on('exam_result_publications')->restrictOnDelete();
L16: Schema::table('exam_result_publications', fn(Blueprint $table) => $table->dropUnique('erp_scope_unique'));
L23: Schema::table('exam_result_publications', fn(Blueprint $table) => $table->unique(['school_id','exam_version_id','planned_revision'],'erp_scope_unique'));
L24: Schema::table('exam_result_publications', function (Blueprint $table) {
L26: $table->dropUnique('erp_scope_revision_unique');
```

``` text
L10: Schema::create('exam_result_publications', function (Blueprint $table) {
L21: $table->unique(['school_id','exam_version_id','planned_revision'], 'erp_scope_unique');
L22: $table->unique(['school_id','id'], 'erp_school_id_unique');
L23: $table->foreign('school_id')->references('id')->on('schools')->restrictOnDelete();
L24: $table->foreign('published_by')->references('id')->on('users')->restrictOnDelete();
L26: Schema::create('exam_published_results', function (Blueprint $table) {
L35: $table->unique(['publication_id','exam_attempt_id'], 'epr_attempt_unique');
L36: $table->index(['school_id','student_id'], 'epr_student_idx');
L37: $table->foreign(['school_id','publication_id'],'epr_publication_fk')->references(['school_id','id'])->on('exam_result_publications')->restrictOnDelete();
L38: $table->foreign(['school_id','exam_attempt_id'],'epr_attempt_fk')->references(['school_id','id'])->on('exam_attempts')->restrictOnDelete();
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### A33 — Laporan nilai dan pagination

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/ExamResultReportController.php`

``` text
L11: public function __invoke(Request $request, ResultPublicationAccess $access, ResultPublicationService $service, ResultScopeOptions $catalog)
L13: $access->requireRole($request->user(), 'admin');
L14: $input = $request->validate([
L20: $options = $catalog->forAdmin($request->user());
L21: $scope = $catalog->normalize($input, $options);
L34: $report = $service->report($request->user(), $scope['period'], $scope['package'], $scope['version']);
```

**Service/guard:** `app/Services/Exams/ResultPublicationService.php`

``` text
L8: use Illuminate\Validation\ValidationException;
L12: public function __construct(
L19: private function requireReady(bool $ok): void
L22: throw ValidationException::withMessages(['publication' => 'Hasil belum siap dipublikasikan atau memerlukan peninjauan.']);
L25: private function candidate(int $school, int $period, int $package, int $version, bool $verify): array
L39: $score = DB::table('exam_regular_scores')->where('school_id', $school)
L41: $watermark = (int) DB::table('exam_essay_grades')->where('school_id', $school)
L59: public function preview(User $actor, int $period, int $package, int $version): array
L62: return DB::transaction(function () use ($school, $period, $package, $version) {
L63: School::query()->lockForUpdate()->findOrFail($school);
L75: public function publish(User $actor, int $period, int $package, int $version, string $expected, ?int $previous = null, ?string $reason = null): int
L78: return DB::transaction(function () use ($actor, $school, $period, $package, $version, $expected, $previous, $reason) {
L79: School::query()->lockForUpdate()->findOrFail($school);
L80: $fresh = User::query()->where('school_id', $school)->findOrFail($actor->id);
L93: 'school_id' => $school,
L108: 'school_id' => $school,
L116: private function latest(int $school, int $version, int $revision): ?object
L118: return DB::table('exam_result_publications')->where('school_id', $school)
L123: public function recalculate(User $actor, int $period, int $package, int $version): array
L126: return DB::transaction(function () use ($actor, $school, $period, $package, $version) {
L127: School::query()->lockForUpdate()->findOrFail($school);
L128: $this->access->requireRole(User::query()->where('school_id', $school)->findOrFail($actor->id), 'admin');
L145: public function report(User $actor, int $period, int $package, int $version): array
L148: return DB::transaction(function () use ($actor, $school, $period, $package, $version) {
L149: School::query()->lockForUpdate()->findOrFail($school);
L150: $fresh = User::query()->where('school_id', $school)->findOrFail($actor->id);
L157: $stored = DB::table('exam_published_results')->where('school_id', $school)
L170: $names = User::query()->where('school_id', $school)
L182: public function history(User $actor, int $period, int $package, int $version): array
L185: return DB::transaction(function () use ($school, $period, $package, $version) {
L186: School::query()->lockForUpdate()->findOrFail($school);
L188: $rows = DB::table('exam_result_publications')->where('school_id', $school)
L191: return $rows->map(function ($p) use ($school) {
L197: 'results' => DB::table('exam_published_results')->where('school_id', $school)
L204: public function studentResult(User $actor, int $attempt): array
```

**Test kandidat:** `tests/Support/ResultPublicationCases.php`

``` text
L16: public function test_publication_requires_finished_cohort_and_existing_score(): void
L27: public function test_publication_snapshot_and_idempotency(): void
L48: public function test_publication_rejects_wrong_confirmation_and_roles(): void
L62: public function test_publication_cross_school_and_unpublished_access_denied(): void
L74: public function test_publication_interface_uses_scoped_named_options(): void
```

**Route kandidat:**

``` text
L770: \Illuminate\Support\Facades\Route::get('/admin/result-report', [\App\Http\Controllers\ExamResultReportController::class, '__invoke'])->name('results.report');
```

**Migration kandidat:**
`2026_12_06_160228_add_revision_to_exam_result_publications_table.php`,
`2026_12_06_150439_create_exam_result_publications_tables.php`

``` text
L9: Schema::table('exam_result_publications', function (Blueprint $table) {
L13: $table->unique(['school_id','exam_version_id','planned_revision','publication_revision'],'erp_scope_revision_unique');
L14: $table->foreign(['school_id','previous_publication_id'],'erp_previous_fk')->references(['school_id','id'])->on('exam_result_publications')->restrictOnDelete();
L16: Schema::table('exam_result_publications', fn(Blueprint $table) => $table->dropUnique('erp_scope_unique'));
L23: Schema::table('exam_result_publications', fn(Blueprint $table) => $table->unique(['school_id','exam_version_id','planned_revision'],'erp_scope_unique'));
L24: Schema::table('exam_result_publications', function (Blueprint $table) {
L26: $table->dropUnique('erp_scope_revision_unique');
```

``` text
L10: Schema::create('exam_result_publications', function (Blueprint $table) {
L21: $table->unique(['school_id','exam_version_id','planned_revision'], 'erp_scope_unique');
L22: $table->unique(['school_id','id'], 'erp_school_id_unique');
L23: $table->foreign('school_id')->references('id')->on('schools')->restrictOnDelete();
L24: $table->foreign('published_by')->references('id')->on('users')->restrictOnDelete();
L26: Schema::create('exam_published_results', function (Blueprint $table) {
L35: $table->unique(['publication_id','exam_attempt_id'], 'epr_attempt_unique');
L36: $table->index(['school_id','student_id'], 'epr_student_idx');
L37: $table->foreign(['school_id','publication_id'],'epr_publication_fk')->references(['school_id','id'])->on('exam_result_publications')->restrictOnDelete();
L38: $table->foreign(['school_id','exam_attempt_id'],'epr_attempt_fk')->references(['school_id','id'])->on('exam_attempts')->restrictOnDelete();
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### A34 — Analisis jawaban dan statistik

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/AnswerAnalysisReportController.php`

``` text
L11: public function __invoke(Request $request, ResultPublicationAccess $access, AnswerAnalysisReportService $service, ResultScopeOptions $catalog)
L13: $access->requireRole($request->user(), 'admin');
L14: $input = $request->validate([
L19: $options = $catalog->forAdmin($request->user());
L20: $scope = $catalog->normalize($input, $options);
L31: $report = $service->report($request->user(), $scope['period'], $scope['package'], $scope['version']);
```

**Service/guard:** `app/Services/Exams/AnswerAnalysisReportService.php`

``` text
L13: public function __construct(private ResultPublicationAccess $access, private ExamItemAnalysisService $analysis) {}
L15: public function report(User $actor, int $period, int $package, int $version): array
L18: return DB::transaction(function () use ($actor, $school, $period, $package, $version) {
L19: School::query()->lockForUpdate()->findOrFail($school);
L20: $fresh = User::query()->where('school_id', $school)->findOrFail($actor->id);
```

**Test kandidat:** `tests/Support/ExamItemAnalysisCases.php`

``` text
L18: public function test_item_analysis_merges_actual_sessions(): void
L35: public function test_item_analysis_waits_for_session_end(): void
L47: public function test_item_analysis_waits_for_evaluation(): void
L58: public function test_item_analysis_manual_grading_and_regrade_changes_fingerprint(): void
L73: public function test_item_analysis_absent_blank_and_partial_credit(): void
L88: public function test_item_analysis_read_only_and_stable_fingerprint(): void
L107: public function test_item_analysis_wrong_school_rejected(): void
L117: public function test_item_analysis_cli_summary_only(): void
```

**Route kandidat:**

``` text
L771: \Illuminate\Support\Facades\Route::get('/admin/answer-analysis', [\App\Http\Controllers\AnswerAnalysisReportController::class, '__invoke'])->name('results.analysis');
```

**Migration kandidat:**
`2026_12_04_094427_add_practice_engine_to_exam_attempts.php`,
`2026_12_04_083826_create_exam_attempts_and_admission_recoveries_tables.php`,
`2026_12_05_053904_add_main_exam_engine_to_exam_attempts.php`,
`2026_12_06_051207_add_supervisor_controls_to_exam_attempts.php`,
`2026_12_06_125838_add_answer_evaluation_to_exam_attempts_and_questions.php`

``` text
L9: Schema::table('exam_attempts', function (Blueprint $table) {
L16: Schema::create('exam_practice_answers', function (Blueprint $table) {
L24: $table->unique(['exam_attempt_id','question_version_id'],'epa_attempt_question_unique');
L25: $table->foreign(['school_id','exam_attempt_id'],'epa_attempt_fk')
L26: ->references(['school_id','id'])->on('exam_attempts')->restrictOnDelete();
L27: $table->foreign(['school_id','question_version_id'],'epa_question_fk')
L28: ->references(['school_id','id'])->on('question_versions')->restrictOnDelete();
L33: Schema::dropIfExists('exam_practice_answers');
L34: Schema::table('exam_attempts', function (Blueprint $table) {
```

``` text
L10: Schema::create('exam_attempts', function (Blueprint $table) {
L21: $table->unique(['exam_session_id','student_id','exam_version_id'], 'ea_student_exam_unique');
L22: $table->unique(['school_id','id'], 'ea_school_id_unique');
L23: $table->index(['school_id','student_id','status'], 'ea_student_idx');
L24: $table->foreign(['school_id','exam_session_id'], 'ea_session_fk')
L25: ->references(['school_id','id'])->on('exam_sessions')->restrictOnDelete();
L26: $table->foreign(['school_id','student_id'], 'ea_user_fk')
L27: ->references(['school_id','id'])->on('users')->restrictOnDelete();
L28: $table->foreign(['school_id','exam_version_id'], 'ea_version_fk')
L29: ->references(['school_id','id'])->on('exam_versions')->restrictOnDelete();
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### A35 — Export Excel nilai

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/ReportExcelExportController.php`

``` text
L18: public function __construct(private ResultPublicationAccess $access,
L21: private function scope(Request $request): array
L23: $this->access->requireRole($request->user(), 'admin');
L24: return $request->validate([
L31: public function results(Request $request)
L33: $s = $this->scope($request);
L35: $r = $this->results->report($request->user(), (int)$s['period'], (int)$s['package'], (int)$s['version']);
L43: return $this->download('Laporan Nilai', $s, [
L50: public function analysis(Request $request)
L52: $s = $this->scope($request);
L54: $r = $this->analysis->report($request->user(), (int)$s['period'], (int)$s['package'], (int)$s['version']);
L58: abort_unless($r['ready'], 409, 'Analisis belum tersedia.');
L65: return $this->download('Analisis Jawaban', $s, [
L73: private function put(Worksheet $sheet, int $line, array $values): void
L78: $sheet->setCellValueExplicit($cell, $value,
L83: private function download(string $title, array $scope, array $meta, array $headers, array $rows, array $formats, string $prefix)
L87: $sheet = $book->getActiveSheet();
L88: $sheet->setTitle($title);
L93: $this->put($sheet, $line++, $row);
L96: $this->put($sheet, $head, $headers);
L98: foreach ($rows as $row) $this->put($sheet, $line++, $row);
L100: $sheet->getStyle("A{$head}:{$last}{$head}")->getFont()->setBold(true);
```

**Service/guard:** `app/Services/Exams/ResultPublicationService.php`

``` text
L8: use Illuminate\Validation\ValidationException;
L12: public function __construct(
L19: private function requireReady(bool $ok): void
L22: throw ValidationException::withMessages(['publication' => 'Hasil belum siap dipublikasikan atau memerlukan peninjauan.']);
L25: private function candidate(int $school, int $period, int $package, int $version, bool $verify): array
L39: $score = DB::table('exam_regular_scores')->where('school_id', $school)
L41: $watermark = (int) DB::table('exam_essay_grades')->where('school_id', $school)
L59: public function preview(User $actor, int $period, int $package, int $version): array
L62: return DB::transaction(function () use ($school, $period, $package, $version) {
L63: School::query()->lockForUpdate()->findOrFail($school);
L75: public function publish(User $actor, int $period, int $package, int $version, string $expected, ?int $previous = null, ?string $reason = null): int
L78: return DB::transaction(function () use ($actor, $school, $period, $package, $version, $expected, $previous, $reason) {
L79: School::query()->lockForUpdate()->findOrFail($school);
L80: $fresh = User::query()->where('school_id', $school)->findOrFail($actor->id);
L93: 'school_id' => $school,
L108: 'school_id' => $school,
L116: private function latest(int $school, int $version, int $revision): ?object
L118: return DB::table('exam_result_publications')->where('school_id', $school)
L123: public function recalculate(User $actor, int $period, int $package, int $version): array
L126: return DB::transaction(function () use ($actor, $school, $period, $package, $version) {
L127: School::query()->lockForUpdate()->findOrFail($school);
L128: $this->access->requireRole(User::query()->where('school_id', $school)->findOrFail($actor->id), 'admin');
L145: public function report(User $actor, int $period, int $package, int $version): array
L148: return DB::transaction(function () use ($actor, $school, $period, $package, $version) {
L149: School::query()->lockForUpdate()->findOrFail($school);
L150: $fresh = User::query()->where('school_id', $school)->findOrFail($actor->id);
L157: $stored = DB::table('exam_published_results')->where('school_id', $school)
L170: $names = User::query()->where('school_id', $school)
L182: public function history(User $actor, int $period, int $package, int $version): array
L185: return DB::transaction(function () use ($school, $period, $package, $version) {
L186: School::query()->lockForUpdate()->findOrFail($school);
L188: $rows = DB::table('exam_result_publications')->where('school_id', $school)
L191: return $rows->map(function ($p) use ($school) {
L197: 'results' => DB::table('exam_published_results')->where('school_id', $school)
L204: public function studentResult(User $actor, int $attempt): array
```

**Test kandidat:** `tests/Support/ResultPublicationCases.php`

``` text
L16: public function test_publication_requires_finished_cohort_and_existing_score(): void
L27: public function test_publication_snapshot_and_idempotency(): void
L48: public function test_publication_rejects_wrong_confirmation_and_roles(): void
L62: public function test_publication_cross_school_and_unpublished_access_denied(): void
L74: public function test_publication_interface_uses_scoped_named_options(): void
```

**Route kandidat:**

``` text
L772: \Illuminate\Support\Facades\Route::get('/admin/result-report/excel', [\App\Http\Controllers\ReportExcelExportController::class, 'results'])->middleware(['school.context', 'account.active', 'role:admin', 'private.no-cache', 'throttle:10,1'])->name('results.report.excel');
L773: \Illuminate\Support\Facades\Route::get('/admin/answer-analysis/excel', [\App\Http\Controllers\ReportExcelExportController::class, 'analysis'])->middleware(['school.context', 'account.active', 'role:admin', 'private.no-cache', 'throttle:10,1'])->name('results.analysis.excel');
```

**Migration kandidat:**
`2026_12_06_160228_add_revision_to_exam_result_publications_table.php`,
`2026_12_06_150439_create_exam_result_publications_tables.php`

``` text
L9: Schema::table('exam_result_publications', function (Blueprint $table) {
L13: $table->unique(['school_id','exam_version_id','planned_revision','publication_revision'],'erp_scope_revision_unique');
L14: $table->foreign(['school_id','previous_publication_id'],'erp_previous_fk')->references(['school_id','id'])->on('exam_result_publications')->restrictOnDelete();
L16: Schema::table('exam_result_publications', fn(Blueprint $table) => $table->dropUnique('erp_scope_unique'));
L23: Schema::table('exam_result_publications', fn(Blueprint $table) => $table->unique(['school_id','exam_version_id','planned_revision'],'erp_scope_unique'));
L24: Schema::table('exam_result_publications', function (Blueprint $table) {
L26: $table->dropUnique('erp_scope_revision_unique');
```

``` text
L10: Schema::create('exam_result_publications', function (Blueprint $table) {
L21: $table->unique(['school_id','exam_version_id','planned_revision'], 'erp_scope_unique');
L22: $table->unique(['school_id','id'], 'erp_school_id_unique');
L23: $table->foreign('school_id')->references('id')->on('schools')->restrictOnDelete();
L24: $table->foreign('published_by')->references('id')->on('users')->restrictOnDelete();
L26: Schema::create('exam_published_results', function (Blueprint $table) {
L35: $table->unique(['publication_id','exam_attempt_id'], 'epr_attempt_unique');
L36: $table->index(['school_id','student_id'], 'epr_student_idx');
L37: $table->foreign(['school_id','publication_id'],'epr_publication_fk')->references(['school_id','id'])->on('exam_result_publications')->restrictOnDelete();
L38: $table->foreign(['school_id','exam_attempt_id'],'epr_attempt_fk')->references(['school_id','id'])->on('exam_attempts')->restrictOnDelete();
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### A36 — Export Excel analisis

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/ReportExcelExportController.php`

``` text
L18: public function __construct(private ResultPublicationAccess $access,
L21: private function scope(Request $request): array
L23: $this->access->requireRole($request->user(), 'admin');
L24: return $request->validate([
L31: public function results(Request $request)
L33: $s = $this->scope($request);
L35: $r = $this->results->report($request->user(), (int)$s['period'], (int)$s['package'], (int)$s['version']);
L43: return $this->download('Laporan Nilai', $s, [
L50: public function analysis(Request $request)
L52: $s = $this->scope($request);
L54: $r = $this->analysis->report($request->user(), (int)$s['period'], (int)$s['package'], (int)$s['version']);
L58: abort_unless($r['ready'], 409, 'Analisis belum tersedia.');
L65: return $this->download('Analisis Jawaban', $s, [
L73: private function put(Worksheet $sheet, int $line, array $values): void
L78: $sheet->setCellValueExplicit($cell, $value,
L83: private function download(string $title, array $scope, array $meta, array $headers, array $rows, array $formats, string $prefix)
L87: $sheet = $book->getActiveSheet();
L88: $sheet->setTitle($title);
L93: $this->put($sheet, $line++, $row);
L96: $this->put($sheet, $head, $headers);
L98: foreach ($rows as $row) $this->put($sheet, $line++, $row);
L100: $sheet->getStyle("A{$head}:{$last}{$head}")->getFont()->setBold(true);
```

**Service/guard:** `app/Services/Exams/AnswerAnalysisReportService.php`

``` text
L13: public function __construct(private ResultPublicationAccess $access, private ExamItemAnalysisService $analysis) {}
L15: public function report(User $actor, int $period, int $package, int $version): array
L18: return DB::transaction(function () use ($actor, $school, $period, $package, $version) {
L19: School::query()->lockForUpdate()->findOrFail($school);
L20: $fresh = User::query()->where('school_id', $school)->findOrFail($actor->id);
```

**Test kandidat:** `tests/Support/ExamItemAnalysisCases.php`

``` text
L18: public function test_item_analysis_merges_actual_sessions(): void
L35: public function test_item_analysis_waits_for_session_end(): void
L47: public function test_item_analysis_waits_for_evaluation(): void
L58: public function test_item_analysis_manual_grading_and_regrade_changes_fingerprint(): void
L73: public function test_item_analysis_absent_blank_and_partial_credit(): void
L88: public function test_item_analysis_read_only_and_stable_fingerprint(): void
L107: public function test_item_analysis_wrong_school_rejected(): void
L117: public function test_item_analysis_cli_summary_only(): void
```

**Route kandidat:**

``` text
L772: \Illuminate\Support\Facades\Route::get('/admin/result-report/excel', [\App\Http\Controllers\ReportExcelExportController::class, 'results'])->middleware(['school.context', 'account.active', 'role:admin', 'private.no-cache', 'throttle:10,1'])->name('results.report.excel');
L773: \Illuminate\Support\Facades\Route::get('/admin/answer-analysis/excel', [\App\Http\Controllers\ReportExcelExportController::class, 'analysis'])->middleware(['school.context', 'account.active', 'role:admin', 'private.no-cache', 'throttle:10,1'])->name('results.analysis.excel');
```

**Migration kandidat:**
`2026_12_04_094427_add_practice_engine_to_exam_attempts.php`,
`2026_12_04_083826_create_exam_attempts_and_admission_recoveries_tables.php`,
`2026_12_05_053904_add_main_exam_engine_to_exam_attempts.php`,
`2026_12_06_051207_add_supervisor_controls_to_exam_attempts.php`,
`2026_12_06_125838_add_answer_evaluation_to_exam_attempts_and_questions.php`

``` text
L9: Schema::table('exam_attempts', function (Blueprint $table) {
L16: Schema::create('exam_practice_answers', function (Blueprint $table) {
L24: $table->unique(['exam_attempt_id','question_version_id'],'epa_attempt_question_unique');
L25: $table->foreign(['school_id','exam_attempt_id'],'epa_attempt_fk')
L26: ->references(['school_id','id'])->on('exam_attempts')->restrictOnDelete();
L27: $table->foreign(['school_id','question_version_id'],'epa_question_fk')
L28: ->references(['school_id','id'])->on('question_versions')->restrictOnDelete();
L33: Schema::dropIfExists('exam_practice_answers');
L34: Schema::table('exam_attempts', function (Blueprint $table) {
```

``` text
L10: Schema::create('exam_attempts', function (Blueprint $table) {
L21: $table->unique(['exam_session_id','student_id','exam_version_id'], 'ea_student_exam_unique');
L22: $table->unique(['school_id','id'], 'ea_school_id_unique');
L23: $table->index(['school_id','student_id','status'], 'ea_student_idx');
L24: $table->foreign(['school_id','exam_session_id'], 'ea_session_fk')
L25: ->references(['school_id','id'])->on('exam_sessions')->restrictOnDelete();
L26: $table->foreign(['school_id','student_id'], 'ea_user_fk')
L27: ->references(['school_id','id'])->on('users')->restrictOnDelete();
L28: $table->foreign(['school_id','exam_version_id'], 'ea_version_fk')
L29: ->references(['school_id','id'])->on('exam_versions')->restrictOnDelete();
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### A37 — Pengaturan akhir

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/Admin/SchoolSettingsController.php`

``` text
L16: public function edit(
L20: $school = $request->user()->school;
L26: 'licenseSummary' => $licenses->summary($school),
L30: public function update(
L34: $data = $request->validated();
L36: $branding->update(
L37: school: $request->user()->school,
L40: logo: $request->file('logo'),
L41: removeLogo: $request->boolean('remove_logo')
```

**Service/guard:** `app/Services/Schools/SchoolBrandingService.php`

``` text
L14: public function update(
L39: $oldPath = DB::transaction(
L40: function () use (
L48: ->lockForUpdate()
```

**Test kandidat:** `tests/Feature/SchoolSettingsTest.php`

``` text
L50: public function test_admin_can_open_school_settings(): void
L64: public function test_admin_can_update_school_branding(): void
L103: public function test_admin_can_upload_school_logo(): void
L138: public function test_replacing_logo_removes_old_file(): void
L173: public function test_admin_can_remove_school_logo(): void
L206: public function test_invalid_logo_file_is_rejected(): void
L229: public function test_admin_cannot_modify_protected_settings(): void
L276: public function test_teacher_and_student_cannot_manage_settings(): void
L300: public function test_operator_can_create_and_update_license(): void
L341: public function test_license_expiry_respects_school_timezone(): void
L392: public function test_unconfigured_license_is_not_active(): void
L417: public function test_student_quota_is_school_scoped(): void
L462: public function test_public_logo_is_school_scoped(): void
```

**Route kandidat:**

``` text
L187: SchoolSettingsController::class,
L192: SchoolSettingsController::class,
```

**Migration kandidat:** `2026_11_30_124859_create_schools_table.php`,
`2026_11_30_155306_add_branding_to_schools_table.php`

``` text
L11: Schema::create('schools', function (Blueprint $table) {
L14: $table->string('code', 50)->unique();
L23: Schema::dropIfExists('schools');
```

``` text
L11: Schema::table('schools', function (Blueprint $table) {
L19: Schema::table('schools', function (Blueprint $table) {
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### G01 — Dashboard

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/DashboardController.php`

``` text
L16: public function __invoke(
L25: $user = $request->user();
L28: $current = $calendar->current($school);
L31: 'licenseSummary' => $user->isAdmin()
L32: ? $licenses->summary($school)
L37: 'masterSummary' => $user->isAdmin()
L38: ? $catalog->summary(
L44: 'teacherSummary' => $user->isAdmin()
L45: ? $teachers->summary($school)
L48: 'teachingSummary' => $user->isTeacher()
L49: ? $assignments->summary($user)
L52: 'studentSummary' => $user->isAdmin()
L53: ? $students->summary($school)
L56: 'rosterCount' => $user->isTeacher()
L57: ? $students->teacherRoster($user)->count()
L60: 'studentEnrollment' => $user->isStudent()
L61: ? $students->currentEnrollment($user)
```

**Service/guard:** `app/Services/Teachers/TeacherAssignmentService.php`

``` text
L11: use Illuminate\Validation\ValidationException;
L15: public function __construct(
L20: private function resolveReferences(
L28: throw ValidationException::withMessages([
L39: throw ValidationException::withMessages([
L49: throw ValidationException::withMessages([
L64: throw ValidationException::withMessages([
L74: public function create(
L79: return DB::transaction(function () use (
L85: ->lockForUpdate()
L103: ->where('school_id', $lockedSchool->id)
L110: throw ValidationException::withMessages([
L119: $assignment->school_id = $lockedSchool->id;
L136: public function setStatus(
L142: DB::transaction(function () use (
L149: ->lockForUpdate()
L158: ->where('school_id', $lockedSchool->id)
L176: public function effective(User $teacher): Builder
L178: abort_unless(
L185: ->where('school_id', $teacher->school_id)
L189: ->whereHas('teacher', function ($query) {
L195: ->whereHas('school', function ($query) {
L199: ->whereHas('subject', function ($query) {
L203: ->whereHas('schoolClass', function ($query) {
L207: ->whereHas('academicYear', function ($query) {
L211: ->whereHas('semester', function ($query) {
L216: public function allows(
L229: public function summary(User $teacher): array
```

**Test kandidat:** `tests/Feature/LayoutFoundationTest.php`

``` text
L29: public function test_admin_dashboard_uses_staff_layout(): void
L46: public function test_teacher_menu_is_restricted(): void
L63: public function test_student_dashboard_uses_student_layout(): void
L82: public function test_dashboard_menu_has_active_state(): void
L96: public function test_pending_modules_are_disabled(): void
```

**Route kandidat:**

``` text
L151: Route::get('/dashboard', DashboardController::class)
L586: Route::get('/dashboard', DashboardController::class)
L712: Route::get('/dashboard', DashboardController::class)
```

**Migration kandidat:**
`2026_11_30_171921_create_teacher_assignments_table.php`

``` text
L11: Schema::create('teacher_assignments', function (Blueprint $table) {
L14: $table->foreignId('school_id')
L28: $table->foreign(
L31: )->references(['school_id', 'id'])
L35: $table->foreign(
L38: )->references(['school_id', 'id'])
L42: $table->foreign(
L45: )->references(['school_id', 'id'])
L49: $table->foreign(
L52: )->references(['school_id', 'academic_year_id', 'id'])
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### G02 — Akses mata pelajaran kelas siswa sesuai penugasan

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/Teacher/TeachingController.php`

``` text
L12: public function __construct(
L17: public function subjects(Request $request): View
L19: return $this->render($request, 'subject');
L22: public function classes(Request $request): View
L24: return $this->render($request, 'class');
L27: private function render(
L31: $teacher = $request->user();
```

**Service/guard:** `app/Services/Teachers/TeacherAssignmentService.php`

``` text
L11: use Illuminate\Validation\ValidationException;
L15: public function __construct(
L20: private function resolveReferences(
L28: throw ValidationException::withMessages([
L39: throw ValidationException::withMessages([
L49: throw ValidationException::withMessages([
L64: throw ValidationException::withMessages([
L74: public function create(
L79: return DB::transaction(function () use (
L85: ->lockForUpdate()
L103: ->where('school_id', $lockedSchool->id)
L110: throw ValidationException::withMessages([
L119: $assignment->school_id = $lockedSchool->id;
L136: public function setStatus(
L142: DB::transaction(function () use (
L149: ->lockForUpdate()
L158: ->where('school_id', $lockedSchool->id)
L176: public function effective(User $teacher): Builder
L178: abort_unless(
L185: ->where('school_id', $teacher->school_id)
L189: ->whereHas('teacher', function ($query) {
L195: ->whereHas('school', function ($query) {
L199: ->whereHas('subject', function ($query) {
L203: ->whereHas('schoolClass', function ($query) {
L207: ->whereHas('academicYear', function ($query) {
L211: ->whereHas('semester', function ($query) {
L216: public function allows(
L229: public function summary(User $teacher): array
```

**Test kandidat:** `tests/Feature/TeacherManagementTest.php`

``` text
L208: public function test_admin_can_open_teacher_pages(): void
L229: public function test_admin_can_create_teacher_with_hashed_password(): void
L273: public function test_admin_can_update_teacher_without_changing_password(): void
L311: public function test_teacher_email_is_globally_unique(): void
L340: public function test_invalid_credentials_and_protected_fields_are_rejected(): void
L388: public function test_password_reset_revokes_stored_sessions_and_remember_token(): void
L434: public function test_deactivated_teacher_cannot_login(): void
L471: public function test_teacher_management_rejects_other_schools_and_roles(): void
L510: public function test_teacher_list_search_filter_and_pagination_are_scoped(): void
L567: public function test_admin_can_create_teacher_assignment(): void
L604: public function test_duplicate_assignments_are_rejected_but_team_teaching_is_allowed(): void
L635: public function test_assignment_rejects_cross_school_resources(): void
L676: public function test_assignment_rejects_class_from_different_academic_year(): void
L695: public function test_assignment_rejects_inactive_teachers_subjects_and_classes(): void
```

**Route kandidat:**

``` text
L622: TeachingController::class,
L627: TeachingController::class,
```

**Migration kandidat:**
`2026_11_30_171921_create_teacher_assignments_table.php`

``` text
L11: Schema::create('teacher_assignments', function (Blueprint $table) {
L14: $table->foreignId('school_id')
L28: $table->foreign(
L31: )->references(['school_id', 'id'])
L35: $table->foreign(
L38: )->references(['school_id', 'id'])
L42: $table->foreign(
L45: )->references(['school_id', 'id'])
L49: $table->foreign(
L52: )->references(['school_id', 'academic_year_id', 'id'])
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### G03 — Bank soal CRUD dan versi

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/QuestionBankController.php`

``` text
L18: public function __construct(
L23: private function routePrefix(User $user): string
L25: return $user->isAdmin()
L30: public function index(Request $request): View
L32: $actor = $request->user();
L34: $filters = $request->validate([
L50: Rule::enum(QuestionType::class),
L84: function ($query) use ($search) {
L85: $query->whereHas(
L87: function ($versionQuery) use ($search) {
L88: $versionQuery->where(
L89: function ($textQuery) use ($search) {
L123: 'routePrefix' => $this->routePrefix($actor),
L131: public function create(Request $request): View
L133: $actor = $request->user();
L146: 'routePrefix' => $this->routePrefix($actor),
L150: public function store(
L153: $actor = $request->user();
L157: $request->validated()
L162: $this->routePrefix($actor) . '.edit',
L168: public function edit(
L174: $actor = $request->user();
```

**Service/guard:** `app/Services/Questions/QuestionBankService.php`

``` text
L17: use Illuminate\Validation\ValidationException;
L21: public function __construct(
L26: private function authorizeActor(User $actor): void
L28: abort_unless(
L35: Gate::forUser($actor)->authorize(
L42: private function mutate(
L46: return DB::transaction(function () use ($actor, $callback) {
L48: ->lockForUpdate()
L49: ->findOrFail($actor->school_id);
L54: abort_unless(
L61: $this->authorizeActor($freshActor);
L67: public function availableSubjects(
L71: $this->authorizeActor($actor);
L74: ->where('school_id', $actor->school_id);
L91: public function visible(User $actor): Builder
L93: $this->authorizeActor($actor);
L96: ->where('school_id', $actor->school_id);
L111: public function find(
L124: public function createDraft(
L130: function (User $actor) use ($data) {
L136: throw ValidationException::withMessages([
L145: $question->school_id = $actor->school_id;
L157: $version->school_id = $question->school_id;
L183: public function updateDraftMetadata(
L190: function (User $actor) use ($id, $data) {
L196: ->lockForUpdate()
L200: throw ValidationException::withMessages([
L225: public function mutateDraft(
L233: function (User $actor) use ($id, $expectedVersionId, $callback) {
L238: ->lockForUpdate()
L242: throw ValidationException::withMessages([
L250: throw ValidationException::withMessages([
L269: public function revisePublished(User $actor, int $id, string $expected): Question
L271: return $this->mutate($actor, function (User $actor) use ($id, $expected) {
L273: $previous = $question->versions()->orderByDesc('version_number')->lockForUpdate()->firstOrFail();
```

**Test kandidat:** `tests/Feature/QuestionBankFoundationTest.php`

``` text
L228: public function test_admin_and_teacher_can_open_question_bank_pages(): void
L248: public function test_admin_can_create_drafts_for_all_six_question_types(): void
L300: public function test_admin_can_update_draft_metadata_without_creating_new_version(): void
L340: public function test_invalid_and_protected_question_fields_are_rejected(): void
L395: public function test_inactive_and_foreign_subjects_cannot_be_used_for_new_drafts(): void
L426: public function test_teacher_can_create_questions_only_for_effective_assigned_subjects(): void
L462: public function test_teacher_without_assignments_cannot_create_questions(): void
L485: public function test_teacher_can_only_view_and_edit_own_questions(): void
L541: public function test_revoking_assignment_removes_teacher_access_but_preserves_questions(): void
L581: public function test_semester_switch_restricts_question_access_without_deleting_history(): void
L614: public function test_admin_cannot_access_questions_from_another_school(): void
L658: public function test_students_cannot_access_question_bank_routes(): void
L697: public function test_question_search_filters_and_pagination_work(): void
L755: public function test_published_version_metadata_cannot_be_updated(): void
```

**Route kandidat:**

``` text
L458: QuestionBankController::class,
L463: QuestionBankController::class,
L468: QuestionBankController::class,
L473: QuestionBankController::class,
L478: QuestionBankController::class,
L642: QuestionBankController::class,
L647: QuestionBankController::class,
L652: QuestionBankController::class,
L657: QuestionBankController::class,
L662: QuestionBankController::class,
```

**Migration kandidat:**
`2026_12_03_071323_create_question_bank_tables.php`

``` text
L17: Schema::create('questions', function (Blueprint $table) {
L20: $table->foreignId('school_id')
L38: $table->foreign(
L41: )->references(['school_id', 'id'])
L45: $table->foreign(
L48: )->references(['school_id', 'id'])
L52: $table->unique(
L54: 'qb_school_subject_identity_unique'
L57: $table->index(
L62: $table->index(
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### G04 — Empat tipe objektif termasuk PG kategori

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/ObjectiveQuestionController.php`

``` text
L11: public function update(
L16: $actor = $request->user();
L18: $editor->save(
L21: $request->all()
L24: $prefix = $actor->isAdmin()
```

**Service/guard:** `app/Services/Questions/ObjectiveQuestionService.php`

``` text
L13: use Illuminate\Validation\ValidationException;
L17: public function __construct(
L22: private function isMapped(QuestionType $type): bool
L30: private function invalid(
L34: throw ValidationException::withMessages([
L39: private function validateContent(
L43: abort_unless($type->usesOptions(), 404);
L106: 'school_id' => ['missing'],
L276: public function validateForImport(QuestionType $type, array $input): void
L281: public function save(
L298: function (Question $question, QuestionVersion $version) use ($input) {
L383: private function insertOption(
L392: $option->school_id = $version->school_id;
L402: public function editorData(
L408: abort_unless(
```

**Test kandidat:** `tests/Feature/ObjectiveQuestionEditorTest.php`

``` text
L255: public function test_single_choice_save_and_editor_reload(): void
L320: public function test_multiple_choice_proportional_credit(): void
L352: public function test_categorical_save_and_credit(): void
L409: public function test_matching_save_and_credit_with_distractor(): void
L451: public function test_all_or_nothing_and_half_credit(): void
L504: public function test_resaving_replaces_options_and_keeps_version(): void
L539: public function test_single_choice_requires_exactly_one_correct_answer(): void
L567: public function test_multiple_choice_rejects_all_correct_and_all_wrong(): void
L592: public function test_duplicate_and_blank_item_content_are_rejected(): void
L615: public function test_invalid_method_and_non_list_items_are_rejected(): void
L648: public function test_categorical_rejects_invalid_target_and_duplicate_categories(): void
L679: public function test_matching_rejects_duplicate_pairs(): void
L699: public function test_protected_fields_cannot_be_submitted(): void
L726: public function test_invalid_update_preserves_existing_content(): void
```

**Route kandidat:**

``` text
L483: ObjectiveQuestionController::class,
L667: ObjectiveQuestionController::class,
```

**Migration kandidat:**
`2026_12_03_071323_create_question_bank_tables.php`

``` text
L17: Schema::create('questions', function (Blueprint $table) {
L20: $table->foreignId('school_id')
L38: $table->foreign(
L41: )->references(['school_id', 'id'])
L45: $table->foreign(
L48: )->references(['school_id', 'id'])
L52: $table->unique(
L54: 'qb_school_subject_identity_unique'
L57: $table->index(
L62: $table->index(
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### G05 — Partial credit

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/ObjectiveQuestionController.php`

``` text
L11: public function update(
L16: $actor = $request->user();
L18: $editor->save(
L21: $request->all()
L24: $prefix = $actor->isAdmin()
```

**Service/guard:** `app/Services/Questions/ObjectiveCreditService.php`

``` text
L8: use Illuminate\Validation\ValidationException;
L13: private function invalidAnswer(): never
L15: throw ValidationException::withMessages([
L20: private function validKeys(mixed $keys): bool
L32: return count($keys) === count(array_unique($keys));
L35: public function credit(
L137: private function choiceRatio(
L205: private function mappedRatio(
L235: && count(array_unique($correct)) !== count($correct)
```

**Test kandidat:** `tests/Feature/ObjectiveQuestionEditorTest.php`

``` text
L255: public function test_single_choice_save_and_editor_reload(): void
L320: public function test_multiple_choice_proportional_credit(): void
L352: public function test_categorical_save_and_credit(): void
L409: public function test_matching_save_and_credit_with_distractor(): void
L451: public function test_all_or_nothing_and_half_credit(): void
L504: public function test_resaving_replaces_options_and_keeps_version(): void
L539: public function test_single_choice_requires_exactly_one_correct_answer(): void
L567: public function test_multiple_choice_rejects_all_correct_and_all_wrong(): void
L592: public function test_duplicate_and_blank_item_content_are_rejected(): void
L615: public function test_invalid_method_and_non_list_items_are_rejected(): void
L648: public function test_categorical_rejects_invalid_target_and_duplicate_categories(): void
L679: public function test_matching_rejects_duplicate_pairs(): void
L699: public function test_protected_fields_cannot_be_submitted(): void
L726: public function test_invalid_update_preserves_existing_content(): void
```

**Route kandidat:**

``` text
L483: ObjectiveQuestionController::class,
L667: ObjectiveQuestionController::class,
```

**Migration kandidat:**
`2026_12_03_071323_create_question_bank_tables.php`

``` text
L17: Schema::create('questions', function (Blueprint $table) {
L20: $table->foreignId('school_id')
L38: $table->foreign(
L41: )->references(['school_id', 'id'])
L45: $table->foreign(
L48: )->references(['school_id', 'id'])
L52: $table->unique(
L54: 'qb_school_subject_identity_unique'
L57: $table->index(
L62: $table->index(
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### G06 — Short answer

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/WrittenQuestionController.php`

``` text
L11: public function update(Request $request, int $question, WrittenQuestionService $editor): RedirectResponse
L13: $actor = $request->user();
L14: $editor->save($actor, $question, $request->all());
L15: $prefix = $actor->isAdmin() ? 'admin.questions' : 'teacher.questions';
```

**Service/guard:** `app/Services/Questions/WrittenQuestionService.php`

``` text
L10: use Illuminate\Validation\ValidationException;
L14: public function __construct(
L20: private function invalid(string $field, string $message): never
L22: throw ValidationException::withMessages([$field => $message]);
L25: private function validateContent(QuestionType $type, array $input): array
L27: abort_unless(in_array($type, [QuestionType::ShortAnswer, QuestionType::Essay], true), 404);
L51: 'school_id',
L94: private function shortConfiguration(array $data): array
L122: private function essayConfiguration(array $data): array
L148: public function validateForImport(QuestionType $type, array $input): void
L158: public function save(User $actor, int $questionId, array $input): Question
L167: function (Question $question, QuestionVersion $version) use ($input) {
L185: public function editorData(Question $question, QuestionVersion $version): array
L188: abort_unless(in_array($type, [QuestionType::ShortAnswer, QuestionType::Essay], true)
```

**Test kandidat:** `tests/Feature/WrittenQuestionEditorTest.php`

``` text
L144: public function test_short_answer_can_be_saved_and_reloaded(): void
L162: public function test_short_answer_credit_handles_normalization_and_partial_credit(): void
L185: public function test_case_sensitive_matching_preserves_letter_case(): void
L202: public function test_short_answer_requires_at_least_one_full_credit_answer(): void
L214: public function test_duplicate_normalized_alternatives_are_rejected(): void
L223: public function test_invalid_alternative_credit_percentages_are_rejected(): void
L234: public function test_invalid_alternative_lists_and_lengths_are_rejected(): void
L250: public function test_essay_guidance_and_rubric_can_be_saved_and_reloaded(): void
L271: public function test_ungraded_essay_returns_null_instead_of_zero(): void
L280: public function test_essay_credit_uses_total_rubric_points(): void
L292: public function test_essay_grading_requires_exactly_the_configured_criteria(): void
L306: public function test_essay_grading_rejects_invalid_awarded_points(): void
L319: public function test_duplicate_and_blank_rubric_criteria_are_rejected(): void
L330: public function test_invalid_rubric_points_and_criterion_counts_are_rejected(): void
```

**Route kandidat:**

``` text
L488: WrittenQuestionController::class,
L672: WrittenQuestionController::class,
```

**Migration kandidat:**
`2026_12_03_071323_create_question_bank_tables.php`

``` text
L17: Schema::create('questions', function (Blueprint $table) {
L20: $table->foreignId('school_id')
L38: $table->foreign(
L41: )->references(['school_id', 'id'])
L45: $table->foreign(
L48: )->references(['school_id', 'id'])
L52: $table->unique(
L54: 'qb_school_subject_identity_unique'
L57: $table->index(
L62: $table->index(
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### G07 — Essay

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/WrittenQuestionController.php`

``` text
L11: public function update(Request $request, int $question, WrittenQuestionService $editor): RedirectResponse
L13: $actor = $request->user();
L14: $editor->save($actor, $question, $request->all());
L15: $prefix = $actor->isAdmin() ? 'admin.questions' : 'teacher.questions';
```

**Service/guard:** `app/Services/Questions/WrittenQuestionService.php`

``` text
L10: use Illuminate\Validation\ValidationException;
L14: public function __construct(
L20: private function invalid(string $field, string $message): never
L22: throw ValidationException::withMessages([$field => $message]);
L25: private function validateContent(QuestionType $type, array $input): array
L27: abort_unless(in_array($type, [QuestionType::ShortAnswer, QuestionType::Essay], true), 404);
L51: 'school_id',
L94: private function shortConfiguration(array $data): array
L122: private function essayConfiguration(array $data): array
L148: public function validateForImport(QuestionType $type, array $input): void
L158: public function save(User $actor, int $questionId, array $input): Question
L167: function (Question $question, QuestionVersion $version) use ($input) {
L185: public function editorData(Question $question, QuestionVersion $version): array
L188: abort_unless(in_array($type, [QuestionType::ShortAnswer, QuestionType::Essay], true)
```

**Test kandidat:** `tests/Feature/WrittenQuestionEditorTest.php`

``` text
L144: public function test_short_answer_can_be_saved_and_reloaded(): void
L162: public function test_short_answer_credit_handles_normalization_and_partial_credit(): void
L185: public function test_case_sensitive_matching_preserves_letter_case(): void
L202: public function test_short_answer_requires_at_least_one_full_credit_answer(): void
L214: public function test_duplicate_normalized_alternatives_are_rejected(): void
L223: public function test_invalid_alternative_credit_percentages_are_rejected(): void
L234: public function test_invalid_alternative_lists_and_lengths_are_rejected(): void
L250: public function test_essay_guidance_and_rubric_can_be_saved_and_reloaded(): void
L271: public function test_ungraded_essay_returns_null_instead_of_zero(): void
L280: public function test_essay_credit_uses_total_rubric_points(): void
L292: public function test_essay_grading_requires_exactly_the_configured_criteria(): void
L306: public function test_essay_grading_rejects_invalid_awarded_points(): void
L319: public function test_duplicate_and_blank_rubric_criteria_are_rejected(): void
L330: public function test_invalid_rubric_points_and_criterion_counts_are_rejected(): void
```

**Route kandidat:**

``` text
L488: WrittenQuestionController::class,
L672: WrittenQuestionController::class,
```

**Migration kandidat:**
`2026_12_03_071323_create_question_bank_tables.php`

``` text
L17: Schema::create('questions', function (Blueprint $table) {
L20: $table->foreignId('school_id')
L38: $table->foreign(
L41: )->references(['school_id', 'id'])
L45: $table->foreign(
L48: )->references(['school_id', 'id'])
L52: $table->unique(
L54: 'qb_school_subject_identity_unique'
L57: $table->index(
L62: $table->index(
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### G08 — Preview soal

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/QuestionLifecycleController.php`

``` text
L19: public function __construct(private readonly QuestionBankService $bank,
L24: private function prefix(Request $request): string
L25: { return $request->user()->isAdmin() ? 'admin.questions' : 'teacher.questions'; }
L27: public function publish(Request $request, int $question): RedirectResponse
L29: $data = $request->validate(['version_id'=>['required','integer','min:1'],
L31: $this->publication->publish($request->user(),$question,(int)$data['version_id'],$data[DraftRevision::FIELD]);
L32: return redirect()->route($this->prefix($request).'.edit',$question)->with('success','Soal berhasil dipublikasikan.');
L35: public function revise(Request $request, int $question): RedirectResponse
L37: $data = $request->validate([DraftRevision::FIELD=>['required','string','max:40']]);
L38: $this->bank->revisePublished($request->user(),$question,$data[DraftRevision::FIELD]);
L39: return redirect()->route($this->prefix($request).'.edit',$question)->with('success','Draft revisi berhasil dibuat.');
L42: public function index(Request $request, int $question): View
L44: $q=$this->bank->find($request->user(),$question);
L46: 'versions'=>$q->versions()->orderByDesc('version_number')->paginate(10),
L47: 'routePrefix'=>$this->prefix($request)]);
L50: public function show(Request $request, int $question, int $version): View
L52: $q=$this->bank->find($request->user(),$question);
L53: $v=$q->versions()->findOrFail($version);
L54: $prefix=$this->prefix($request);
L68: public function media(Request $request, int $question, int $version, int $media): StreamedResponse
L70: $q=$this->bank->find($request->user(),$question);
L71: $v=$q->versions()->findOrFail($version);
```

**Service/guard:**
`app/Services/Questions/QuestionPublicationService.php`

``` text
L12: use Illuminate\Validation\ValidationException;
L17: public function __construct(
L26: private function invalid(string $message): never
L28: throw ValidationException::withMessages(['question' => $message]);
L31: private function media(Question $q, array $ids, bool $own): void
L34: $file = QuestionMedia::query()->where('school_id', $q->school_id)
L46: public function validate(Question $q, QuestionVersion $v, bool $historical = false): void
L50: || (int) $v->question_id !== (int) $q->id || (int) $v->school_id !== (int) $q->school_id
L137: !$stimulus || (int) $stimulus->school_id !== (int) $q->school_id
L152: public function publish(User $actor, int $id, int $versionId, string $expected): Question
L158: function (Question $q, QuestionVersion $v) use ($expected) {
```

**Test kandidat:** `tests/Feature/QuestionBankIntegrationTest.php`

``` text
L188: public function test_both_portals_have_lifecycle_routes_and_token_forms(): void
L203: public function test_all_six_types_can_be_published_without_changing_scoring(): void
L219: public function test_incomplete_draft_cannot_be_published(): void
L229: public function test_corrupted_scoring_configuration_cannot_be_published(): void
L240: public function test_corrupted_option_group_cannot_be_published(): void
L249: public function test_publication_rejects_inconsistent_rich_content(): void
L259: public function test_missing_referenced_image_blocks_publication(): void
L270: public function test_published_versions_are_read_only_for_all_existing_editor_actions(): void
L293: public function test_repeated_publication_does_not_mutate_original_snapshot(): void
L302: public function test_revision_copies_options_scoring_rich_and_stimulus_without_copying_files(): void
L323: public function test_new_draft_does_not_replace_published_version_and_second_publication_is_preserved(): void
L340: public function test_cannot_create_revision_when_latest_is_draft(): void
L349: public function test_stale_revision_creation_token_cannot_create_duplicate_draft(): void
L359: public function test_missing_token_is_rejected_on_all_existing_mutation_routes(): void
```

**Route kandidat:**

``` text
L513: Route::post('/{question}/publish', [QuestionLifecycleController::class, 'publish'])->whereNumber('question')->name('publish');
L514: Route::post('/{question}/revise', [QuestionLifecycleController::class, 'revise'])->whereNumber('question')->name('revise');
L515: Route::get('/{question}/versions', [QuestionLifecycleController::class, 'index'])->whereNumber('question')->name('versions.index');
L516: Route::get('/{question}/versions/{version}', [QuestionLifecycleController::class, 'show'])->whereNumber('question')->whereNumber('version')->name('versions.show');
L517: Route::get('/{question}/versions/{version}/media/{media}', [QuestionLifecycleController::class, 'media'])->whereNumber('question')->whereNumber('version')->whereNumber('media')->name('versions.media');
L697: Route::post('/{question}/publish', [QuestionLifecycleController::class, 'publish'])->whereNumber('question')->name('publish');
L698: Route::post('/{question}/revise', [QuestionLifecycleController::class, 'revise'])->whereNumber('question')->name('revise');
L699: Route::get('/{question}/versions', [QuestionLifecycleController::class, 'index'])->whereNumber('question')->name('versions.index');
L700: Route::get('/{question}/versions/{version}', [QuestionLifecycleController::class, 'show'])->whereNumber('question')->whereNumber('version')->name('versions.show');
L701: Route::get('/{question}/versions/{version}/media/{media}', [QuestionLifecycleController::class, 'media'])->whereNumber('question')->whereNumber('version')->whereNumber('media')->name('versions.media');
```

**Migration kandidat:**
`2026_12_03_071323_create_question_bank_tables.php`

``` text
L17: Schema::create('questions', function (Blueprint $table) {
L20: $table->foreignId('school_id')
L38: $table->foreign(
L41: )->references(['school_id', 'id'])
L45: $table->foreign(
L48: )->references(['school_id', 'id'])
L52: $table->unique(
L54: 'qb_school_subject_identity_unique'
L57: $table->index(
L62: $table->index(
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### G09 — Rich text dan sanitasi

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/RichQuestionController.php`

``` text
L16: public function __construct(
L24: private function prefix(Request $request): string
L26: return $request->user()->isAdmin() ? 'admin.questions' : 'teacher.questions';
L29: private function backToEditor(Request $request, int $id, string $message, string $field = 'prompt'): RedirectResponse
L31: return redirect()->route($this->prefix($request).'.rich.edit', [
L36: public function edit(Request $request, int $question): View
L38: $record = $this->bank->find($request->user(), $question);
L40: abort_unless($version !== null, 404);
L41: $routePrefix = $this->prefix($request);
L43: $field = $request->query('field', 'prompt');
L44: abort_unless(is_string($field) && array_key_exists($field, $fields), 404);
L63: foreach ($version->options()->get() as $option) {
L80: 'stimuli' => $this->rich->stimuli($request->user(), $record, $version)->orderBy('title')->orderBy('id')->get(),
L84: public function update(Request $request, int $question): RedirectResponse
L86: $this->rich->save($request->user(), $question, $request->all());
L87: return $this->backToEditor($request, $question, 'Format soal berhasil disimpan.', $request->input('field'));
L90: public function storeMedia(Request $request, int $question): RedirectResponse
L92: $data = $request->validate([
L96: $this->media->upload($request->user(), $question, (int) $data['version_id'], $data['image']);
L97: return $this->backToEditor($request, $question, 'Gambar berhasil diunggah. Pilih gambar untuk menyisipkannya.');
L100: public function showMedia(Request $request, int $question, int $media): StreamedResponse
L102: return $this->media->show($request->user(), $question, $media);
```

**Service/guard:** `app/Services/Questions/RichDocumentService.php`

``` text
L7: use Illuminate\Validation\ValidationException;
L12: private function invalid(string $message): never
L14: throw ValidationException::withMessages(['source' => $message]);
L17: private function escape(string $text): string
L23: private function inline(string $text): array
L48: public function parse(string $source): array
L145: return ['plain' => $text, 'blocks' => $blocks, 'media_ids' => array_values(array_unique($mediaIds))];
L148: public function literal(string $text): HtmlString
L153: public function render(string $source, Closure $mediaUrl): HtmlString
```

**Test kandidat:** `tests/Feature/RichQuestionMediaTest.php`

``` text
L196: public function test_rich_page_requires_saved_basic_content(): void
L206: public function test_markup_renders_format_lists_tables_and_formula_without_html_input(): void
L217: public function test_raw_html_and_external_urls_are_literal_not_executable(): void
L228: public function test_rich_prompt_persists_and_does_not_change_scoring(): void
L243: public function test_option_rich_content_preserves_option_keys_and_correct_answer(): void
L255: public function test_duplicate_option_projection_is_rejected(): void
L264: public function test_stale_rich_fingerprint_cannot_overwrite_new_content(): void
L275: public function test_basic_editor_preserves_unchanged_formats_and_removes_changed_fields(): void
L295: public function test_written_basic_editor_clears_changed_prompt_format_but_preserves_answers(): void
L306: public function test_all_six_types_support_rich_prompts_without_scoring_configuration_changes(): void
L319: public function test_invalid_document_structure_limits_and_fields_are_rejected(): void
L332: public function test_protected_fields_cannot_modify_scoring_or_publication(): void
L343: public function test_valid_image_is_reencoded_stored_privately_and_served_with_headers(): void
L360: public function test_svg_disguised_as_png_and_oversized_files_are_rejected(): void
```

**Route kandidat:**

``` text
L492: Route::get('/{question}/rich', [RichQuestionController::class, 'edit'])
L494: Route::patch('/{question}/rich', [RichQuestionController::class, 'update'])
L496: Route::post('/{question}/media', [RichQuestionController::class, 'storeMedia'])
L498: Route::get('/{question}/media/{media}', [RichQuestionController::class, 'showMedia'])
L500: Route::post('/{question}/stimuli', [RichQuestionController::class, 'storeStimulus'])
L502: Route::patch('/{question}/stimulus', [RichQuestionController::class, 'updateStimulus'])
L676: Route::get('/{question}/rich', [RichQuestionController::class, 'edit'])
L678: Route::patch('/{question}/rich', [RichQuestionController::class, 'update'])
L680: Route::post('/{question}/media', [RichQuestionController::class, 'storeMedia'])
L682: Route::get('/{question}/media/{media}', [RichQuestionController::class, 'showMedia'])
L684: Route::post('/{question}/stimuli', [RichQuestionController::class, 'storeStimulus'])
L686: Route::patch('/{question}/stimulus', [RichQuestionController::class, 'updateStimulus'])
```

**Migration kandidat:**
`2026_12_03_123744_create_question_rich_content_and_media.php`

``` text
L11: Schema::table('question_versions', function (Blueprint $table) {
L15: Schema::table('question_stimuli', function (Blueprint $table) {
L19: Schema::create('question_media', function (Blueprint $table) {
L25: $table->string('path', 255)->unique();
L32: $table->foreign(
L35: )->references(['school_id', 'subject_id', 'id'])
L38: $table->foreign(['school_id', 'created_by'], 'qm_creator_fk')
L39: ->references(['school_id', 'id'])
L46: Schema::dropIfExists('question_media');
L47: Schema::table('question_stimuli', function (Blueprint $table) {
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### G10 — Gambar privat

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/RichQuestionController.php`

``` text
L16: public function __construct(
L24: private function prefix(Request $request): string
L26: return $request->user()->isAdmin() ? 'admin.questions' : 'teacher.questions';
L29: private function backToEditor(Request $request, int $id, string $message, string $field = 'prompt'): RedirectResponse
L31: return redirect()->route($this->prefix($request).'.rich.edit', [
L36: public function edit(Request $request, int $question): View
L38: $record = $this->bank->find($request->user(), $question);
L40: abort_unless($version !== null, 404);
L41: $routePrefix = $this->prefix($request);
L43: $field = $request->query('field', 'prompt');
L44: abort_unless(is_string($field) && array_key_exists($field, $fields), 404);
L63: foreach ($version->options()->get() as $option) {
L80: 'stimuli' => $this->rich->stimuli($request->user(), $record, $version)->orderBy('title')->orderBy('id')->get(),
L84: public function update(Request $request, int $question): RedirectResponse
L86: $this->rich->save($request->user(), $question, $request->all());
L87: return $this->backToEditor($request, $question, 'Format soal berhasil disimpan.', $request->input('field'));
L90: public function storeMedia(Request $request, int $question): RedirectResponse
L92: $data = $request->validate([
L96: $this->media->upload($request->user(), $question, (int) $data['version_id'], $data['image']);
L97: return $this->backToEditor($request, $question, 'Gambar berhasil diunggah. Pilih gambar untuk menyisipkannya.');
L100: public function showMedia(Request $request, int $question, int $media): StreamedResponse
L102: return $this->media->show($request->user(), $question, $media);
```

**Service/guard:** `app/Services/Questions/QuestionMediaService.php`

``` text
L12: use Illuminate\Validation\ValidationException;
L18: public function __construct(
L25: private function invalid(string $message): never
L27: throw ValidationException::withMessages(['image' => $message]);
L30: public function files(Question $question)
L32: return QuestionMedia::query()->where('school_id', $question->school_id)
L37: private function encode(UploadedFile $file): array
L89: public function validateImportImage(UploadedFile $file): void
L94: public function upload(User $actor, int $id, int $versionId, UploadedFile $file, ?callable $trackPath = null): QuestionMedia
L99: abort_unless($version !== null, 404);
L101: throw ValidationException::withMessages(['version_id' => 'Versi soal tidak dapat diubah.']);
L108: $path = 'cbt-question-media/' . $question->school_id . '/' . Str::uuid() . '.' . $encoded['extension'];
L122: function (Question $question, QuestionVersion $version) use ($actor, $encoded, $path, &$created) {
L128: $media->school_id = $question->school_id;
L153: public function show(User $actor, int $id, int $mediaId): StreamedResponse
L156: $media = QuestionMedia::query()->where('school_id', $question->school_id)
L166: abort_unless($allowed, 404);
L167: abort_unless(in_array($media->mime, ['image/png', 'image/jpeg'], true), 404);
L169: abort_unless($disk->exists($media->path), 404);
```

**Test kandidat:** `tests/Feature/RichQuestionMediaTest.php`

``` text
L196: public function test_rich_page_requires_saved_basic_content(): void
L206: public function test_markup_renders_format_lists_tables_and_formula_without_html_input(): void
L217: public function test_raw_html_and_external_urls_are_literal_not_executable(): void
L228: public function test_rich_prompt_persists_and_does_not_change_scoring(): void
L243: public function test_option_rich_content_preserves_option_keys_and_correct_answer(): void
L255: public function test_duplicate_option_projection_is_rejected(): void
L264: public function test_stale_rich_fingerprint_cannot_overwrite_new_content(): void
L275: public function test_basic_editor_preserves_unchanged_formats_and_removes_changed_fields(): void
L295: public function test_written_basic_editor_clears_changed_prompt_format_but_preserves_answers(): void
L306: public function test_all_six_types_support_rich_prompts_without_scoring_configuration_changes(): void
L319: public function test_invalid_document_structure_limits_and_fields_are_rejected(): void
L332: public function test_protected_fields_cannot_modify_scoring_or_publication(): void
L343: public function test_valid_image_is_reencoded_stored_privately_and_served_with_headers(): void
L360: public function test_svg_disguised_as_png_and_oversized_files_are_rejected(): void
```

**Route kandidat:**

``` text
L492: Route::get('/{question}/rich', [RichQuestionController::class, 'edit'])
L494: Route::patch('/{question}/rich', [RichQuestionController::class, 'update'])
L496: Route::post('/{question}/media', [RichQuestionController::class, 'storeMedia'])
L498: Route::get('/{question}/media/{media}', [RichQuestionController::class, 'showMedia'])
L500: Route::post('/{question}/stimuli', [RichQuestionController::class, 'storeStimulus'])
L502: Route::patch('/{question}/stimulus', [RichQuestionController::class, 'updateStimulus'])
L676: Route::get('/{question}/rich', [RichQuestionController::class, 'edit'])
L678: Route::patch('/{question}/rich', [RichQuestionController::class, 'update'])
L680: Route::post('/{question}/media', [RichQuestionController::class, 'storeMedia'])
L682: Route::get('/{question}/media/{media}', [RichQuestionController::class, 'showMedia'])
L684: Route::post('/{question}/stimuli', [RichQuestionController::class, 'storeStimulus'])
L686: Route::patch('/{question}/stimulus', [RichQuestionController::class, 'updateStimulus'])
```

**Migration kandidat:**
`2026_12_03_123744_create_question_rich_content_and_media.php`

``` text
L11: Schema::table('question_versions', function (Blueprint $table) {
L15: Schema::table('question_stimuli', function (Blueprint $table) {
L19: Schema::create('question_media', function (Blueprint $table) {
L25: $table->string('path', 255)->unique();
L32: $table->foreign(
L35: )->references(['school_id', 'subject_id', 'id'])
L38: $table->foreign(['school_id', 'created_by'], 'qm_creator_fk')
L39: ->references(['school_id', 'id'])
L46: Schema::dropIfExists('question_media');
L47: Schema::table('question_stimuli', function (Blueprint $table) {
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### G11 — Tabel dan rumus

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/RichQuestionController.php`

``` text
L16: public function __construct(
L24: private function prefix(Request $request): string
L26: return $request->user()->isAdmin() ? 'admin.questions' : 'teacher.questions';
L29: private function backToEditor(Request $request, int $id, string $message, string $field = 'prompt'): RedirectResponse
L31: return redirect()->route($this->prefix($request).'.rich.edit', [
L36: public function edit(Request $request, int $question): View
L38: $record = $this->bank->find($request->user(), $question);
L40: abort_unless($version !== null, 404);
L41: $routePrefix = $this->prefix($request);
L43: $field = $request->query('field', 'prompt');
L44: abort_unless(is_string($field) && array_key_exists($field, $fields), 404);
L63: foreach ($version->options()->get() as $option) {
L80: 'stimuli' => $this->rich->stimuli($request->user(), $record, $version)->orderBy('title')->orderBy('id')->get(),
L84: public function update(Request $request, int $question): RedirectResponse
L86: $this->rich->save($request->user(), $question, $request->all());
L87: return $this->backToEditor($request, $question, 'Format soal berhasil disimpan.', $request->input('field'));
L90: public function storeMedia(Request $request, int $question): RedirectResponse
L92: $data = $request->validate([
L96: $this->media->upload($request->user(), $question, (int) $data['version_id'], $data['image']);
L97: return $this->backToEditor($request, $question, 'Gambar berhasil diunggah. Pilih gambar untuk menyisipkannya.');
L100: public function showMedia(Request $request, int $question, int $media): StreamedResponse
L102: return $this->media->show($request->user(), $question, $media);
```

**Service/guard:** `app/Services/Questions/RichDocumentService.php`

``` text
L7: use Illuminate\Validation\ValidationException;
L12: private function invalid(string $message): never
L14: throw ValidationException::withMessages(['source' => $message]);
L17: private function escape(string $text): string
L23: private function inline(string $text): array
L48: public function parse(string $source): array
L145: return ['plain' => $text, 'blocks' => $blocks, 'media_ids' => array_values(array_unique($mediaIds))];
L148: public function literal(string $text): HtmlString
L153: public function render(string $source, Closure $mediaUrl): HtmlString
```

**Test kandidat:** `tests/Feature/RichQuestionMediaTest.php`

``` text
L196: public function test_rich_page_requires_saved_basic_content(): void
L206: public function test_markup_renders_format_lists_tables_and_formula_without_html_input(): void
L217: public function test_raw_html_and_external_urls_are_literal_not_executable(): void
L228: public function test_rich_prompt_persists_and_does_not_change_scoring(): void
L243: public function test_option_rich_content_preserves_option_keys_and_correct_answer(): void
L255: public function test_duplicate_option_projection_is_rejected(): void
L264: public function test_stale_rich_fingerprint_cannot_overwrite_new_content(): void
L275: public function test_basic_editor_preserves_unchanged_formats_and_removes_changed_fields(): void
L295: public function test_written_basic_editor_clears_changed_prompt_format_but_preserves_answers(): void
L306: public function test_all_six_types_support_rich_prompts_without_scoring_configuration_changes(): void
L319: public function test_invalid_document_structure_limits_and_fields_are_rejected(): void
L332: public function test_protected_fields_cannot_modify_scoring_or_publication(): void
L343: public function test_valid_image_is_reencoded_stored_privately_and_served_with_headers(): void
L360: public function test_svg_disguised_as_png_and_oversized_files_are_rejected(): void
```

**Route kandidat:**

``` text
L492: Route::get('/{question}/rich', [RichQuestionController::class, 'edit'])
L494: Route::patch('/{question}/rich', [RichQuestionController::class, 'update'])
L496: Route::post('/{question}/media', [RichQuestionController::class, 'storeMedia'])
L498: Route::get('/{question}/media/{media}', [RichQuestionController::class, 'showMedia'])
L500: Route::post('/{question}/stimuli', [RichQuestionController::class, 'storeStimulus'])
L502: Route::patch('/{question}/stimulus', [RichQuestionController::class, 'updateStimulus'])
L676: Route::get('/{question}/rich', [RichQuestionController::class, 'edit'])
L678: Route::patch('/{question}/rich', [RichQuestionController::class, 'update'])
L680: Route::post('/{question}/media', [RichQuestionController::class, 'storeMedia'])
L682: Route::get('/{question}/media/{media}', [RichQuestionController::class, 'showMedia'])
L684: Route::post('/{question}/stimuli', [RichQuestionController::class, 'storeStimulus'])
L686: Route::patch('/{question}/stimulus', [RichQuestionController::class, 'updateStimulus'])
```

**Migration kandidat:**
`2026_12_03_123744_create_question_rich_content_and_media.php`

``` text
L11: Schema::table('question_versions', function (Blueprint $table) {
L15: Schema::table('question_stimuli', function (Blueprint $table) {
L19: Schema::create('question_media', function (Blueprint $table) {
L25: $table->string('path', 255)->unique();
L32: $table->foreign(
L35: )->references(['school_id', 'subject_id', 'id'])
L38: $table->foreign(['school_id', 'created_by'], 'qm_creator_fk')
L39: ->references(['school_id', 'id'])
L46: Schema::dropIfExists('question_media');
L47: Schema::table('question_stimuli', function (Blueprint $table) {
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### G12 — Stimulus bersama

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/RichQuestionController.php`

``` text
L16: public function __construct(
L24: private function prefix(Request $request): string
L26: return $request->user()->isAdmin() ? 'admin.questions' : 'teacher.questions';
L29: private function backToEditor(Request $request, int $id, string $message, string $field = 'prompt'): RedirectResponse
L31: return redirect()->route($this->prefix($request).'.rich.edit', [
L36: public function edit(Request $request, int $question): View
L38: $record = $this->bank->find($request->user(), $question);
L40: abort_unless($version !== null, 404);
L41: $routePrefix = $this->prefix($request);
L43: $field = $request->query('field', 'prompt');
L44: abort_unless(is_string($field) && array_key_exists($field, $fields), 404);
L63: foreach ($version->options()->get() as $option) {
L80: 'stimuli' => $this->rich->stimuli($request->user(), $record, $version)->orderBy('title')->orderBy('id')->get(),
L84: public function update(Request $request, int $question): RedirectResponse
L86: $this->rich->save($request->user(), $question, $request->all());
L87: return $this->backToEditor($request, $question, 'Format soal berhasil disimpan.', $request->input('field'));
L90: public function storeMedia(Request $request, int $question): RedirectResponse
L92: $data = $request->validate([
L96: $this->media->upload($request->user(), $question, (int) $data['version_id'], $data['image']);
L97: return $this->backToEditor($request, $question, 'Gambar berhasil diunggah. Pilih gambar untuk menyisipkannya.');
L100: public function showMedia(Request $request, int $question, int $media): StreamedResponse
L102: return $this->media->show($request->user(), $question, $media);
```

**Service/guard:** `app/Services/Questions/RichQuestionService.php`

``` text
L12: use Illuminate\Validation\ValidationException;
L16: public function __construct(
L22: public static function fields(QuestionVersion $version): array
L31: private static function normalizeLines(string $text): string
L36: private function only(array $input, array $fields): void
L39: throw ValidationException::withMessages([$key => 'Field tidak dapat diubah.']);
L44: public static function prune(QuestionVersion $version): void
L63: public function ready(QuestionVersion $version): bool
L70: public function requireReady(QuestionVersion $version): void
L73: throw ValidationException::withMessages([
L79: public function source(QuestionVersion $version, string $field, string $plain): ?string
L86: public function fingerprint(QuestionVersion $version, string $field, string $plain): string
L93: private function verifyMedia(Question $question, array $ids): void
L97: ->where('school_id', $question->school_id)
L102: throw ValidationException::withMessages([
L108: public function save(User $actor, int $id, array $input): Question
L119: function (Question $question, QuestionVersion $version) use ($data) {
L124: throw ValidationException::withMessages(['field' => 'Bagian soal tidak tersedia.']);
L127: throw ValidationException::withMessages(['fingerprint' => 'Isi soal telah berubah. Muat ulang halaman sebelum menyimpan.']);
L135: throw ValidationException::withMessages(['source' => 'Isi pertanyaan maksimal 10000 karakter.']);
L146: throw ValidationException::withMessages(['source' => "Isi opsi maksimal $max karakter."]);
L154: throw ValidationException::withMessages(['source' => 'Isi opsi tidak boleh duplikat.']);
L169: public function stimuli(User $actor, Question $question, QuestionVersion $version): Builder
L172: ->where('school_id', $question->school_id)
L175: $query->where(function ($q) use ($actor, $version) {
L185: public function createStimulus(User $actor, int $id, array $input): Question
L194: function (Question $question, QuestionVersion $version) use ($actor, $data) {
L199: $stimulus->school_id = $question->school_id;
L212: public function attachStimulus(User $actor, int $id, array $input): Question
L220: function (Question $question, QuestionVersion $version) use ($actor, $data) {
L224: throw ValidationException::withMessages(['stimulus_id' => 'Stimulus tidak tersedia.']);
```

**Test kandidat:** `tests/Feature/RichQuestionMediaTest.php`

``` text
L196: public function test_rich_page_requires_saved_basic_content(): void
L206: public function test_markup_renders_format_lists_tables_and_formula_without_html_input(): void
L217: public function test_raw_html_and_external_urls_are_literal_not_executable(): void
L228: public function test_rich_prompt_persists_and_does_not_change_scoring(): void
L243: public function test_option_rich_content_preserves_option_keys_and_correct_answer(): void
L255: public function test_duplicate_option_projection_is_rejected(): void
L264: public function test_stale_rich_fingerprint_cannot_overwrite_new_content(): void
L275: public function test_basic_editor_preserves_unchanged_formats_and_removes_changed_fields(): void
L295: public function test_written_basic_editor_clears_changed_prompt_format_but_preserves_answers(): void
L306: public function test_all_six_types_support_rich_prompts_without_scoring_configuration_changes(): void
L319: public function test_invalid_document_structure_limits_and_fields_are_rejected(): void
L332: public function test_protected_fields_cannot_modify_scoring_or_publication(): void
L343: public function test_valid_image_is_reencoded_stored_privately_and_served_with_headers(): void
L360: public function test_svg_disguised_as_png_and_oversized_files_are_rejected(): void
```

**Route kandidat:**

``` text
L492: Route::get('/{question}/rich', [RichQuestionController::class, 'edit'])
L494: Route::patch('/{question}/rich', [RichQuestionController::class, 'update'])
L496: Route::post('/{question}/media', [RichQuestionController::class, 'storeMedia'])
L498: Route::get('/{question}/media/{media}', [RichQuestionController::class, 'showMedia'])
L500: Route::post('/{question}/stimuli', [RichQuestionController::class, 'storeStimulus'])
L502: Route::patch('/{question}/stimulus', [RichQuestionController::class, 'updateStimulus'])
L676: Route::get('/{question}/rich', [RichQuestionController::class, 'edit'])
L678: Route::patch('/{question}/rich', [RichQuestionController::class, 'update'])
L680: Route::post('/{question}/media', [RichQuestionController::class, 'storeMedia'])
L682: Route::get('/{question}/media/{media}', [RichQuestionController::class, 'showMedia'])
L684: Route::post('/{question}/stimuli', [RichQuestionController::class, 'storeStimulus'])
L686: Route::patch('/{question}/stimulus', [RichQuestionController::class, 'updateStimulus'])
```

**Migration kandidat:**
`2026_12_03_123744_create_question_rich_content_and_media.php`

``` text
L11: Schema::table('question_versions', function (Blueprint $table) {
L15: Schema::table('question_stimuli', function (Blueprint $table) {
L19: Schema::create('question_media', function (Blueprint $table) {
L25: $table->string('path', 255)->unique();
L32: $table->foreign(
L35: )->references(['school_id', 'subject_id', 'id'])
L38: $table->foreign(['school_id', 'created_by'], 'qm_creator_fk')
L39: ->references(['school_id', 'id'])
L46: Schema::dropIfExists('question_media');
L47: Schema::table('question_stimuli', function (Blueprint $table) {
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### G13 — Import Excel soal

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/QuestionImportController.php`

``` text
L15: private function prefix(User $actor): string { return $actor->isAdmin() ? 'admin.questions' : 'teacher.questions'; }
L17: public function index(Request $request, QuestionBankService $bank)
L19: $actor = $request->user();
L20: $subjects = $bank->availableSubjects($actor)->orderBy('name')->get();
L22: ->join('subjects as s', function ($join) { $join->on('s.id','=','i.subject_id')->on('s.school_id','=','i.school_id'); })
L23: ->join('users as u', function ($join) { $join->on('u.id','=','i.actor_id')->on('u.school_id','=','i.school_id'); })
L26: if ($actor->isTeacher()) {
L27: $history->where('i.actor_id',$actor->id)->whereIn('i.subject_id',$bank->availableSubjects($actor)->select('id'));
L30: 'subjects'=>$subjects,'history'=>$history->orderByDesc('i.id')->paginate(10), 'routePrefix'=>$this->prefix($actor),
L34: public function template(Request $request, string $format, QuestionBankService $bank, QuestionImportTemplate $templates)
L37: $bank->availableSubjects($request->user());
L38: abort_unless(in_array($format,['xlsx','docx'],true),404);
L39: $bytes = $format==='xlsx' ? $templates->xlsx() : $templates->docx();
L46: public function preview(Request $request, QuestionImportService $imports, QuestionBankService $bank)
L48: $actor=$request->user(); $prefix=$this->prefix($actor);
L50: $data=$request->validate(['subject_id'=>['required','integer','min:1'],
L52: $result=$imports->preview($actor,$request->session()->getId(),(int)$data['subject_id'],$data['file']);
L54: return redirect()->route($prefix.'.import.index')->withErrors($e->errors());
L56: $subject=$bank->availableSubjects($actor)->findOrFail($result['subjectId']);
L61: public function commit(Request $request, QuestionImportService $imports)
L63: $actor=$request->user(); $prefix=$this->prefix($actor);
L65: $data=$request->validate(['token'=>['required','uuid'],'subject_id'=>['missing'],'school_id'=>['missing'],
```

**Service/guard:** `app/Services/Questions/QuestionImportService.php`

``` text
L16: use Illuminate\Validation\ValidationException;
L21: public function __construct(
L31: private function invalid(string $field, string $message): never
L33: throw ValidationException::withMessages([$field=>$message]);
L36: private function subject(User $actor, int $subjectId): void
L43: private function cacheKey(string $token): string { return 'cbt:question-import:'.$token; }
L45: public function preview(User $actor, string $sessionId, int $subjectId, UploadedFile $file): array
L62: } catch (ValidationException $e) {
L76: 'school_id'=>(int)$actor->school_id, 'actor_id'=>(int)$actor->id,
L91: private function materializeSource(User $actor, Question $q, int $versionId, array $field, array &$paths): string
L95: $media = $this->compiler->withImage($image['bytes'], function ($file) use ($actor,$q,$versionId,&$paths) {
L97: function (string $path) use (&$paths) { $paths[] = $path; });
L104: private function persist(User $actor, int $subjectId, array $record, array &$stimuli, array &$paths): Question
L136: public function commit(User $actor, string $sessionId, string $token): int
L142: abort_unless(($payload['school_id']??null)===(int)$actor->school_id
L149: $count = DB::transaction(function () use ($actor,$payload,$token,&$paths) {
L150: $school = School::query()->lockForUpdate()->findOrFail($actor->school_id);
L153: abort_unless($fresh->role === $actor->role && $fresh->canAccessSchool(),403);
L165: 'school_id'=>$school->id, 'subject_id'=>$subjectId, 'actor_id'=>$fresh->id,
L170: 'school_id'=>$school->id,'subject_id'=>$subjectId,'question_import_id'=>$importId,'question_id'=>$id,
L175: foreach (array_unique($paths) as $path) {
```

**Test kandidat:** `tests/Feature/QuestionImportTest.php`

``` text
L207: public function test_both_portals_and_templates_are_available(): void
L220: public function test_excel_preview_all_six_types_without_writing_database(): void
L228: public function test_excel_commit_preserves_all_six_scoring_contracts(): void
L252: public function test_word_template_roundtrip_all_six_types(): void
L260: public function test_invalid_header_and_non_office_file_are_rejected(): void
L270: public function test_formula_and_numeric_excel_cells_are_rejected(): void
L297: public function test_external_relationship_and_xml_doctype_are_rejected(): void
L310: public function test_archive_entry_size_and_unsafe_paths_are_rejected(): void
L320: public function test_invalid_question_prevents_token_for_entire_file(): void
L330: public function test_wrong_question_type_protected_fields_and_duplicate_metadata_are_rejected(): void
L338: public function test_invalid_choice_count_and_duplicate_answers_use_existing_validation(): void
L349: public function test_invalid_mapped_target_and_short_answer_without_full_credit_are_rejected(): void
L365: public function test_import_question_limit_and_noncontiguous_blocks_are_rejected(): void
L376: public function test_rich_text_and_shared_stimulus_import_preserve_markup(): void
```

**Route kandidat:**

``` text
L505: Route::get('/import', [QuestionImportController::class, 'index'])->name('import.index');
L506: Route::get('/import/template/{format}', [QuestionImportController::class, 'template'])
L508: Route::post('/import/preview', [QuestionImportController::class, 'preview'])
L510: Route::post('/import/commit', [QuestionImportController::class, 'commit'])
L689: Route::get('/import', [QuestionImportController::class, 'index'])->name('import.index');
L690: Route::get('/import/template/{format}', [QuestionImportController::class, 'template'])
L692: Route::post('/import/preview', [QuestionImportController::class, 'preview'])
L694: Route::post('/import/commit', [QuestionImportController::class, 'commit'])
```

**Migration kandidat:**
`2026_12_03_132938_create_question_import_tables.php`

``` text
L10: Schema::create('question_imports', function (Blueprint $table) {
L12: $table->foreignId('school_id')->constrained('schools')->restrictOnDelete();
L15: $table->uuid('token')->unique();
L19: $table->foreign(['school_id','subject_id'],'qi_subject_fk')->references(['school_id','id'])->on('subjects')->restrictOnDelete();
L20: $table->foreign(['school_id','actor_id'],'qi_actor_fk')->references(['school_id','id'])->on('users')->restrictOnDelete();
L21: $table->unique(['school_id','subject_id','id'],'qi_school_subject_id_unique');
L22: $table->index(['school_id','actor_id','created_at'],'qi_school_actor_date_index');
L24: Schema::create('question_import_items', function (Blueprint $table) {
L29: $table->unsignedBigInteger('question_id')->unique();
L30: $table->foreign(['school_id','subject_id','question_import_id'],'qii_import_fk')->references(['school_id','subject_id','id'])->on('question_imports')->restrictOnDelete();
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### G14 — Import Word soal

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/QuestionImportController.php`

``` text
L15: private function prefix(User $actor): string { return $actor->isAdmin() ? 'admin.questions' : 'teacher.questions'; }
L17: public function index(Request $request, QuestionBankService $bank)
L19: $actor = $request->user();
L20: $subjects = $bank->availableSubjects($actor)->orderBy('name')->get();
L22: ->join('subjects as s', function ($join) { $join->on('s.id','=','i.subject_id')->on('s.school_id','=','i.school_id'); })
L23: ->join('users as u', function ($join) { $join->on('u.id','=','i.actor_id')->on('u.school_id','=','i.school_id'); })
L26: if ($actor->isTeacher()) {
L27: $history->where('i.actor_id',$actor->id)->whereIn('i.subject_id',$bank->availableSubjects($actor)->select('id'));
L30: 'subjects'=>$subjects,'history'=>$history->orderByDesc('i.id')->paginate(10), 'routePrefix'=>$this->prefix($actor),
L34: public function template(Request $request, string $format, QuestionBankService $bank, QuestionImportTemplate $templates)
L37: $bank->availableSubjects($request->user());
L38: abort_unless(in_array($format,['xlsx','docx'],true),404);
L39: $bytes = $format==='xlsx' ? $templates->xlsx() : $templates->docx();
L46: public function preview(Request $request, QuestionImportService $imports, QuestionBankService $bank)
L48: $actor=$request->user(); $prefix=$this->prefix($actor);
L50: $data=$request->validate(['subject_id'=>['required','integer','min:1'],
L52: $result=$imports->preview($actor,$request->session()->getId(),(int)$data['subject_id'],$data['file']);
L54: return redirect()->route($prefix.'.import.index')->withErrors($e->errors());
L56: $subject=$bank->availableSubjects($actor)->findOrFail($result['subjectId']);
L61: public function commit(Request $request, QuestionImportService $imports)
L63: $actor=$request->user(); $prefix=$this->prefix($actor);
L65: $data=$request->validate(['token'=>['required','uuid'],'subject_id'=>['missing'],'school_id'=>['missing'],
```

**Service/guard:** `app/Services/Questions/QuestionImportDocument.php`

``` text
L10: use Illuminate\Validation\ValidationException;
L32: private function invalid(string $message): never
L34: throw ValidationException::withMessages(['file' => $message]);
L37: private function nodes(DOMNode $node, string $query): array
L49: private function bytes(string $name): string
L59: private function xml(string $name): DOMDocument
L78: private function inspect(): void
L113: private function relationships(string $part): array
L126: private function target(string $part, array $rels, string $id, string $type, string $prefix): string
L148: private function image(string $part, array $rels, DOMElement $blip, string $prefix): string
L160: private function text(DOMNode $node, string $path): string
L165: private function xlsx(): array
L237: private function docx(): array
L278: public function read(UploadedFile $file): array
```

**Test kandidat:** `tests/Feature/QuestionImportTest.php`

``` text
L207: public function test_both_portals_and_templates_are_available(): void
L220: public function test_excel_preview_all_six_types_without_writing_database(): void
L228: public function test_excel_commit_preserves_all_six_scoring_contracts(): void
L252: public function test_word_template_roundtrip_all_six_types(): void
L260: public function test_invalid_header_and_non_office_file_are_rejected(): void
L270: public function test_formula_and_numeric_excel_cells_are_rejected(): void
L297: public function test_external_relationship_and_xml_doctype_are_rejected(): void
L310: public function test_archive_entry_size_and_unsafe_paths_are_rejected(): void
L320: public function test_invalid_question_prevents_token_for_entire_file(): void
L330: public function test_wrong_question_type_protected_fields_and_duplicate_metadata_are_rejected(): void
L338: public function test_invalid_choice_count_and_duplicate_answers_use_existing_validation(): void
L349: public function test_invalid_mapped_target_and_short_answer_without_full_credit_are_rejected(): void
L365: public function test_import_question_limit_and_noncontiguous_blocks_are_rejected(): void
L376: public function test_rich_text_and_shared_stimulus_import_preserve_markup(): void
```

**Route kandidat:**

``` text
L505: Route::get('/import', [QuestionImportController::class, 'index'])->name('import.index');
L506: Route::get('/import/template/{format}', [QuestionImportController::class, 'template'])
L508: Route::post('/import/preview', [QuestionImportController::class, 'preview'])
L510: Route::post('/import/commit', [QuestionImportController::class, 'commit'])
L689: Route::get('/import', [QuestionImportController::class, 'index'])->name('import.index');
L690: Route::get('/import/template/{format}', [QuestionImportController::class, 'template'])
L692: Route::post('/import/preview', [QuestionImportController::class, 'preview'])
L694: Route::post('/import/commit', [QuestionImportController::class, 'commit'])
```

**Migration kandidat:**
`2026_12_03_132938_create_question_import_tables.php`

``` text
L10: Schema::create('question_imports', function (Blueprint $table) {
L12: $table->foreignId('school_id')->constrained('schools')->restrictOnDelete();
L15: $table->uuid('token')->unique();
L19: $table->foreign(['school_id','subject_id'],'qi_subject_fk')->references(['school_id','id'])->on('subjects')->restrictOnDelete();
L20: $table->foreign(['school_id','actor_id'],'qi_actor_fk')->references(['school_id','id'])->on('users')->restrictOnDelete();
L21: $table->unique(['school_id','subject_id','id'],'qi_school_subject_id_unique');
L22: $table->index(['school_id','actor_id','created_at'],'qi_school_actor_date_index');
L24: Schema::create('question_import_items', function (Blueprint $table) {
L29: $table->unsignedBigInteger('question_id')->unique();
L30: $table->foreign(['school_id','subject_id','question_import_id'],'qii_import_fk')->references(['school_id','subject_id','id'])->on('question_imports')->restrictOnDelete();
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### G15 — Proteksi versi terpakai

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/QuestionLifecycleController.php`

``` text
L19: public function __construct(private readonly QuestionBankService $bank,
L24: private function prefix(Request $request): string
L25: { return $request->user()->isAdmin() ? 'admin.questions' : 'teacher.questions'; }
L27: public function publish(Request $request, int $question): RedirectResponse
L29: $data = $request->validate(['version_id'=>['required','integer','min:1'],
L31: $this->publication->publish($request->user(),$question,(int)$data['version_id'],$data[DraftRevision::FIELD]);
L32: return redirect()->route($this->prefix($request).'.edit',$question)->with('success','Soal berhasil dipublikasikan.');
L35: public function revise(Request $request, int $question): RedirectResponse
L37: $data = $request->validate([DraftRevision::FIELD=>['required','string','max:40']]);
L38: $this->bank->revisePublished($request->user(),$question,$data[DraftRevision::FIELD]);
L39: return redirect()->route($this->prefix($request).'.edit',$question)->with('success','Draft revisi berhasil dibuat.');
L42: public function index(Request $request, int $question): View
L44: $q=$this->bank->find($request->user(),$question);
L46: 'versions'=>$q->versions()->orderByDesc('version_number')->paginate(10),
L47: 'routePrefix'=>$this->prefix($request)]);
L50: public function show(Request $request, int $question, int $version): View
L52: $q=$this->bank->find($request->user(),$question);
L53: $v=$q->versions()->findOrFail($version);
L54: $prefix=$this->prefix($request);
L68: public function media(Request $request, int $question, int $version, int $media): StreamedResponse
L70: $q=$this->bank->find($request->user(),$question);
L71: $v=$q->versions()->findOrFail($version);
```

**Service/guard:**
`app/Services/Questions/QuestionPublicationService.php`

``` text
L12: use Illuminate\Validation\ValidationException;
L17: public function __construct(
L26: private function invalid(string $message): never
L28: throw ValidationException::withMessages(['question' => $message]);
L31: private function media(Question $q, array $ids, bool $own): void
L34: $file = QuestionMedia::query()->where('school_id', $q->school_id)
L46: public function validate(Question $q, QuestionVersion $v, bool $historical = false): void
L50: || (int) $v->question_id !== (int) $q->id || (int) $v->school_id !== (int) $q->school_id
L137: !$stimulus || (int) $stimulus->school_id !== (int) $q->school_id
L152: public function publish(User $actor, int $id, int $versionId, string $expected): Question
L158: function (Question $q, QuestionVersion $v) use ($expected) {
```

**Test kandidat:** `tests/Feature/QuestionBankIntegrationTest.php`

``` text
L188: public function test_both_portals_have_lifecycle_routes_and_token_forms(): void
L203: public function test_all_six_types_can_be_published_without_changing_scoring(): void
L219: public function test_incomplete_draft_cannot_be_published(): void
L229: public function test_corrupted_scoring_configuration_cannot_be_published(): void
L240: public function test_corrupted_option_group_cannot_be_published(): void
L249: public function test_publication_rejects_inconsistent_rich_content(): void
L259: public function test_missing_referenced_image_blocks_publication(): void
L270: public function test_published_versions_are_read_only_for_all_existing_editor_actions(): void
L293: public function test_repeated_publication_does_not_mutate_original_snapshot(): void
L302: public function test_revision_copies_options_scoring_rich_and_stimulus_without_copying_files(): void
L323: public function test_new_draft_does_not_replace_published_version_and_second_publication_is_preserved(): void
L340: public function test_cannot_create_revision_when_latest_is_draft(): void
L349: public function test_stale_revision_creation_token_cannot_create_duplicate_draft(): void
L359: public function test_missing_token_is_rejected_on_all_existing_mutation_routes(): void
```

**Route kandidat:**

``` text
L513: Route::post('/{question}/publish', [QuestionLifecycleController::class, 'publish'])->whereNumber('question')->name('publish');
L514: Route::post('/{question}/revise', [QuestionLifecycleController::class, 'revise'])->whereNumber('question')->name('revise');
L515: Route::get('/{question}/versions', [QuestionLifecycleController::class, 'index'])->whereNumber('question')->name('versions.index');
L516: Route::get('/{question}/versions/{version}', [QuestionLifecycleController::class, 'show'])->whereNumber('question')->whereNumber('version')->name('versions.show');
L517: Route::get('/{question}/versions/{version}/media/{media}', [QuestionLifecycleController::class, 'media'])->whereNumber('question')->whereNumber('version')->whereNumber('media')->name('versions.media');
L697: Route::post('/{question}/publish', [QuestionLifecycleController::class, 'publish'])->whereNumber('question')->name('publish');
L698: Route::post('/{question}/revise', [QuestionLifecycleController::class, 'revise'])->whereNumber('question')->name('revise');
L699: Route::get('/{question}/versions', [QuestionLifecycleController::class, 'index'])->whereNumber('question')->name('versions.index');
L700: Route::get('/{question}/versions/{version}', [QuestionLifecycleController::class, 'show'])->whereNumber('question')->whereNumber('version')->name('versions.show');
L701: Route::get('/{question}/versions/{version}/media/{media}', [QuestionLifecycleController::class, 'media'])->whereNumber('question')->whereNumber('version')->whereNumber('media')->name('versions.media');
```

**Migration kandidat:**
`2026_12_03_071323_create_question_bank_tables.php`

``` text
L17: Schema::create('questions', function (Blueprint $table) {
L20: $table->foreignId('school_id')
L38: $table->foreign(
L41: )->references(['school_id', 'id'])
L45: $table->foreign(
L48: )->references(['school_id', 'id'])
L52: $table->unique(
L54: 'qb_school_subject_identity_unique'
L57: $table->index(
L62: $table->index(
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### G16 — Monitoring sesi ditugaskan

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/Staff/ExamMonitoringController.php`

``` text
L11: private function prefix(Request $r): string
L12: { return $r->user()->isAdmin()?'admin.exam-monitoring.':'teacher.exam-monitoring.'; }
L14: private function snapshot(Request $r,int $session,ExamMonitoringService $service): array
L16: $data=$r->validate(['page'=>['sometimes','integer','min:1','max:1000']]);
L17: $out=$service->snapshot($r->user(),$session,(int)($data['page']??1));
L18: foreach($out['rows'] as &$row) $row['detail_url']=route($this->prefix($r).'participant',[$session,$row['student_id']]);
L23: public function index(Request $r,ExamMonitoringService $service): View
L24: { return view('staff.exam-monitoring.index',$service->listing($r->user())+['prefix'=>$this->prefix($r)]); }
L26: public function show(Request $r,int $session,ExamMonitoringService $service): View
L27: { return view('staff.exam-monitoring.show',['snapshot'=>$this->snapshot($r,$session,$service),'prefix'=>$this->prefix($r),'labels'=>ExamMonitoringService::LABELS]); }
L29: public function poll(Request $r,int $session,ExamMonitoringService $service): JsonResponse
L30: { return response()->json($this->snapshot($r,$session,$service))->header('Cache-Control','private, no-store, max-age=0'); }
L32: public function participant(Request $r,int $session,int $student,ExamMonitoringService $service): View
L34: return view('staff.exam-monitoring.participant',$service->participant($r->user(),$session,$student)+[
L35: 'prefix'=>$this->prefix($r),'securityPrefix'=>$r->user()->isAdmin()?'admin.exam-security.':'teacher.exam-security.']);
```

**Service/guard:** `app/Services/Exams/ExamMonitoringService.php`

``` text
L19: private function visible(User $actor): Builder
L21: abort_unless(($actor->isAdmin() || $actor->isTeacher()) && $actor->canAccessSchool(),403);
L22: abort_unless(config('app.timezone')==='UTC' && date_default_timezone_get()==='UTC',503);
L23: $q=ExamSession::query()->where('school_id',$actor->school_id)->where('status','scheduled');
L25: $q->whereHas('supervisors',fn($u)=>$u->where('users.id',$actor->id)->where('users.school_id',$actor->school_id));
L30: public function listing(User $actor): array
L32: $sessions=$this->visible($actor)->select(['id','school_id','name','code','timezone','starts_at','ends_at'])
L37: private function session(User $actor,int $id): ExamSession
L38: { return $this->visible($actor)->select('id','school_id','name','code','timezone','starts_at','ends_at','status')->findOrFail($id); }
L40: private function iso($date): ?string
L43: private function latest(array $values): ?string
L50: private function stats(string $table,ExamSession $s,bool $main)
L52: $q=DB::table($table)->where('school_id',$s->school_id)
L53: ->whereIn('exam_attempt_id',ExamAttempt::query()->select('id')->where('school_id',$s->school_id)->where('exam_session_id',$s->id))
L59: private function collect(ExamSession $s): array
L62: $plan=$s->exams()->where('school_id',$s->school_id)->with(['examVersion'=>fn($q)=>$q->select('id','school_id','title')->withCount(['practiceAssignments','questionAssignments'])])->get();
L63: $roster=$s->participants()->where('school_id',$s->school_id)->with(['student'=>fn($q)=>$q->select('id','school_id','name','nisn','is_active'),
L64: 'schoolClass'=>fn($q)=>$q->select('id','school_id','grade','name')])->orderBy('student_id')->get();
L65: $grants=ExamSessionAdmission::query()->where('school_id',$s->school_id)->where('exam_session_id',$s->id)
L67: $attempts=ExamAttempt::query()->where('school_id',$s->school_id)->where('exam_session_id',$s->id)
L71: $j->on('h.exam_attempt_id','=','a.id')->on('h.school_id','=','a.school_id');
L73: $j->on('g.school_id','=','a.school_id')->on('g.exam_session_id','=','a.exam_session_id')->on('g.student_id','=','a.student_id');
L74: })->where('a.school_id',$s->school_id)->where('a.exam_session_id',$s->id)->whereColumn('h.binding_hash','g.browser_hash')
L78: $events=DB::table('exam_security_events')->where('school_id',$s->school_id)
L79: ->whereIn('exam_attempt_id',ExamAttempt::query()->select('id')->where('school_id',$s->school_id)->where('exam_session_id',$s->id))
L81: $recoveries=DB::table('exam_admission_recoveries')->where('school_id',$s->school_id)
L82: ->whereIn('exam_session_admission_id',ExamSessionAdmission::query()->select('id')->where('school_id',$s->school_id)->where('exam_session_id',$s->id))
L97: $invalid=$invalid || !$v || (int)$v->school_id!==(int)$s->school_id || ($a && (!$grant || $a->planned_revision!==$planned->planned_revision))
L136: public function snapshot(User $actor,int $session,int $page=1): array
L150: public function participant(User $actor,int $session,int $student): array
L153: abort_unless($s->participants()->where('school_id',$s->school_id)->where('student_id',$student)->exists(),404);
L155: abort_unless($row,404);
L157: $events=ExamSecurityEvent::query()->where('school_id',$s->school_id)->whereIn('exam_attempt_id',$ids)
L159: $grant=ExamSessionAdmission::query()->where('school_id',$s->school_id)->where('exam_session_id',$s->id)->where('student_id',$student)->first(['id','admitted_at']);
L160: $recovery=$grant?ExamAdmissionRecovery::query()->where('school_id',$s->school_id)->where('exam_session_admission_id',$grant->id)->latest('id')->limit(15)->get(['status','created_at','decided_at','expires_at']):collect();
```

**Test kandidat:** `tests/Feature/ExamMonitoringTest.php`

``` text
L308: public function test_admin_lists_scheduled_sessions_not_drafts(): void
L315: public function test_assigned_teacher_can_list_view_poll_and_view_detail(): void
L323: public function test_unassigned_teacher_cannot_access_any_session_endpoint(): void
L331: public function test_student_cannot_open_staff_monitoring_routes(): void
L340: public function test_foreign_school_staff_cannot_list_or_access_session(): void
L349: public function test_non_roster_student_cannot_be_accessed_by_detail_id(): void
L354: public function test_roster_includes_students_without_grant_or_attempt(): void
L361: public function test_admission_without_preparation_is_not_started_with_admitted_flag(): void
L367: public function test_prepared_attempt_has_no_running_countdown(): void
L372: public function test_practice_counts_saved_practice_answers_only(): void
L381: public function test_completed_practice_is_not_completed_exam(): void
L387: public function test_main_counts_answers_flags_and_remaining_time(): void
L394: public function test_due_main_is_not_complete_until_worker_commits(): void
L400: public function test_blocked_state_and_security_counter_visible(): void
```

**Route kandidat:**

``` text
L171: Route::get('/', [ExamMonitoringController::class, 'index'])->name('index');
L172: Route::get('/{session}/data', [ExamMonitoringController::class, 'poll'])->whereNumber('session')->middleware('throttle:60,1')->name('poll');
L173: Route::get('/{session}/peserta/{student}', [ExamMonitoringController::class, 'participant'])->whereNumber(['session', 'student'])->name('participant');
L174: Route::get('/{session}', [ExamMonitoringController::class, 'show'])->whereNumber('session')->name('show');
L606: Route::get('/', [ExamMonitoringController::class, 'index'])->name('index');
L607: Route::get('/{session}/data', [ExamMonitoringController::class, 'poll'])->whereNumber('session')->middleware('throttle:60,1')->name('poll');
L608: Route::get('/{session}/peserta/{student}', [ExamMonitoringController::class, 'participant'])->whereNumber(['session', 'student'])->name('participant');
L609: Route::get('/{session}', [ExamMonitoringController::class, 'show'])->whereNumber('session')->name('show');
```

**Migration kandidat:**
`2026_12_04_051224_create_exam_session_admissions_table.php`,
`2026_12_03_185159_create_exam_session_tables.php`

``` text
L10: Schema::create('exam_session_admissions', function (Blueprint $table) {
L18: $table->unique(['exam_session_id', 'student_id'], 'esa_student_unique');
L19: $table->unique(['school_id', 'id'], 'esa_school_id_unique');
L20: $table->index(['school_id', 'student_id'], 'esa_student_idx');
L21: $table->foreign(['school_id', 'exam_session_id'], 'esa_session_fk')
L22: ->references(['school_id', 'id'])->on('exam_sessions')->restrictOnDelete();
L23: $table->foreign(['school_id', 'student_id'], 'esa_user_fk')
L24: ->references(['school_id', 'id'])->on('users')->restrictOnDelete();
L25: $table->foreign(['exam_session_id', 'student_id'], 'esa_participant_fk')
L26: ->references(['exam_session_id', 'student_id'])->on('exam_session_participants')->restrictOnDelete();
```

``` text
L10: Schema::create('exam_sessions', function (Blueprint $table) {
L12: $table->foreignId('school_id')->constrained()->restrictOnDelete();
L28: $table->unique(['school_id','id'], 'es_school_id_unique');
L29: $table->unique(['school_id','exam_period_id','code'], 'es_period_code_unique');
L30: $table->index(['school_id','status','starts_at','ends_at'], 'es_window_idx');
L31: $table->foreign(['school_id','exam_period_id'], 'es_period_fk')->references(['school_id','id'])->on('exam_periods')->restrictOnDelete();
L32: $table->foreign(['school_id','created_by'], 'es_creator_fk')->references(['school_id','id'])->on('users')->restrictOnDelete();
L34: Schema::create('exam_session_exams', function (Blueprint $table) {
L43: $table->unique(['exam_session_id','position'], 'ese_position_unique');
L44: $table->unique(['exam_session_id','exam_version_id'], 'ese_version_unique');
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### G17 — Pelanggaran dan recovery sesuai wewenang

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/Staff/ExamRecoveryController.php`

``` text
L12: private function prefix(Request $request): string
L13: { return $request->user()->isAdmin()?'admin.exam-recoveries.':'teacher.exam-recoveries.'; }
L14: public function index(Request $request,ExamRecoveryService $recovery): View
L16: return view('staff.exam-recoveries.index',['records'=>$recovery->listing($request->user()),'prefix'=>$this->prefix($request)]);
L18: public function approve(Request $request,int $recovery,ExamRecoveryService $service): RedirectResponse
L20: $service->decide($request->user(),$recovery,$request->all(),true);
L21: return redirect()->route($this->prefix($request).'index')->with('success','Akses browser berhasil dipindahkan.');
L23: public function reject(Request $request,int $recovery,ExamRecoveryService $service): RedirectResponse
L25: $service->decide($request->user(),$recovery,$request->all(),false);
L26: return redirect()->route($this->prefix($request).'index')->with('success','Permintaan pemulihan ditolak.');
```

**Service/guard:** `app/Services/Exams/ExamRecoveryService.php`

``` text
L10: use Illuminate\Validation\ValidationException;
L14: public function __construct(private readonly ExamAdmissionService $admission,
L17: private function reason(array $input,bool $staff=false): string
L21: throw ValidationException::withMessages(['request'=>'Data permintaan tidak valid.']);
L27: if ($reason==='') throw ValidationException::withMessages(['reason'=>'Alasan wajib diisi.']);
L31: private function assertRecoverable(User $student,ExamSession $session,int $minutes): void
L38: private function queue(ExamSessionAdmission $grant): Builder
L40: return ExamAdmissionRecovery::query()->where('school_id',$grant->school_id)
L44: public function request(User $student,int $id,string $browser,?string $agent,array $input): ExamAdmissionRecovery
L55: throw ValidationException::withMessages(['reason'=>'Terlalu banyak permintaan aktif. Hubungi pengawas.']);
L58: $r->school_id=$grant->school_id;
L72: public function studentHistory(User $student,int $id,string $browser,?string $agent): array
L83: private function staff(User $actor): void
L85: abort_unless(($actor->isAdmin() || $actor->isTeacher()) && $actor->canAccessSchool(),403);
L86: abort_unless(config('app.timezone')==='UTC' && date_default_timezone_get()==='UTC',503);
L89: private function visible(User $actor): Builder
L92: return ExamAdmissionRecovery::query()->where('school_id',$actor->school_id)
L94: $q->where('school_id',$actor->school_id);
L96: ->where('users.school_id',$actor->school_id));
L99: private function mutate(User $actor,Closure $callback): mixed
L102: return DB::transaction(function() use ($actor,$callback) {
L103: $school=School::query()->lockForUpdate()->findOrFail($actor->school_id);
L110: public function listing(User $actor): LengthAwarePaginator
L117: public function decide(User $actor,int $id,array $input,bool $approve): ExamAdmissionRecovery
L121: $r=$this->visible($actor)->lockForUpdate()->findOrFail($id);
L122: abort_unless($r->effectiveStatus()==='pending',409,'Permintaan tidak lagi aktif.');
L123: $grant=ExamSessionAdmission::query()->where('school_id',$actor->school_id)
L124: ->lockForUpdate()->findOrFail($r->exam_session_admission_id);
L125: abort_unless(hash_equals($grant->browser_hash,$r->from_browser_hash)
L127: $session=ExamSession::query()->where('school_id',$actor->school_id)->lockForUpdate()->findOrFail($grant->exam_session_id);
L128: abort_unless($session->status==='scheduled' && now('UTC') >= $session->starts_at && now('UTC') < $session->ends_at,409,
```

**Test kandidat:** `tests/Feature/ExamSupervisorActionsTest.php`

``` text
L318: public function test_heartbeat_requires_prepared_active_attempt(): void
L320: public function test_practice_heartbeat_does_not_change_revision(): void
L322: public function test_main_heartbeat_safe_metadata(): void
L324: public function test_heartbeat_repeated_updates_single_row(): void
L326: public function test_heartbeat_rejects_forged_identity_and_timestamp(): void
L328: public function test_heartbeat_other_browser_denied(): void
L330: public function test_heartbeat_expired_denied(): void
L332: public function test_monitoring_signal_unobserved_recent_stale(): void
L334: public function test_recovery_drops_old_binding_signal(): void
L336: public function test_manual_block_does_not_count_as_violation(): void
L338: public function test_manual_block_preserves_answers_and_denies_write(): void
L340: public function test_heartbeat_allowed_while_manually_blocked(): void
L342: public function test_existing_unblock_works_after_manual_block(): void
L344: public function test_unassigned_teacher_cannot_block_or_extend(): void
```

**Route kandidat:**

``` text
L155: Route::get('/', [ExamRecoveryController::class, 'index'])->name('index');
L156: Route::post('/{recovery}/approve', [ExamRecoveryController::class, 'approve'])
L158: Route::post('/{recovery}/reject', [ExamRecoveryController::class, 'reject'])
L590: Route::get('/', [ExamRecoveryController::class, 'index'])->name('index');
L591: Route::post('/{recovery}/approve', [ExamRecoveryController::class, 'approve'])
L593: Route::post('/{recovery}/reject', [ExamRecoveryController::class, 'reject'])
```

**Migration kandidat:**
`2026_12_04_051224_create_exam_session_admissions_table.php`,
`2026_12_03_185159_create_exam_session_tables.php`

``` text
L10: Schema::create('exam_session_admissions', function (Blueprint $table) {
L18: $table->unique(['exam_session_id', 'student_id'], 'esa_student_unique');
L19: $table->unique(['school_id', 'id'], 'esa_school_id_unique');
L20: $table->index(['school_id', 'student_id'], 'esa_student_idx');
L21: $table->foreign(['school_id', 'exam_session_id'], 'esa_session_fk')
L22: ->references(['school_id', 'id'])->on('exam_sessions')->restrictOnDelete();
L23: $table->foreign(['school_id', 'student_id'], 'esa_user_fk')
L24: ->references(['school_id', 'id'])->on('users')->restrictOnDelete();
L25: $table->foreign(['exam_session_id', 'student_id'], 'esa_participant_fk')
L26: ->references(['exam_session_id', 'student_id'])->on('exam_session_participants')->restrictOnDelete();
```

``` text
L10: Schema::create('exam_sessions', function (Blueprint $table) {
L12: $table->foreignId('school_id')->constrained()->restrictOnDelete();
L28: $table->unique(['school_id','id'], 'es_school_id_unique');
L29: $table->unique(['school_id','exam_period_id','code'], 'es_period_code_unique');
L30: $table->index(['school_id','status','starts_at','ends_at'], 'es_window_idx');
L31: $table->foreign(['school_id','exam_period_id'], 'es_period_fk')->references(['school_id','id'])->on('exam_periods')->restrictOnDelete();
L32: $table->foreign(['school_id','created_by'], 'es_creator_fk')->references(['school_id','id'])->on('users')->restrictOnDelete();
L34: Schema::create('exam_session_exams', function (Blueprint $table) {
L43: $table->unique(['exam_session_id','position'], 'ese_position_unique');
L44: $table->unique(['exam_session_id','exam_version_id'], 'ese_version_unique');
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### G18 — Koreksi jawaban tertulis

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/Staff/EssayGradingController.php`

``` text
L17: private function prefix(Request $request): string
L19: return $request->user()->isAdmin() ? 'admin.essay-grading.' : 'teacher.essay-grading.';
L22: public function index(Request $request, EssayGradingAccess $access): View
L24: $filters = $request->validate([
L30: return view('staff.essay-grading.index', $access->listing($request->user(), $filters) + ['prefix' => $this->prefix($request)]);
L33: public function show(Request $request, int $attempt, EssayGradingService $grading): View
L35: $prefix = $this->prefix($request);
L36: return view('staff.essay-grading.show', $grading->show($request->user(), $attempt, $prefix) + compact('prefix'));
L39: public function media(Request $request, int $attempt, int $version, int $media, EssayGradingService $grading): StreamedResponse
L41: return $grading->media($request->user(), $attempt, $version, $media);
L44: public function store(Request $request, int $attempt, int $version, EssayGradingAccess $access, EssayGradingService $grading): RedirectResponse
L47: $access->record($request->user(), $attempt);
L48: $data = $request->validate([
L57: $grading->grade($request->user(), $attempt, $version, $data);
L58: return redirect()->route($this->prefix($request).'show', $attempt)->with('success', 'Koreksi berhasil disimpan.');
```

**Service/guard:** `app/Services/Exams/EssayGradingAccess.php`

``` text
L15: public function actor(User $actor): User
L17: abort_unless(config('app.timezone') === 'UTC' && date_default_timezone_get() === 'UTC', 503);
L18: $fresh = User::query()->where('school_id', $actor->school_id)->find($actor->id);
L19: abort_unless($fresh && ($fresh->isAdmin() || $fresh->isTeacher()) && $fresh->canAccessSchool(), 403);
L23: private function essays(?string $status = null): Builder
L26: ->join('question_versions as qv', function ($j) {
L27: $j->on('qv.id', '=', 'eq.question_version_id')->on('qv.school_id', '=', 'eq.school_id');
L29: ->join('questions as q', function ($j) {
L30: $j->on('q.id', '=', 'qv.question_id')->on('q.school_id', '=', 'qv.school_id');
L32: ->whereColumn('eq.school_id', 'a.school_id')
L41: private function visible(User $actor): Builder
L44: ->join('exam_sessions as s', function ($j) {
L45: $j->on('s.id', '=', 'a.exam_session_id')->on('s.school_id', '=', 'a.school_id');
L47: ->join('exam_versions as v', function ($j) {
L48: $j->on('v.id', '=', 'a.exam_version_id')->on('v.school_id', '=', 'a.school_id');
L50: ->join('exam_packages as p', function ($j) {
L51: $j->on('p.id', '=', 'v.exam_package_id')->on('p.school_id', '=', 'v.school_id');
L53: ->join('exam_periods as ep', function ($j) {
L54: $j->on('ep.id', '=', 'p.exam_period_id')->on('ep.school_id', '=', 'p.school_id');
L56: ->join('exam_session_participants as r', function ($j) {
L57: $j->on('r.exam_session_id', '=', 's.id')->on('r.school_id', '=', 's.school_id')
L60: ->join('users as u', function ($j) {
L61: $j->on('u.id', '=', 'a.student_id')->on('u.school_id', '=', 'a.school_id');
L63: ->join('school_classes as c', function ($j) {
L64: $j->on('c.id', '=', 'r.school_class_id')->on('c.school_id', '=', 'r.school_id');
L66: ->where('a.school_id', $actor->school_id)
L79: ->whereExists(function (Builder $q) {
L81: ->whereColumn('se.school_id', 'a.school_id')
L89: $query->whereExists(function (Builder $q) use ($actor) {
L92: ->whereColumn('ta.school_id', 'a.school_id')
L102: private function projection(Builder $query): Builder
L112: public function listing(User $actor, array $filters): array
L126: $query->where(function (Builder $q) use ($search) {
L131: $query->whereExists($this->essays()->where(function (Builder $q) {
L135: $query->whereNotExists($this->essays()->where(function (Builder $q) {
```

**Test kandidat:** `tests/Support/EssayGradingCases.php`

``` text
L66: public function test_essay_grading_admin_list_and_detail_show_pinned_rubric(): void
L77: public function test_essay_grading_initial_credit_preserves_answer_and_attempt(): void
L97: public function test_essay_grading_regrade_appends_history(): void
L111: public function test_essay_grading_rejects_stale_revision(): void
L121: public function test_essay_grading_regrade_requires_reason_and_changed_points(): void
L131: public function test_essay_grading_rejects_invalid_points_and_keys(): void
L146: public function test_essay_grading_empty_answer_can_only_receive_zero(): void
L156: public function test_essay_grading_teacher_assignment_allows_read_and_write(): void
L166: public function test_essay_grading_supervisor_without_assignment_cannot_access(): void
L175: public function test_essay_grading_revoked_assignment_denies_stale_form(): void
L185: public function test_essay_grading_assignment_to_other_class_is_not_enough(): void
L195: public function test_essay_grading_school_isolation_at_service_boundary(): void
L203: public function test_essay_grading_student_cannot_access_staff_routes(): void
L212: public function test_essay_grading_closed_session_required(): void
```

**Route kandidat:**

``` text
L178: Route::get('/', [EssayGradingController::class, 'index'])->name('index');
L179: Route::get('/{attempt}', [EssayGradingController::class, 'show'])->whereNumber('attempt')->name('show');
L180: Route::get('/{attempt}/soal/{version}/media/{media}', [EssayGradingController::class, 'media'])
L182: Route::post('/{attempt}/soal/{version}', [EssayGradingController::class, 'store'])
L613: Route::get('/', [EssayGradingController::class, 'index'])->name('index');
L614: Route::get('/{attempt}', [EssayGradingController::class, 'show'])->whereNumber('attempt')->name('show');
L615: Route::get('/{attempt}/soal/{version}/media/{media}', [EssayGradingController::class, 'media'])
L617: Route::post('/{attempt}/soal/{version}', [EssayGradingController::class, 'store'])
```

**Migration kandidat:**
`2026_12_06_131517_create_exam_essay_grades_table.php`

``` text
L11: Schema::create('exam_essay_grades', function (Blueprint $table) {
L23: $table->unique(['exam_attempt_id', 'question_version_id', 'revision'], 'eeg_revision_unique');
L24: $table->index(['school_id', 'exam_attempt_id', 'question_version_id'], 'eeg_school_attempt_idx');
L25: $table->foreign(['school_id', 'exam_attempt_id'], 'eeg_attempt_fk')
L26: ->references(['school_id', 'id'])->on('exam_attempts')->restrictOnDelete();
L27: $table->foreign(['exam_attempt_id', 'question_version_id'], 'eeg_snapshot_fk')
L28: ->references(['exam_attempt_id', 'question_version_id'])->on('exam_attempt_questions')->restrictOnDelete();
L29: $table->foreign(['school_id', 'question_version_id'], 'eeg_version_fk')
L30: ->references(['school_id', 'id'])->on('question_versions')->restrictOnDelete();
L31: $table->foreign(['school_id', 'actor_id'], 'eeg_actor_fk')
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### G19 — Akses laporan sesuai requirement

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/ExamResultReportController.php`

``` text
L11: public function __invoke(Request $request, ResultPublicationAccess $access, ResultPublicationService $service, ResultScopeOptions $catalog)
L13: $access->requireRole($request->user(), 'admin');
L14: $input = $request->validate([
L20: $options = $catalog->forAdmin($request->user());
L21: $scope = $catalog->normalize($input, $options);
L34: $report = $service->report($request->user(), $scope['period'], $scope['package'], $scope['version']);
```

**Service/guard:** `app/Services/Exams/ResultPublicationAccess.php`

``` text
L11: public function requireRole(User $actor, string $role): int
L14: abort_unless($actor->is_active && $value === $role && (int) $actor->school_id > 0, 403);
L15: return (int) $actor->school_id;
```

**Test kandidat:** `tests/Support/ResultPublicationCases.php`

``` text
L16: public function test_publication_requires_finished_cohort_and_existing_score(): void
L27: public function test_publication_snapshot_and_idempotency(): void
L48: public function test_publication_rejects_wrong_confirmation_and_roles(): void
L62: public function test_publication_cross_school_and_unpublished_access_denied(): void
L74: public function test_publication_interface_uses_scoped_named_options(): void
```

**Route kandidat:**

``` text
L770: \Illuminate\Support\Facades\Route::get('/admin/result-report', [\App\Http\Controllers\ExamResultReportController::class, '__invoke'])->name('results.report');
```

**Migration kandidat:**
`2026_12_06_160228_add_revision_to_exam_result_publications_table.php`,
`2026_12_06_150439_create_exam_result_publications_tables.php`

``` text
L9: Schema::table('exam_result_publications', function (Blueprint $table) {
L13: $table->unique(['school_id','exam_version_id','planned_revision','publication_revision'],'erp_scope_revision_unique');
L14: $table->foreign(['school_id','previous_publication_id'],'erp_previous_fk')->references(['school_id','id'])->on('exam_result_publications')->restrictOnDelete();
L16: Schema::table('exam_result_publications', fn(Blueprint $table) => $table->dropUnique('erp_scope_unique'));
L23: Schema::table('exam_result_publications', fn(Blueprint $table) => $table->unique(['school_id','exam_version_id','planned_revision'],'erp_scope_unique'));
L24: Schema::table('exam_result_publications', function (Blueprint $table) {
L26: $table->dropUnique('erp_scope_revision_unique');
```

``` text
L10: Schema::create('exam_result_publications', function (Blueprint $table) {
L21: $table->unique(['school_id','exam_version_id','planned_revision'], 'erp_scope_unique');
L22: $table->unique(['school_id','id'], 'erp_school_id_unique');
L23: $table->foreign('school_id')->references('id')->on('schools')->restrictOnDelete();
L24: $table->foreign('published_by')->references('id')->on('users')->restrictOnDelete();
L26: Schema::create('exam_published_results', function (Blueprint $table) {
L35: $table->unique(['publication_id','exam_attempt_id'], 'epr_attempt_unique');
L36: $table->index(['school_id','student_id'], 'epr_student_idx');
L37: $table->foreign(['school_id','publication_id'],'epr_publication_fk')->references(['school_id','id'])->on('exam_result_publications')->restrictOnDelete();
L38: $table->foreign(['school_id','exam_attempt_id'],'epr_attempt_fk')->references(['school_id','id'])->on('exam_attempts')->restrictOnDelete();
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### S01 — Login dan dashboard

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/Auth/LoginController.php`

``` text
L17: public function __construct(
L21: public function showStaff(): View
L29: public function showStudent(): View
L37: public function loginStaff(
L45: identifier: $request->validated('email'),
L47: password: $request->validated('password'),
L54: remember: $request->boolean('remember')
L62: public function loginStudent(
L70: identifier: $request->validated('nisn'),
L72: password: $request->validated('password'),
L86: public function logout(
L89: $loginRoute = $request->user()
L95: $request->session()->invalidate();
L97: $request->session()->regenerateToken();
```

**Service/guard:** `app/Services/Auth/PortalAuthentication.php`

``` text
L11: use Illuminate\Validation\ValidationException;
L15: public function school(): School
L21: abort_if(
L30: public function authenticate(
L63: throw ValidationException::withMessages([
L75: 'school_id' => $school->id,
L81: function (Builder $query): void {
L84: function (Builder $schoolQuery): void {
L97: throw ValidationException::withMessages([
L115: private function throttleKey(
```

**Test kandidat:** `tests/Feature/AuthenticationTest.php`

``` text
L33: public function test_login_portals_can_be_opened(): void
L46: public function test_admin_can_login(): void
L69: public function test_teacher_can_login(): void
L92: public function test_student_can_login_using_nisn(): void
L126: public function test_wrong_password_is_rejected(): void
L146: public function test_invalid_nisn_is_rejected(): void
L159: public function test_student_cannot_use_staff_portal(): void
L179: public function test_staff_cannot_use_student_portal(): void
L199: public function test_inactive_account_cannot_login(): void
L219: public function test_inactive_school_cannot_login(): void
L241: public function test_login_is_restricted_to_configured_school(): void
L262: public function test_same_nisn_in_different_schools_is_isolated(): void
L301: public function test_login_is_rate_limited_after_five_failures(): void
L337: public function test_staff_can_use_remember_me(): void
```

**Route kandidat:**

``` text
L88: LoginController::class,
L93: LoginController::class,
L101: LoginController::class,
L106: LoginController::class,
L120: LoginController::class,
```

**Migration kandidat:**
`2026_11_30_124934_add_identity_fields_to_users_table.php`

``` text
L18: Schema::table('users', function (Blueprint $table) {
L19: $table->foreignId('school_id')
L35: $table->unique(['school_id', 'nisn']);
L37: $table->index([
L53: Schema::table('users', function (Blueprint $table) {
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### S02 — Jadwal sesi sendiri

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/Student/ExamAdmissionController.php`

``` text
L14: public function index(Request $request, ExamAdmissionService $admission): View
L16: return view('student.exam-sessions.index', ['records' => $admission->listing($request->user())]);
L19: public function show(Request $request, int $session, ExamAdmissionService $admission): View
L22: 'record' => $admission->detail(
L23: $request->user(),
L25: $request->session()->getId()
L30: public function admit(Request $request, int $session, ExamAdmissionService $admission): RedirectResponse
L33: if (array_diff(array_keys($request->all()), ['token', '_token']) !== []) {
L36: $admission->admit(
L37: $request->user(),
L39: $request->session()->getId(),
L40: $request->input('token'),
L41: $request->userAgent()
L44: if ($request->expectsJson())
L47: return redirect()->route('student.exam-sessions.show', $session)->withErrors($e->errors());
L52: public function preparation(Request $request, int $session, ExamAdmissionService $admission): View|RedirectResponse
L55: $record = $admission->preparation($request->user(), $session, $request->session()->getId(), $request->userAgent());
L60: if ($request->expectsJson())
L62: return redirect()->route('student.exam-sessions.show', $session)->withErrors($e->errors());
```

**Service/guard:** `app/Services/Exams/ExamAdmissionService.php`

``` text
L10: use Illuminate\Validation\ValidationException;
L14: public function __construct(private readonly ExamReadinessService $readiness) {}
L16: private function authorize(User $actor): void
L18: abort_unless($actor->isStudent() && $actor->canAccessSchool(), 403);
L20: abort_unless(config('app.timezone') === 'UTC' && date_default_timezone_get() === 'UTC',
L24: private function invalid(string $field, string $message): never
L26: throw ValidationException::withMessages([$field => $message]);
L29: private function mutate(User $actor, Closure $callback): mixed
L31: $this->authorize($actor);
L32: return DB::transaction(function () use ($actor, $callback) {
L33: $school = School::query()->lockForUpdate()->findOrFail($actor->school_id);
L36: $this->authorize($fresh);
L41: private function sessions(User $actor): Builder
L43: $this->authorize($actor);
L44: return ExamSession::query()->where('school_id', $actor->school_id)
L47: ->where('school_id', $actor->school_id)->where('student_id', $actor->id));
L50: private function grants(User $actor): Builder
L52: return ExamSessionAdmission::query()->where('school_id', $actor->school_id)
L56: private function browserHash(string $browserSessionId): string
L59: abort_unless($key !== '' && strlen($browserSessionId) >= 32, 503,
L64: private function desktop(?string $agent): void
L72: private function window(ExamSession $session): string
L81: private function summary(ExamSession $session): array
L95: public function listing(User $actor): LengthAwarePaginator
L102: public function detail(User $actor, int $id, string $browserSessionId): array
L107: $this->browserHash($browserSessionId)) ? 'authorized' : 'other_browser');
L118: private function eligible(User $actor, ExamSession $session, bool $continuing = false): int
L137: $participant = ExamSessionParticipant::query()->where('school_id', $actor->school_id)
L144: $current = DB::table('student_enrollments as e')->join('school_classes as c', function ($join) {
L145: $join->on('c.id', '=', 'e.school_class_id')->on('c.school_id', '=', 'e.school_id');
L146: })->where('e.school_id', $actor->school_id)->where('e.student_id', $actor->id)
L153: if (!$session->supervisors()->where('users.school_id', $actor->school_id)
L168: if (!$p || (int) $v->school_id !== (int) $actor->school_id ||
L169: (int) $p->school_id !== (int) $actor->school_id ||
L171: (int) $p->subject->school_id !== (int) $actor->school_id ||
```

**Test kandidat:** `tests/Feature/ExamAdmissionTest.php`

``` text
L258: public function test_student_dashboard_link_and_empty_list(): void
L264: public function test_only_scheduled_enrolled_sessions_are_visible(): void
L278: public function test_detail_shows_wib_and_order_without_question_content(): void
L285: public function test_other_student_cannot_read_or_join_session(): void
L295: public function test_foreign_school_student_cannot_access_session(): void
L305: public function test_staff_roles_cannot_use_student_admission(): void
L314: public function test_early_access_is_rejected(): void
L320: public function test_end_is_exclusive_and_session_cannot_be_joined(): void
L327: public function test_draft_and_cancelled_sessions_cannot_be_joined(): void
L336: public function test_correct_token_creates_one_hashed_browser_binding(): void
L347: public function test_wrong_and_malformed_tokens_are_rejected(): void
L357: public function test_expired_token_at_exact_boundary_is_rejected(): void
L364: public function test_rotated_token_old_fails_new_succeeds(): void
L372: public function test_no_token_issued_and_not_yet_valid_are_rejected(): void
```

**Route kandidat:**

``` text
L718: Route::get('/', [ExamAdmissionController::class, 'index'])->name('index');
L719: Route::get('/{session}', [ExamAdmissionController::class, 'show'])
L721: Route::post('/{session}/admission', [ExamAdmissionController::class, 'admit'])
L723: Route::get('/{session}/persiapan', [ExamAdmissionController::class, 'preparation'])
```

**Migration kandidat:**
`2026_12_04_051224_create_exam_session_admissions_table.php`,
`2026_12_03_185159_create_exam_session_tables.php`

``` text
L10: Schema::create('exam_session_admissions', function (Blueprint $table) {
L18: $table->unique(['exam_session_id', 'student_id'], 'esa_student_unique');
L19: $table->unique(['school_id', 'id'], 'esa_school_id_unique');
L20: $table->index(['school_id', 'student_id'], 'esa_student_idx');
L21: $table->foreign(['school_id', 'exam_session_id'], 'esa_session_fk')
L22: ->references(['school_id', 'id'])->on('exam_sessions')->restrictOnDelete();
L23: $table->foreign(['school_id', 'student_id'], 'esa_user_fk')
L24: ->references(['school_id', 'id'])->on('users')->restrictOnDelete();
L25: $table->foreign(['exam_session_id', 'student_id'], 'esa_participant_fk')
L26: ->references(['exam_session_id', 'student_id'])->on('exam_session_participants')->restrictOnDelete();
```

``` text
L10: Schema::create('exam_sessions', function (Blueprint $table) {
L12: $table->foreignId('school_id')->constrained()->restrictOnDelete();
L28: $table->unique(['school_id','id'], 'es_school_id_unique');
L29: $table->unique(['school_id','exam_period_id','code'], 'es_period_code_unique');
L30: $table->index(['school_id','status','starts_at','ends_at'], 'es_window_idx');
L31: $table->foreign(['school_id','exam_period_id'], 'es_period_fk')->references(['school_id','id'])->on('exam_periods')->restrictOnDelete();
L32: $table->foreign(['school_id','created_by'], 'es_creator_fk')->references(['school_id','id'])->on('users')->restrictOnDelete();
L34: Schema::create('exam_session_exams', function (Blueprint $table) {
L43: $table->unique(['exam_session_id','position'], 'ese_position_unique');
L44: $table->unique(['exam_session_id','exam_version_id'], 'ese_version_unique');
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### S03 — Kartu periode sendiri dan cetak

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/PeriodParticipantCardController.php`

``` text
L10: public function index(Request $request, PeriodParticipantCardService $service)
L12: $role = $request->routeIs('admin.*') ? 'admin' : 'student';
L13: $input = $request->validate(['period_id' => ['nullable', 'integer', 'min:1']]);
L14: $periods = $service->periods($request->user(), $role);
L16: $data = $periodId ? $service->cards($request->user(), $role, $periodId) : ['cards' => collect()];
L21: public function print(Request $request, int $period, PeriodParticipantCardService $service)
L23: $role = $request->routeIs('admin.*') ? 'admin' : 'student';
L24: $input = $request->validate(['student' => ['nullable', 'integer', 'min:1']]);
L25: abort_if($role === 'student' && isset($input['student']), 403);
L26: $data = $service->cards($request->user(), $role, $period, isset($input['student']) ? (int) $input['student'] : null);
```

**Service/guard:** `app/Services/Exams/PeriodParticipantCardService.php`

``` text
L13: public function __construct(private ResultPublicationAccess $access) {}
L15: private function scoped(User $actor, string $role, callable $work): mixed
L18: return DB::transaction(function () use ($actor, $role, $schoolId, $work) {
L19: $school = School::query()->lockForUpdate()->findOrFail($schoolId);
L20: $fresh = User::query()->where('school_id', $schoolId)->findOrFail($actor->id);
L26: private function roster(int $schoolId, ?int $studentId)
L29: ->join('exam_sessions as s', function ($j) {
L30: $j->on('s.id', '=', 'r.exam_session_id')->on('s.school_id', '=', 'r.school_id');
L32: ->where('r.school_id', $schoolId)->where('s.status', 'scheduled')
L36: public function periods(User $actor, string $role)
L38: return $this->scoped($actor, $role, function ($school, $fresh) use ($role) {
L41: return DB::table('exam_periods')->where('school_id', $school->id)
L47: public function cards(User $actor, string $role, int $periodId, ?int $studentId = null): array
L49: return $this->scoped($actor, $role, function ($school, $fresh) use ($role, $periodId, $studentId) {
L52: $period = DB::table('exam_periods')->where('school_id', $sid)->where('id', $periodId)->first();
L53: abort_unless($period, 404);
L56: abort_if($members->isEmpty(), 404, 'Peserta tidak ditemukan.');
L57: abort_if($members->count() > 2000, 409, 'Pilih peserta secara individual.');
L58: $rows = (clone $base)->join('users as u', function ($j) {
L59: $j->on('u.id', '=', 'r.student_id')->on('u.school_id', '=', 'r.school_id');
L60: })->join('school_classes as c', function ($j) {
L61: $j->on('c.id', '=', 'r.school_class_id')->on('c.school_id', '=', 'r.school_id');
L66: abort_if($rows->count() > 20000 || $rows->pluck('student_id')->unique()->count() !== $members->count(), 409, 'Data peserta memerlukan peninjauan.');
L67: abort_unless($rows->count() === (clone $base)->count(), 409, 'Data kepesertaan tidak konsisten.');
L68: $sessions = $rows->pluck('session_id')->unique()->values();
L70: ->join('exam_versions as v', function ($j) { $j->on('v.id', '=', 'e.exam_version_id')->on('v.school_id', '=', 'e.school_id'); })
L71: ->join('exam_packages as p', function ($j) { $j->on('p.id', '=', 'v.exam_package_id')->on('p.school_id', '=', 'v.school_id'); })
L72: ->join('subjects as m', function ($j) { $j->on('m.id', '=', 'p.subject_id')->on('m.school_id', '=', 'p.school_id'); })
L73: ->where('e.school_id', $sid)->where('p.exam_period_id', $periodId)->whereIn('e.exam_session_id', $sessions)
L76: abort_if($exams->count() > 20000 || $exams->count() !== DB::table('exam_session_exams')->where('school_id', $sid)->whereIn('exam_session_id', $sessions)->count(), 409, 'Jadwal memerlukan peninjauan.');
L78: $cards = $rows->groupBy('student_id')->map(function ($group) use ($bySession) {
L81: 'sessions' => $group->map(function ($row) use ($bySession) {
L83: abort_if(!$items || $items->isEmpty(), 409, 'Jadwal ujian belum lengkap.');
```

**Test kandidat:** Tidak terpetakan; bukan bukti tidak ada implementasi.

``` text
Tidak ditemukan pada pemetaan ini.
```

**Route kandidat:**

``` text
L561: Route::get('/kartu-peserta', [\App\Http\Controllers\PeriodParticipantCardController::class, 'index'])->name('exam-cards.index');
L562: Route::get('/kartu-peserta/{period}/cetak', [\App\Http\Controllers\PeriodParticipantCardController::class, 'print'])->whereNumber('period')->middleware('throttle:10,1')->name('exam-cards.print');
L714: Route::get('/kartu-peserta', [\App\Http\Controllers\PeriodParticipantCardController::class, 'index'])->name('exam-cards.index');
L715: Route::get('/kartu-peserta/{period}/cetak', [\App\Http\Controllers\PeriodParticipantCardController::class, 'print'])->whereNumber('period')->middleware('throttle:10,1')->name('exam-cards.print');
```

**Migration kandidat:**
`2026_12_04_051224_create_exam_session_admissions_table.php`,
`2026_12_03_185159_create_exam_session_tables.php`

``` text
L10: Schema::create('exam_session_admissions', function (Blueprint $table) {
L18: $table->unique(['exam_session_id', 'student_id'], 'esa_student_unique');
L19: $table->unique(['school_id', 'id'], 'esa_school_id_unique');
L20: $table->index(['school_id', 'student_id'], 'esa_student_idx');
L21: $table->foreign(['school_id', 'exam_session_id'], 'esa_session_fk')
L22: ->references(['school_id', 'id'])->on('exam_sessions')->restrictOnDelete();
L23: $table->foreign(['school_id', 'student_id'], 'esa_user_fk')
L24: ->references(['school_id', 'id'])->on('users')->restrictOnDelete();
L25: $table->foreign(['exam_session_id', 'student_id'], 'esa_participant_fk')
L26: ->references(['exam_session_id', 'student_id'])->on('exam_session_participants')->restrictOnDelete();
```

``` text
L10: Schema::create('exam_sessions', function (Blueprint $table) {
L12: $table->foreignId('school_id')->constrained()->restrictOnDelete();
L28: $table->unique(['school_id','id'], 'es_school_id_unique');
L29: $table->unique(['school_id','exam_period_id','code'], 'es_period_code_unique');
L30: $table->index(['school_id','status','starts_at','ends_at'], 'es_window_idx');
L31: $table->foreign(['school_id','exam_period_id'], 'es_period_fk')->references(['school_id','id'])->on('exam_periods')->restrictOnDelete();
L32: $table->foreign(['school_id','created_by'], 'es_creator_fk')->references(['school_id','id'])->on('users')->restrictOnDelete();
L34: Schema::create('exam_session_exams', function (Blueprint $table) {
L43: $table->unique(['exam_session_id','position'], 'ese_position_unique');
L44: $table->unique(['exam_session_id','exam_version_id'], 'ese_version_unique');
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### S04 — Pembatasan perangkat

Status: **PARTIAL**. `app/Services/Exams/ExamAdmissionService.php`.
Pemeriksaan user-agent menolak mobile, bukan bukti perangkat fisik; uji
spoofing dan tetapkan batas kebijakan. **Controller/entry:**
`app/Http/Controllers/Student/ExamAdmissionController.php`

``` text
L14: public function index(Request $request, ExamAdmissionService $admission): View
L16: return view('student.exam-sessions.index', ['records' => $admission->listing($request->user())]);
L19: public function show(Request $request, int $session, ExamAdmissionService $admission): View
L22: 'record' => $admission->detail(
L23: $request->user(),
L25: $request->session()->getId()
L30: public function admit(Request $request, int $session, ExamAdmissionService $admission): RedirectResponse
L33: if (array_diff(array_keys($request->all()), ['token', '_token']) !== []) {
L36: $admission->admit(
L37: $request->user(),
L39: $request->session()->getId(),
L40: $request->input('token'),
L41: $request->userAgent()
L44: if ($request->expectsJson())
L47: return redirect()->route('student.exam-sessions.show', $session)->withErrors($e->errors());
L52: public function preparation(Request $request, int $session, ExamAdmissionService $admission): View|RedirectResponse
L55: $record = $admission->preparation($request->user(), $session, $request->session()->getId(), $request->userAgent());
L60: if ($request->expectsJson())
L62: return redirect()->route('student.exam-sessions.show', $session)->withErrors($e->errors());
```

**Service/guard:** `app/Services/Exams/ExamAdmissionService.php`

``` text
L10: use Illuminate\Validation\ValidationException;
L14: public function __construct(private readonly ExamReadinessService $readiness) {}
L16: private function authorize(User $actor): void
L18: abort_unless($actor->isStudent() && $actor->canAccessSchool(), 403);
L20: abort_unless(config('app.timezone') === 'UTC' && date_default_timezone_get() === 'UTC',
L24: private function invalid(string $field, string $message): never
L26: throw ValidationException::withMessages([$field => $message]);
L29: private function mutate(User $actor, Closure $callback): mixed
L31: $this->authorize($actor);
L32: return DB::transaction(function () use ($actor, $callback) {
L33: $school = School::query()->lockForUpdate()->findOrFail($actor->school_id);
L36: $this->authorize($fresh);
L41: private function sessions(User $actor): Builder
L43: $this->authorize($actor);
L44: return ExamSession::query()->where('school_id', $actor->school_id)
L47: ->where('school_id', $actor->school_id)->where('student_id', $actor->id));
L50: private function grants(User $actor): Builder
L52: return ExamSessionAdmission::query()->where('school_id', $actor->school_id)
L56: private function browserHash(string $browserSessionId): string
L59: abort_unless($key !== '' && strlen($browserSessionId) >= 32, 503,
L64: private function desktop(?string $agent): void
L72: private function window(ExamSession $session): string
L81: private function summary(ExamSession $session): array
L95: public function listing(User $actor): LengthAwarePaginator
L102: public function detail(User $actor, int $id, string $browserSessionId): array
L107: $this->browserHash($browserSessionId)) ? 'authorized' : 'other_browser');
L118: private function eligible(User $actor, ExamSession $session, bool $continuing = false): int
L137: $participant = ExamSessionParticipant::query()->where('school_id', $actor->school_id)
L144: $current = DB::table('student_enrollments as e')->join('school_classes as c', function ($join) {
L145: $join->on('c.id', '=', 'e.school_class_id')->on('c.school_id', '=', 'e.school_id');
L146: })->where('e.school_id', $actor->school_id)->where('e.student_id', $actor->id)
L153: if (!$session->supervisors()->where('users.school_id', $actor->school_id)
L168: if (!$p || (int) $v->school_id !== (int) $actor->school_id ||
L169: (int) $p->school_id !== (int) $actor->school_id ||
L171: (int) $p->subject->school_id !== (int) $actor->school_id ||
```

**Test kandidat:** `tests/Feature/ExamAdmissionTest.php`

``` text
L258: public function test_student_dashboard_link_and_empty_list(): void
L264: public function test_only_scheduled_enrolled_sessions_are_visible(): void
L278: public function test_detail_shows_wib_and_order_without_question_content(): void
L285: public function test_other_student_cannot_read_or_join_session(): void
L295: public function test_foreign_school_student_cannot_access_session(): void
L305: public function test_staff_roles_cannot_use_student_admission(): void
L314: public function test_early_access_is_rejected(): void
L320: public function test_end_is_exclusive_and_session_cannot_be_joined(): void
L327: public function test_draft_and_cancelled_sessions_cannot_be_joined(): void
L336: public function test_correct_token_creates_one_hashed_browser_binding(): void
L347: public function test_wrong_and_malformed_tokens_are_rejected(): void
L357: public function test_expired_token_at_exact_boundary_is_rejected(): void
L364: public function test_rotated_token_old_fails_new_succeeds(): void
L372: public function test_no_token_issued_and_not_yet_valid_are_rejected(): void
```

**Route kandidat:**

``` text
L718: Route::get('/', [ExamAdmissionController::class, 'index'])->name('index');
L719: Route::get('/{session}', [ExamAdmissionController::class, 'show'])
L721: Route::post('/{session}/admission', [ExamAdmissionController::class, 'admit'])
L723: Route::get('/{session}/persiapan', [ExamAdmissionController::class, 'preparation'])
```

**Migration kandidat:**
`2026_12_04_051224_create_exam_session_admissions_table.php`,
`2026_12_03_185159_create_exam_session_tables.php`

``` text
L10: Schema::create('exam_session_admissions', function (Blueprint $table) {
L18: $table->unique(['exam_session_id', 'student_id'], 'esa_student_unique');
L19: $table->unique(['school_id', 'id'], 'esa_school_id_unique');
L20: $table->index(['school_id', 'student_id'], 'esa_student_idx');
L21: $table->foreign(['school_id', 'exam_session_id'], 'esa_session_fk')
L22: ->references(['school_id', 'id'])->on('exam_sessions')->restrictOnDelete();
L23: $table->foreign(['school_id', 'student_id'], 'esa_user_fk')
L24: ->references(['school_id', 'id'])->on('users')->restrictOnDelete();
L25: $table->foreign(['exam_session_id', 'student_id'], 'esa_participant_fk')
L26: ->references(['exam_session_id', 'student_id'])->on('exam_session_participants')->restrictOnDelete();
```

``` text
L10: Schema::create('exam_sessions', function (Blueprint $table) {
L12: $table->foreignId('school_id')->constrained()->restrictOnDelete();
L28: $table->unique(['school_id','id'], 'es_school_id_unique');
L29: $table->unique(['school_id','exam_period_id','code'], 'es_period_code_unique');
L30: $table->index(['school_id','status','starts_at','ends_at'], 'es_window_idx');
L31: $table->foreign(['school_id','exam_period_id'], 'es_period_fk')->references(['school_id','id'])->on('exam_periods')->restrictOnDelete();
L32: $table->foreign(['school_id','created_by'], 'es_creator_fk')->references(['school_id','id'])->on('users')->restrictOnDelete();
L34: Schema::create('exam_session_exams', function (Blueprint $table) {
L43: $table->unique(['exam_session_id','position'], 'ese_position_unique');
L44: $table->unique(['exam_session_id','exam_version_id'], 'ese_version_unique');
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### S05 — Token bila diwajibkan

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/Student/ExamAdmissionController.php`

``` text
L14: public function index(Request $request, ExamAdmissionService $admission): View
L16: return view('student.exam-sessions.index', ['records' => $admission->listing($request->user())]);
L19: public function show(Request $request, int $session, ExamAdmissionService $admission): View
L22: 'record' => $admission->detail(
L23: $request->user(),
L25: $request->session()->getId()
L30: public function admit(Request $request, int $session, ExamAdmissionService $admission): RedirectResponse
L33: if (array_diff(array_keys($request->all()), ['token', '_token']) !== []) {
L36: $admission->admit(
L37: $request->user(),
L39: $request->session()->getId(),
L40: $request->input('token'),
L41: $request->userAgent()
L44: if ($request->expectsJson())
L47: return redirect()->route('student.exam-sessions.show', $session)->withErrors($e->errors());
L52: public function preparation(Request $request, int $session, ExamAdmissionService $admission): View|RedirectResponse
L55: $record = $admission->preparation($request->user(), $session, $request->session()->getId(), $request->userAgent());
L60: if ($request->expectsJson())
L62: return redirect()->route('student.exam-sessions.show', $session)->withErrors($e->errors());
```

**Service/guard:** `app/Services/Exams/ExamAdmissionService.php`

``` text
L10: use Illuminate\Validation\ValidationException;
L14: public function __construct(private readonly ExamReadinessService $readiness) {}
L16: private function authorize(User $actor): void
L18: abort_unless($actor->isStudent() && $actor->canAccessSchool(), 403);
L20: abort_unless(config('app.timezone') === 'UTC' && date_default_timezone_get() === 'UTC',
L24: private function invalid(string $field, string $message): never
L26: throw ValidationException::withMessages([$field => $message]);
L29: private function mutate(User $actor, Closure $callback): mixed
L31: $this->authorize($actor);
L32: return DB::transaction(function () use ($actor, $callback) {
L33: $school = School::query()->lockForUpdate()->findOrFail($actor->school_id);
L36: $this->authorize($fresh);
L41: private function sessions(User $actor): Builder
L43: $this->authorize($actor);
L44: return ExamSession::query()->where('school_id', $actor->school_id)
L47: ->where('school_id', $actor->school_id)->where('student_id', $actor->id));
L50: private function grants(User $actor): Builder
L52: return ExamSessionAdmission::query()->where('school_id', $actor->school_id)
L56: private function browserHash(string $browserSessionId): string
L59: abort_unless($key !== '' && strlen($browserSessionId) >= 32, 503,
L64: private function desktop(?string $agent): void
L72: private function window(ExamSession $session): string
L81: private function summary(ExamSession $session): array
L95: public function listing(User $actor): LengthAwarePaginator
L102: public function detail(User $actor, int $id, string $browserSessionId): array
L107: $this->browserHash($browserSessionId)) ? 'authorized' : 'other_browser');
L118: private function eligible(User $actor, ExamSession $session, bool $continuing = false): int
L137: $participant = ExamSessionParticipant::query()->where('school_id', $actor->school_id)
L144: $current = DB::table('student_enrollments as e')->join('school_classes as c', function ($join) {
L145: $join->on('c.id', '=', 'e.school_class_id')->on('c.school_id', '=', 'e.school_id');
L146: })->where('e.school_id', $actor->school_id)->where('e.student_id', $actor->id)
L153: if (!$session->supervisors()->where('users.school_id', $actor->school_id)
L168: if (!$p || (int) $v->school_id !== (int) $actor->school_id ||
L169: (int) $p->school_id !== (int) $actor->school_id ||
L171: (int) $p->subject->school_id !== (int) $actor->school_id ||
```

**Test kandidat:** `tests/Feature/ExamAdmissionTest.php`

``` text
L258: public function test_student_dashboard_link_and_empty_list(): void
L264: public function test_only_scheduled_enrolled_sessions_are_visible(): void
L278: public function test_detail_shows_wib_and_order_without_question_content(): void
L285: public function test_other_student_cannot_read_or_join_session(): void
L295: public function test_foreign_school_student_cannot_access_session(): void
L305: public function test_staff_roles_cannot_use_student_admission(): void
L314: public function test_early_access_is_rejected(): void
L320: public function test_end_is_exclusive_and_session_cannot_be_joined(): void
L327: public function test_draft_and_cancelled_sessions_cannot_be_joined(): void
L336: public function test_correct_token_creates_one_hashed_browser_binding(): void
L347: public function test_wrong_and_malformed_tokens_are_rejected(): void
L357: public function test_expired_token_at_exact_boundary_is_rejected(): void
L364: public function test_rotated_token_old_fails_new_succeeds(): void
L372: public function test_no_token_issued_and_not_yet_valid_are_rejected(): void
```

**Route kandidat:**

``` text
L718: Route::get('/', [ExamAdmissionController::class, 'index'])->name('index');
L719: Route::get('/{session}', [ExamAdmissionController::class, 'show'])
L721: Route::post('/{session}/admission', [ExamAdmissionController::class, 'admit'])
L723: Route::get('/{session}/persiapan', [ExamAdmissionController::class, 'preparation'])
```

**Migration kandidat:**
`2026_12_04_051224_create_exam_session_admissions_table.php`,
`2026_12_03_185159_create_exam_session_tables.php`

``` text
L10: Schema::create('exam_session_admissions', function (Blueprint $table) {
L18: $table->unique(['exam_session_id', 'student_id'], 'esa_student_unique');
L19: $table->unique(['school_id', 'id'], 'esa_school_id_unique');
L20: $table->index(['school_id', 'student_id'], 'esa_student_idx');
L21: $table->foreign(['school_id', 'exam_session_id'], 'esa_session_fk')
L22: ->references(['school_id', 'id'])->on('exam_sessions')->restrictOnDelete();
L23: $table->foreign(['school_id', 'student_id'], 'esa_user_fk')
L24: ->references(['school_id', 'id'])->on('users')->restrictOnDelete();
L25: $table->foreign(['exam_session_id', 'student_id'], 'esa_participant_fk')
L26: ->references(['exam_session_id', 'student_id'])->on('exam_session_participants')->restrictOnDelete();
```

``` text
L10: Schema::create('exam_sessions', function (Blueprint $table) {
L12: $table->foreignId('school_id')->constrained()->restrictOnDelete();
L28: $table->unique(['school_id','id'], 'es_school_id_unique');
L29: $table->unique(['school_id','exam_period_id','code'], 'es_period_code_unique');
L30: $table->index(['school_id','status','starts_at','ends_at'], 'es_window_idx');
L31: $table->foreign(['school_id','exam_period_id'], 'es_period_fk')->references(['school_id','id'])->on('exam_periods')->restrictOnDelete();
L32: $table->foreign(['school_id','created_by'], 'es_creator_fk')->references(['school_id','id'])->on('users')->restrictOnDelete();
L34: Schema::create('exam_session_exams', function (Blueprint $table) {
L43: $table->unique(['exam_session_id','position'], 'ese_position_unique');
L44: $table->unique(['exam_session_id','exam_version_id'], 'ese_version_unique');
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### S06 — Admission dan aturan sesi

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/Student/ExamAdmissionController.php`

``` text
L14: public function index(Request $request, ExamAdmissionService $admission): View
L16: return view('student.exam-sessions.index', ['records' => $admission->listing($request->user())]);
L19: public function show(Request $request, int $session, ExamAdmissionService $admission): View
L22: 'record' => $admission->detail(
L23: $request->user(),
L25: $request->session()->getId()
L30: public function admit(Request $request, int $session, ExamAdmissionService $admission): RedirectResponse
L33: if (array_diff(array_keys($request->all()), ['token', '_token']) !== []) {
L36: $admission->admit(
L37: $request->user(),
L39: $request->session()->getId(),
L40: $request->input('token'),
L41: $request->userAgent()
L44: if ($request->expectsJson())
L47: return redirect()->route('student.exam-sessions.show', $session)->withErrors($e->errors());
L52: public function preparation(Request $request, int $session, ExamAdmissionService $admission): View|RedirectResponse
L55: $record = $admission->preparation($request->user(), $session, $request->session()->getId(), $request->userAgent());
L60: if ($request->expectsJson())
L62: return redirect()->route('student.exam-sessions.show', $session)->withErrors($e->errors());
```

**Service/guard:** `app/Services/Exams/ExamAdmissionService.php`

``` text
L10: use Illuminate\Validation\ValidationException;
L14: public function __construct(private readonly ExamReadinessService $readiness) {}
L16: private function authorize(User $actor): void
L18: abort_unless($actor->isStudent() && $actor->canAccessSchool(), 403);
L20: abort_unless(config('app.timezone') === 'UTC' && date_default_timezone_get() === 'UTC',
L24: private function invalid(string $field, string $message): never
L26: throw ValidationException::withMessages([$field => $message]);
L29: private function mutate(User $actor, Closure $callback): mixed
L31: $this->authorize($actor);
L32: return DB::transaction(function () use ($actor, $callback) {
L33: $school = School::query()->lockForUpdate()->findOrFail($actor->school_id);
L36: $this->authorize($fresh);
L41: private function sessions(User $actor): Builder
L43: $this->authorize($actor);
L44: return ExamSession::query()->where('school_id', $actor->school_id)
L47: ->where('school_id', $actor->school_id)->where('student_id', $actor->id));
L50: private function grants(User $actor): Builder
L52: return ExamSessionAdmission::query()->where('school_id', $actor->school_id)
L56: private function browserHash(string $browserSessionId): string
L59: abort_unless($key !== '' && strlen($browserSessionId) >= 32, 503,
L64: private function desktop(?string $agent): void
L72: private function window(ExamSession $session): string
L81: private function summary(ExamSession $session): array
L95: public function listing(User $actor): LengthAwarePaginator
L102: public function detail(User $actor, int $id, string $browserSessionId): array
L107: $this->browserHash($browserSessionId)) ? 'authorized' : 'other_browser');
L118: private function eligible(User $actor, ExamSession $session, bool $continuing = false): int
L137: $participant = ExamSessionParticipant::query()->where('school_id', $actor->school_id)
L144: $current = DB::table('student_enrollments as e')->join('school_classes as c', function ($join) {
L145: $join->on('c.id', '=', 'e.school_class_id')->on('c.school_id', '=', 'e.school_id');
L146: })->where('e.school_id', $actor->school_id)->where('e.student_id', $actor->id)
L153: if (!$session->supervisors()->where('users.school_id', $actor->school_id)
L168: if (!$p || (int) $v->school_id !== (int) $actor->school_id ||
L169: (int) $p->school_id !== (int) $actor->school_id ||
L171: (int) $p->subject->school_id !== (int) $actor->school_id ||
```

**Test kandidat:** `tests/Feature/ExamAdmissionTest.php`

``` text
L258: public function test_student_dashboard_link_and_empty_list(): void
L264: public function test_only_scheduled_enrolled_sessions_are_visible(): void
L278: public function test_detail_shows_wib_and_order_without_question_content(): void
L285: public function test_other_student_cannot_read_or_join_session(): void
L295: public function test_foreign_school_student_cannot_access_session(): void
L305: public function test_staff_roles_cannot_use_student_admission(): void
L314: public function test_early_access_is_rejected(): void
L320: public function test_end_is_exclusive_and_session_cannot_be_joined(): void
L327: public function test_draft_and_cancelled_sessions_cannot_be_joined(): void
L336: public function test_correct_token_creates_one_hashed_browser_binding(): void
L347: public function test_wrong_and_malformed_tokens_are_rejected(): void
L357: public function test_expired_token_at_exact_boundary_is_rejected(): void
L364: public function test_rotated_token_old_fails_new_succeeds(): void
L372: public function test_no_token_issued_and_not_yet_valid_are_rejected(): void
```

**Route kandidat:**

``` text
L718: Route::get('/', [ExamAdmissionController::class, 'index'])->name('index');
L719: Route::get('/{session}', [ExamAdmissionController::class, 'show'])
L721: Route::post('/{session}/admission', [ExamAdmissionController::class, 'admit'])
L723: Route::get('/{session}/persiapan', [ExamAdmissionController::class, 'preparation'])
```

**Migration kandidat:**
`2026_12_04_051224_create_exam_session_admissions_table.php`,
`2026_12_03_185159_create_exam_session_tables.php`

``` text
L10: Schema::create('exam_session_admissions', function (Blueprint $table) {
L18: $table->unique(['exam_session_id', 'student_id'], 'esa_student_unique');
L19: $table->unique(['school_id', 'id'], 'esa_school_id_unique');
L20: $table->index(['school_id', 'student_id'], 'esa_student_idx');
L21: $table->foreign(['school_id', 'exam_session_id'], 'esa_session_fk')
L22: ->references(['school_id', 'id'])->on('exam_sessions')->restrictOnDelete();
L23: $table->foreign(['school_id', 'student_id'], 'esa_user_fk')
L24: ->references(['school_id', 'id'])->on('users')->restrictOnDelete();
L25: $table->foreign(['exam_session_id', 'student_id'], 'esa_participant_fk')
L26: ->references(['exam_session_id', 'student_id'])->on('exam_session_participants')->restrictOnDelete();
```

``` text
L10: Schema::create('exam_sessions', function (Blueprint $table) {
L12: $table->foreignId('school_id')->constrained()->restrictOnDelete();
L28: $table->unique(['school_id','id'], 'es_school_id_unique');
L29: $table->unique(['school_id','exam_period_id','code'], 'es_period_code_unique');
L30: $table->index(['school_id','status','starts_at','ends_at'], 'es_window_idx');
L31: $table->foreign(['school_id','exam_period_id'], 'es_period_fk')->references(['school_id','id'])->on('exam_periods')->restrictOnDelete();
L32: $table->foreign(['school_id','created_by'], 'es_creator_fk')->references(['school_id','id'])->on('users')->restrictOnDelete();
L34: Schema::create('exam_session_exams', function (Blueprint $table) {
L43: $table->unique(['exam_session_id','position'], 'ese_position_unique');
L44: $table->unique(['exam_session_id','exam_version_id'], 'ese_version_unique');
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### S07 — Latihan bila tersedia

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/Student/PracticeEngineController.php`

``` text
L11: public function show(Request $r,int $session,PracticeEngineService $engine): View|RedirectResponse
L14: $record=$engine->show($r->user(),$session,$r->session()->getId(),$r->userAgent());
L18: catch (ValidationException $e) { if ($r->expectsJson()) throw $e; return redirect()->route('student.exam-sessions.show',$session)->withErrors($e->errors()); }
L20: public function start(Request $r,int $session,PracticeEngineService $engine): RedirectResponse
L22: $engine->start($r->user(),$session,$r->session()->getId(),$r->userAgent(),$r->all());
L25: public function answer(Request $r,int $session,int $question,PracticeEngineService $engine): RedirectResponse
L27: $engine->save($r->user(),$session,$question,$r->session()->getId(),$r->userAgent(),$r->all());
L30: public function finish(Request $r,int $session,PracticeEngineService $engine): RedirectResponse
L32: $engine->finish($r->user(),$session,$r->session()->getId(),$r->userAgent(),$r->all());
L35: public function media(Request $r,int $session,int $question,int $media,PracticeEngineService $engine): StreamedResponse
L36: { return $engine->media($r->user(),$session,$question,$media,$r->session()->getId(),$r->userAgent()); }
```

**Service/guard:** `app/Services/Exams/PracticeEngineService.php`

``` text
L7: use Illuminate\Validation\ValidationException;
L12: public function __construct(private readonly ExamAdmissionService $admission,
L15: private function context(User $actor,int $session,string $browser,?string $agent,Closure $callback): mixed
L23: private function input(array $input,array $rules): array
L26: throw ValidationException::withMessages(['request'=>'Data permintaan tidak valid.']);
L30: private function assertId(ExamAttempt $a,array $data): void
L31: { abort_unless((int)$data['attempt_id']===(int)$a->id,409,'Attempt sudah berubah. Muat ulang halaman.'); }
L32: private function assertRevision(ExamAttempt $a,array $data): void
L33: { abort_unless((int)$data['revision']===$a->practice_revision,409,'Jawaban telah berubah. Muat ulang halaman.'); }
L34: private function active(ExamAttempt $a): void
L35: { abort_unless($a->status===ExamAttempt::PRACTICE && now('UTC') < $a->practice_deadline_at,409,'Waktu latihan telah berakhir atau latihan belum dimulai.'); }
L36: private function projection(ExamSession $s,$row,ExamAttempt $a,bool $includeQuestions): array
L46: $answers=ExamPracticeAnswer::query()->where('school_id',$a->school_id)->where('exam_attempt_id',$a->id)->get()->keyBy('question_version_id');
L53: public function show(User $actor,int $session,string $browser,?string $agent): array
L57: public function start(User $actor,int $session,string $browser,?string $agent,array $input): array
L62: abort_if($a->status===ExamAttempt::IN_PROGRESS,409,'Ujian utama sudah dimulai.');
L69: throw ValidationException::withMessages(['session'=>'Waktu tersisa tidak cukup untuk seluruh ujian.']);
L81: public function save(User $actor,int $session,int $question,string $browser,?string $agent,array $input): array
L87: abort_unless($v,404);
L91: $answer=ExamPracticeAnswer::query()->where('school_id',$a->school_id)->where('exam_attempt_id',$a->id)
L93: $answer->school_id=$a->school_id; $answer->exam_attempt_id=$a->id; $answer->question_version_id=$question;
L99: public function finish(User $actor,int $session,string $browser,?string $agent,array $input): array
L105: abort_unless($a->status===ExamAttempt::PRACTICE,409,'Latihan harus dimulai terlebih dahulu.');
L116: public function media(User $actor,int $session,int $question,int $media,string $browser,?string $agent): StreamedResponse
L121: abort_unless($v,404);
```

**Test kandidat:** `tests/Feature/PracticeEngineTest.php`

``` text
L221: public function test_prepared_page_does_not_start_or_show_questions(): void
L229: public function test_start_uses_server_utc_and_separate_duration(): void
L239: public function test_refresh_and_retry_do_not_reset_timer(): void
L248: public function test_start_requires_grant_and_preparation(): void
L256: public function test_start_rejects_client_timer_and_wrong_attempt(): void
L264: public function test_start_rechecks_time_budget(): void
L270: public function test_active_projection_has_no_key_or_main_question(): void
L279: public function test_single_choice_saved_and_restored_without_score(): void
L290: public function test_invalid_option_main_version_and_protected_payload_rejected(): void
L299: public function test_stale_answer_cannot_overwrite_new_answer(): void
L305: public function test_exact_deadline_blocks_new_answers_and_hides_content(): void
L313: public function test_manual_finish_is_idempotent_and_not_main_submit(): void
L322: public function test_timeout_completion_records_deadline_not_late_request_time(): void
L330: public function test_finish_before_start_and_stale_manual_finish_rejected(): void
```

**Route kandidat:**

``` text
L727: Route::get('/{session}/latihan', [PracticeEngineController::class, 'show'])
L729: Route::post('/{session}/latihan/mulai', [PracticeEngineController::class, 'start'])
L731: Route::post('/{session}/latihan/soal/{question}/jawaban', [PracticeEngineController::class, 'answer'])
L733: Route::post('/{session}/latihan/selesai', [PracticeEngineController::class, 'finish'])
L735: Route::get('/{session}/latihan/soal/{question}/media/{media}', [PracticeEngineController::class, 'media'])
```

**Migration kandidat:**
`2026_12_04_094427_add_practice_engine_to_exam_attempts.php`,
`2026_12_04_083826_create_exam_attempts_and_admission_recoveries_tables.php`,
`2026_12_05_053904_add_main_exam_engine_to_exam_attempts.php`,
`2026_12_06_051207_add_supervisor_controls_to_exam_attempts.php`,
`2026_12_06_125838_add_answer_evaluation_to_exam_attempts_and_questions.php`

``` text
L9: Schema::table('exam_attempts', function (Blueprint $table) {
L16: Schema::create('exam_practice_answers', function (Blueprint $table) {
L24: $table->unique(['exam_attempt_id','question_version_id'],'epa_attempt_question_unique');
L25: $table->foreign(['school_id','exam_attempt_id'],'epa_attempt_fk')
L26: ->references(['school_id','id'])->on('exam_attempts')->restrictOnDelete();
L27: $table->foreign(['school_id','question_version_id'],'epa_question_fk')
L28: ->references(['school_id','id'])->on('question_versions')->restrictOnDelete();
L33: Schema::dropIfExists('exam_practice_answers');
L34: Schema::table('exam_attempts', function (Blueprint $table) {
```

``` text
L10: Schema::create('exam_attempts', function (Blueprint $table) {
L21: $table->unique(['exam_session_id','student_id','exam_version_id'], 'ea_student_exam_unique');
L22: $table->unique(['school_id','id'], 'ea_school_id_unique');
L23: $table->index(['school_id','student_id','status'], 'ea_student_idx');
L24: $table->foreign(['school_id','exam_session_id'], 'ea_session_fk')
L25: ->references(['school_id','id'])->on('exam_sessions')->restrictOnDelete();
L26: $table->foreign(['school_id','student_id'], 'ea_user_fk')
L27: ->references(['school_id','id'])->on('users')->restrictOnDelete();
L28: $table->foreign(['school_id','exam_version_id'], 'ea_version_fk')
L29: ->references(['school_id','id'])->on('exam_versions')->restrictOnDelete();
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### S08 — Ujian utama enam tipe soal

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/Student/MainExamEngineController.php`

``` text
L12: public function show(Request $r,MainExamEngineService $engine,int $session,?int $position=null): View|RedirectResponse
L15: return view('student.exam-sessions.main',['record'=>$engine->show($r->user(),$session,$r->session()->getId(),$r->userAgent(),$position)]);
L17: if ($r->expectsJson() || ($e instanceof HttpExceptionInterface && $e->getStatusCode()!==409)) throw $e;
L18: $progress=app(ExamSubmissionService::class)->progress($r->user(),$session,$r->session()->getId(),$r->userAgent());
L25: public function start(Request $r,int $session,MainExamEngineService $engine): RedirectResponse
L27: $engine->start($r->user(),$session,$r->session()->getId(),$r->userAgent(),$r->all());
L30: public function answer(Request $r,int $session,int $position,MainExamEngineService $engine): RedirectResponse
L32: $result=$engine->save($r->user(),$session,$position,$r->session()->getId(),$r->userAgent(),$r->all());
L35: public function sync(Request $r,int $session,int $position,MainExamEngineService $engine): JsonResponse
L37: return response()->json($engine->sync($r->user(),$session,$position,$r->session()->getId(),$r->userAgent(),$r->all()));
L39: public function media(Request $r,int $session,int $question,int $media,MainExamEngineService $engine): StreamedResponse
L40: { return $engine->media($r->user(),$session,$question,$media,$r->session()->getId(),$r->userAgent()); }
```

**Service/guard:** `app/Services/Exams/MainExamEngineService.php`

``` text
L6: use Illuminate\Validation\ValidationException;
L11: public function __construct(private readonly ExamAdmissionService $admission,
L14: private function context(User $actor,int $session,string $browser,?string $agent,Closure $callback): mixed
L22: private function input(array $input,array $rules): array
L25: throw ValidationException::withMessages(['request'=>'Data permintaan tidak valid.']);
L29: private function assertId(ExamAttempt $a,array $data): void
L30: { abort_unless((int)$data['attempt_id']===(int)$a->id,409,'Attempt sudah berubah. Muat ulang halaman.'); }
L31: private function active(ExamAttempt $a): void
L33: abort_unless($a->status===ExamAttempt::IN_PROGRESS && now('UTC') < $a->main_deadline_at,409,'Ujian belum dimulai atau waktu telah berakhir.');
L34: abort_if($a->blocked_at!==null,423,'Akses ujian diblokir. Hubungi pengawas.');
L36: private function position(ExamAttempt $a,$rows,?int $position,string $mode): int
L39: abort_unless($pos>=1 && $pos<=$rows->count(),404);
L40: abort_if($mode==='sequential' && $pos!==$a->current_position,409,'Navigasi ujian ini harus berurutan tanpa kembali.');
L43: public function start(User $actor,int $session,string $browser,?string $agent,array $input): array
L49: abort_if($a->blocked_at!==null,423,'Akses ujian diblokir. Hubungi pengawas.');
L53: abort_unless($a->status===ExamAttempt::PRACTICE_COMPLETED,409,'Selesaikan latihan terlebih dahulu.');
L59: throw ValidationException::withMessages(['session'=>'Waktu tersisa tidak cukup untuk seluruh ujian.']);
L68: public function show(User $actor,int $session,string $browser,?string $agent,?int $position=null): array
L71: abort_unless($a->status===ExamAttempt::IN_PROGRESS,409,'Ujian utama belum dimulai.');
L89: public function save(User $actor,int $session,int $position,string $browser,?string $agent,array $input): array
L95: abort_unless((int)$data['revision']===$a->main_revision,409,'Jawaban telah berubah. Muat ulang halaman.');
L99: throw ValidationException::withMessages(['action'=>'Ini soal terakhir.']);
L111: public function sync(User $actor,int $session,int $position,string $browser,?string $agent,array $input): array
L122: throw ValidationException::withMessages(['target'=>'Tujuan perpindahan tidak valid.']);
L132: $receipt=ExamMainSyncReceipt::query()->where('school_id',$a->school_id)
L135: abort_unless(hash_equals($receipt->fingerprint,$fingerprint),409,'Permintaan berbeda menggunakan referensi yang sama.');
L139: abort_unless((int)$data['revision']===$a->main_revision,409,'Jawaban telah berubah. Muat ulang halaman.');
L144: if ($pos===$rows->count()) throw ValidationException::withMessages(['action'=>'Ini soal terakhir.']);
L147: abort_unless($c['navigation_mode']==='free',409,'Navigasi ujian ini harus berurutan tanpa kembali.');
L149: abort_unless($destination>=1 && $destination<=$rows->count(),404);
L160: $receipt->school_id=$a->school_id; $receipt->exam_attempt_id=$a->id;
L165: private function canonical(mixed $value): mixed
L172: public function media(User $actor,int $session,int $question,int $media,string $browser,?string $agent): StreamedResponse
L177: abort_unless($q,404);
```

**Test kandidat:** `tests/Feature/MainExamEngineTest.php`

``` text
L239: public function test_main_requires_completed_practice_and_never_starts_from_get(): void
L248: public function test_expired_practice_requires_completion_first(): void
L257: public function test_main_timer_is_server_utc_and_separate_from_practice(): void
L266: public function test_start_retry_refresh_and_old_routes_do_not_reset_main(): void
L278: public function test_start_rejects_client_timer_and_wrong_attempt(): void
L286: public function test_insufficient_time_rolls_back_snapshot_and_timer(): void
L292: public function test_snapshot_failure_rolls_back_attempt(): void
L300: public function test_disabled_shuffle_preserves_assignment_and_option_order(): void
L308: public function test_enabled_shuffle_is_permutation_and_persists_per_attempt(): void
L333: public function test_corrupt_option_snapshot_fails_closed(): void
L340: public function test_corrupt_or_missing_assignment_snapshot_fails_closed(): void
L346: public function test_projection_has_one_question_and_no_answer_keys_or_practice(): void
L354: public function test_single_choice_saves_and_restores_by_stable_key(): void
L362: public function test_multiple_choice_normalizes_and_rejects_duplicates(): void
```

**Route kandidat:**

``` text
L737: Route::post('/{session}/ujian/mulai', [MainExamEngineController::class, 'start'])
L739: Route::post('/{session}/ujian/soal/{position}/jawaban', [MainExamEngineController::class, 'answer'])
L741: Route::post('/{session}/ujian/soal/{position}/sinkronisasi', [MainExamEngineController::class, 'sync'])
L743: Route::get('/{session}/ujian/soal/{question}/media/{media}', [MainExamEngineController::class, 'media'])
L752: Route::get('/{session}/ujian/{position?}', [MainExamEngineController::class, 'show'])
```

**Migration kandidat:**
`2026_12_04_094427_add_practice_engine_to_exam_attempts.php`,
`2026_12_04_083826_create_exam_attempts_and_admission_recoveries_tables.php`,
`2026_12_05_053904_add_main_exam_engine_to_exam_attempts.php`,
`2026_12_06_051207_add_supervisor_controls_to_exam_attempts.php`,
`2026_12_06_125838_add_answer_evaluation_to_exam_attempts_and_questions.php`

``` text
L9: Schema::table('exam_attempts', function (Blueprint $table) {
L16: Schema::create('exam_practice_answers', function (Blueprint $table) {
L24: $table->unique(['exam_attempt_id','question_version_id'],'epa_attempt_question_unique');
L25: $table->foreign(['school_id','exam_attempt_id'],'epa_attempt_fk')
L26: ->references(['school_id','id'])->on('exam_attempts')->restrictOnDelete();
L27: $table->foreign(['school_id','question_version_id'],'epa_question_fk')
L28: ->references(['school_id','id'])->on('question_versions')->restrictOnDelete();
L33: Schema::dropIfExists('exam_practice_answers');
L34: Schema::table('exam_attempts', function (Blueprint $table) {
```

``` text
L10: Schema::create('exam_attempts', function (Blueprint $table) {
L21: $table->unique(['exam_session_id','student_id','exam_version_id'], 'ea_student_exam_unique');
L22: $table->unique(['school_id','id'], 'ea_school_id_unique');
L23: $table->index(['school_id','student_id','status'], 'ea_student_idx');
L24: $table->foreign(['school_id','exam_session_id'], 'ea_session_fk')
L25: ->references(['school_id','id'])->on('exam_sessions')->restrictOnDelete();
L26: $table->foreign(['school_id','student_id'], 'ea_user_fk')
L27: ->references(['school_id','id'])->on('users')->restrictOnDelete();
L28: $table->foreign(['school_id','exam_version_id'], 'ea_version_fk')
L29: ->references(['school_id','id'])->on('exam_versions')->restrictOnDelete();
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### S09 — Timer server

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/Student/MainExamEngineController.php`

``` text
L12: public function show(Request $r,MainExamEngineService $engine,int $session,?int $position=null): View|RedirectResponse
L15: return view('student.exam-sessions.main',['record'=>$engine->show($r->user(),$session,$r->session()->getId(),$r->userAgent(),$position)]);
L17: if ($r->expectsJson() || ($e instanceof HttpExceptionInterface && $e->getStatusCode()!==409)) throw $e;
L18: $progress=app(ExamSubmissionService::class)->progress($r->user(),$session,$r->session()->getId(),$r->userAgent());
L25: public function start(Request $r,int $session,MainExamEngineService $engine): RedirectResponse
L27: $engine->start($r->user(),$session,$r->session()->getId(),$r->userAgent(),$r->all());
L30: public function answer(Request $r,int $session,int $position,MainExamEngineService $engine): RedirectResponse
L32: $result=$engine->save($r->user(),$session,$position,$r->session()->getId(),$r->userAgent(),$r->all());
L35: public function sync(Request $r,int $session,int $position,MainExamEngineService $engine): JsonResponse
L37: return response()->json($engine->sync($r->user(),$session,$position,$r->session()->getId(),$r->userAgent(),$r->all()));
L39: public function media(Request $r,int $session,int $question,int $media,MainExamEngineService $engine): StreamedResponse
L40: { return $engine->media($r->user(),$session,$question,$media,$r->session()->getId(),$r->userAgent()); }
```

**Service/guard:** `app/Services/Exams/MainExamClock.php`

``` text
L9: public function assertState(ExamAttempt $a,ExamSession $session,int $minutes): void
L12: abort_unless($a->main_started_at===null && $a->main_deadline_at===null
L18: abort_unless($a->submitted_at===null && $start && $deadline && $a->practice_finished_at
L26: public function assertLedger(ExamAttempt $a,int $minutes): void
L30: foreach(DB::table('exam_time_extensions')->where('school_id',$a->school_id)->where('exam_attempt_id',$a->id)->orderBy('id')->get() as $e){
L31: abort_unless($previous && $a->main_started_at,409,'Riwayat waktu tidak konsisten.');
L34: abort_unless($n>=1 && $n<=15 && $total<=30 && $total===(int)$e->total_after
L40: abort_unless($total===(int)($a->extra_minutes??0) && (!$previous || $previous->equalTo($a->main_deadline_at)),409,'Riwayat waktu tidak konsisten.');
```

**Test kandidat:** `tests/Feature/MainExamEngineTest.php`

``` text
L239: public function test_main_requires_completed_practice_and_never_starts_from_get(): void
L248: public function test_expired_practice_requires_completion_first(): void
L257: public function test_main_timer_is_server_utc_and_separate_from_practice(): void
L266: public function test_start_retry_refresh_and_old_routes_do_not_reset_main(): void
L278: public function test_start_rejects_client_timer_and_wrong_attempt(): void
L286: public function test_insufficient_time_rolls_back_snapshot_and_timer(): void
L292: public function test_snapshot_failure_rolls_back_attempt(): void
L300: public function test_disabled_shuffle_preserves_assignment_and_option_order(): void
L308: public function test_enabled_shuffle_is_permutation_and_persists_per_attempt(): void
L333: public function test_corrupt_option_snapshot_fails_closed(): void
L340: public function test_corrupt_or_missing_assignment_snapshot_fails_closed(): void
L346: public function test_projection_has_one_question_and_no_answer_keys_or_practice(): void
L354: public function test_single_choice_saves_and_restores_by_stable_key(): void
L362: public function test_multiple_choice_normalizes_and_rejects_duplicates(): void
```

**Route kandidat:**

``` text
L737: Route::post('/{session}/ujian/mulai', [MainExamEngineController::class, 'start'])
L739: Route::post('/{session}/ujian/soal/{position}/jawaban', [MainExamEngineController::class, 'answer'])
L741: Route::post('/{session}/ujian/soal/{position}/sinkronisasi', [MainExamEngineController::class, 'sync'])
L743: Route::get('/{session}/ujian/soal/{question}/media/{media}', [MainExamEngineController::class, 'media'])
L752: Route::get('/{session}/ujian/{position?}', [MainExamEngineController::class, 'show'])
```

**Migration kandidat:**
`2026_12_04_094427_add_practice_engine_to_exam_attempts.php`,
`2026_12_04_083826_create_exam_attempts_and_admission_recoveries_tables.php`,
`2026_12_05_053904_add_main_exam_engine_to_exam_attempts.php`,
`2026_12_06_051207_add_supervisor_controls_to_exam_attempts.php`,
`2026_12_06_125838_add_answer_evaluation_to_exam_attempts_and_questions.php`

``` text
L9: Schema::table('exam_attempts', function (Blueprint $table) {
L16: Schema::create('exam_practice_answers', function (Blueprint $table) {
L24: $table->unique(['exam_attempt_id','question_version_id'],'epa_attempt_question_unique');
L25: $table->foreign(['school_id','exam_attempt_id'],'epa_attempt_fk')
L26: ->references(['school_id','id'])->on('exam_attempts')->restrictOnDelete();
L27: $table->foreign(['school_id','question_version_id'],'epa_question_fk')
L28: ->references(['school_id','id'])->on('question_versions')->restrictOnDelete();
L33: Schema::dropIfExists('exam_practice_answers');
L34: Schema::table('exam_attempts', function (Blueprint $table) {
```

``` text
L10: Schema::create('exam_attempts', function (Blueprint $table) {
L21: $table->unique(['exam_session_id','student_id','exam_version_id'], 'ea_student_exam_unique');
L22: $table->unique(['school_id','id'], 'ea_school_id_unique');
L23: $table->index(['school_id','student_id','status'], 'ea_student_idx');
L24: $table->foreign(['school_id','exam_session_id'], 'ea_session_fk')
L25: ->references(['school_id','id'])->on('exam_sessions')->restrictOnDelete();
L26: $table->foreign(['school_id','student_id'], 'ea_user_fk')
L27: ->references(['school_id','id'])->on('users')->restrictOnDelete();
L28: $table->foreign(['school_id','exam_version_id'], 'ea_version_fk')
L29: ->references(['school_id','id'])->on('exam_versions')->restrictOnDelete();
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### S10 — Navigasi dan flag

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/Student/MainExamEngineController.php`

``` text
L12: public function show(Request $r,MainExamEngineService $engine,int $session,?int $position=null): View|RedirectResponse
L15: return view('student.exam-sessions.main',['record'=>$engine->show($r->user(),$session,$r->session()->getId(),$r->userAgent(),$position)]);
L17: if ($r->expectsJson() || ($e instanceof HttpExceptionInterface && $e->getStatusCode()!==409)) throw $e;
L18: $progress=app(ExamSubmissionService::class)->progress($r->user(),$session,$r->session()->getId(),$r->userAgent());
L25: public function start(Request $r,int $session,MainExamEngineService $engine): RedirectResponse
L27: $engine->start($r->user(),$session,$r->session()->getId(),$r->userAgent(),$r->all());
L30: public function answer(Request $r,int $session,int $position,MainExamEngineService $engine): RedirectResponse
L32: $result=$engine->save($r->user(),$session,$position,$r->session()->getId(),$r->userAgent(),$r->all());
L35: public function sync(Request $r,int $session,int $position,MainExamEngineService $engine): JsonResponse
L37: return response()->json($engine->sync($r->user(),$session,$position,$r->session()->getId(),$r->userAgent(),$r->all()));
L39: public function media(Request $r,int $session,int $question,int $media,MainExamEngineService $engine): StreamedResponse
L40: { return $engine->media($r->user(),$session,$question,$media,$r->session()->getId(),$r->userAgent()); }
```

**Service/guard:** `app/Services/Exams/MainExamEngineService.php`

``` text
L6: use Illuminate\Validation\ValidationException;
L11: public function __construct(private readonly ExamAdmissionService $admission,
L14: private function context(User $actor,int $session,string $browser,?string $agent,Closure $callback): mixed
L22: private function input(array $input,array $rules): array
L25: throw ValidationException::withMessages(['request'=>'Data permintaan tidak valid.']);
L29: private function assertId(ExamAttempt $a,array $data): void
L30: { abort_unless((int)$data['attempt_id']===(int)$a->id,409,'Attempt sudah berubah. Muat ulang halaman.'); }
L31: private function active(ExamAttempt $a): void
L33: abort_unless($a->status===ExamAttempt::IN_PROGRESS && now('UTC') < $a->main_deadline_at,409,'Ujian belum dimulai atau waktu telah berakhir.');
L34: abort_if($a->blocked_at!==null,423,'Akses ujian diblokir. Hubungi pengawas.');
L36: private function position(ExamAttempt $a,$rows,?int $position,string $mode): int
L39: abort_unless($pos>=1 && $pos<=$rows->count(),404);
L40: abort_if($mode==='sequential' && $pos!==$a->current_position,409,'Navigasi ujian ini harus berurutan tanpa kembali.');
L43: public function start(User $actor,int $session,string $browser,?string $agent,array $input): array
L49: abort_if($a->blocked_at!==null,423,'Akses ujian diblokir. Hubungi pengawas.');
L53: abort_unless($a->status===ExamAttempt::PRACTICE_COMPLETED,409,'Selesaikan latihan terlebih dahulu.');
L59: throw ValidationException::withMessages(['session'=>'Waktu tersisa tidak cukup untuk seluruh ujian.']);
L68: public function show(User $actor,int $session,string $browser,?string $agent,?int $position=null): array
L71: abort_unless($a->status===ExamAttempt::IN_PROGRESS,409,'Ujian utama belum dimulai.');
L89: public function save(User $actor,int $session,int $position,string $browser,?string $agent,array $input): array
L95: abort_unless((int)$data['revision']===$a->main_revision,409,'Jawaban telah berubah. Muat ulang halaman.');
L99: throw ValidationException::withMessages(['action'=>'Ini soal terakhir.']);
L111: public function sync(User $actor,int $session,int $position,string $browser,?string $agent,array $input): array
L122: throw ValidationException::withMessages(['target'=>'Tujuan perpindahan tidak valid.']);
L132: $receipt=ExamMainSyncReceipt::query()->where('school_id',$a->school_id)
L135: abort_unless(hash_equals($receipt->fingerprint,$fingerprint),409,'Permintaan berbeda menggunakan referensi yang sama.');
L139: abort_unless((int)$data['revision']===$a->main_revision,409,'Jawaban telah berubah. Muat ulang halaman.');
L144: if ($pos===$rows->count()) throw ValidationException::withMessages(['action'=>'Ini soal terakhir.']);
L147: abort_unless($c['navigation_mode']==='free',409,'Navigasi ujian ini harus berurutan tanpa kembali.');
L149: abort_unless($destination>=1 && $destination<=$rows->count(),404);
L160: $receipt->school_id=$a->school_id; $receipt->exam_attempt_id=$a->id;
L165: private function canonical(mixed $value): mixed
L172: public function media(User $actor,int $session,int $question,int $media,string $browser,?string $agent): StreamedResponse
L177: abort_unless($q,404);
```

**Test kandidat:** `tests/Feature/MainExamEngineTest.php`

``` text
L239: public function test_main_requires_completed_practice_and_never_starts_from_get(): void
L248: public function test_expired_practice_requires_completion_first(): void
L257: public function test_main_timer_is_server_utc_and_separate_from_practice(): void
L266: public function test_start_retry_refresh_and_old_routes_do_not_reset_main(): void
L278: public function test_start_rejects_client_timer_and_wrong_attempt(): void
L286: public function test_insufficient_time_rolls_back_snapshot_and_timer(): void
L292: public function test_snapshot_failure_rolls_back_attempt(): void
L300: public function test_disabled_shuffle_preserves_assignment_and_option_order(): void
L308: public function test_enabled_shuffle_is_permutation_and_persists_per_attempt(): void
L333: public function test_corrupt_option_snapshot_fails_closed(): void
L340: public function test_corrupt_or_missing_assignment_snapshot_fails_closed(): void
L346: public function test_projection_has_one_question_and_no_answer_keys_or_practice(): void
L354: public function test_single_choice_saves_and_restores_by_stable_key(): void
L362: public function test_multiple_choice_normalizes_and_rejects_duplicates(): void
```

**Route kandidat:**

``` text
L737: Route::post('/{session}/ujian/mulai', [MainExamEngineController::class, 'start'])
L739: Route::post('/{session}/ujian/soal/{position}/jawaban', [MainExamEngineController::class, 'answer'])
L741: Route::post('/{session}/ujian/soal/{position}/sinkronisasi', [MainExamEngineController::class, 'sync'])
L743: Route::get('/{session}/ujian/soal/{question}/media/{media}', [MainExamEngineController::class, 'media'])
L752: Route::get('/{session}/ujian/{position?}', [MainExamEngineController::class, 'show'])
```

**Migration kandidat:**
`2026_12_04_094427_add_practice_engine_to_exam_attempts.php`,
`2026_12_04_083826_create_exam_attempts_and_admission_recoveries_tables.php`,
`2026_12_05_053904_add_main_exam_engine_to_exam_attempts.php`,
`2026_12_06_051207_add_supervisor_controls_to_exam_attempts.php`,
`2026_12_06_125838_add_answer_evaluation_to_exam_attempts_and_questions.php`

``` text
L9: Schema::table('exam_attempts', function (Blueprint $table) {
L16: Schema::create('exam_practice_answers', function (Blueprint $table) {
L24: $table->unique(['exam_attempt_id','question_version_id'],'epa_attempt_question_unique');
L25: $table->foreign(['school_id','exam_attempt_id'],'epa_attempt_fk')
L26: ->references(['school_id','id'])->on('exam_attempts')->restrictOnDelete();
L27: $table->foreign(['school_id','question_version_id'],'epa_question_fk')
L28: ->references(['school_id','id'])->on('question_versions')->restrictOnDelete();
L33: Schema::dropIfExists('exam_practice_answers');
L34: Schema::table('exam_attempts', function (Blueprint $table) {
```

``` text
L10: Schema::create('exam_attempts', function (Blueprint $table) {
L21: $table->unique(['exam_session_id','student_id','exam_version_id'], 'ea_student_exam_unique');
L22: $table->unique(['school_id','id'], 'ea_school_id_unique');
L23: $table->index(['school_id','student_id','status'], 'ea_student_idx');
L24: $table->foreign(['school_id','exam_session_id'], 'ea_session_fk')
L25: ->references(['school_id','id'])->on('exam_sessions')->restrictOnDelete();
L26: $table->foreign(['school_id','student_id'], 'ea_user_fk')
L27: ->references(['school_id','id'])->on('users')->restrictOnDelete();
L28: $table->foreign(['school_id','exam_version_id'], 'ea_version_fk')
L29: ->references(['school_id','id'])->on('exam_versions')->restrictOnDelete();
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### S11 — Autosave dan idempotensi

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/Student/MainExamEngineController.php`

``` text
L12: public function show(Request $r,MainExamEngineService $engine,int $session,?int $position=null): View|RedirectResponse
L15: return view('student.exam-sessions.main',['record'=>$engine->show($r->user(),$session,$r->session()->getId(),$r->userAgent(),$position)]);
L17: if ($r->expectsJson() || ($e instanceof HttpExceptionInterface && $e->getStatusCode()!==409)) throw $e;
L18: $progress=app(ExamSubmissionService::class)->progress($r->user(),$session,$r->session()->getId(),$r->userAgent());
L25: public function start(Request $r,int $session,MainExamEngineService $engine): RedirectResponse
L27: $engine->start($r->user(),$session,$r->session()->getId(),$r->userAgent(),$r->all());
L30: public function answer(Request $r,int $session,int $position,MainExamEngineService $engine): RedirectResponse
L32: $result=$engine->save($r->user(),$session,$position,$r->session()->getId(),$r->userAgent(),$r->all());
L35: public function sync(Request $r,int $session,int $position,MainExamEngineService $engine): JsonResponse
L37: return response()->json($engine->sync($r->user(),$session,$position,$r->session()->getId(),$r->userAgent(),$r->all()));
L39: public function media(Request $r,int $session,int $question,int $media,MainExamEngineService $engine): StreamedResponse
L40: { return $engine->media($r->user(),$session,$question,$media,$r->session()->getId(),$r->userAgent()); }
```

**Service/guard:** `app/Services/Exams/MainExamEngineService.php`

``` text
L6: use Illuminate\Validation\ValidationException;
L11: public function __construct(private readonly ExamAdmissionService $admission,
L14: private function context(User $actor,int $session,string $browser,?string $agent,Closure $callback): mixed
L22: private function input(array $input,array $rules): array
L25: throw ValidationException::withMessages(['request'=>'Data permintaan tidak valid.']);
L29: private function assertId(ExamAttempt $a,array $data): void
L30: { abort_unless((int)$data['attempt_id']===(int)$a->id,409,'Attempt sudah berubah. Muat ulang halaman.'); }
L31: private function active(ExamAttempt $a): void
L33: abort_unless($a->status===ExamAttempt::IN_PROGRESS && now('UTC') < $a->main_deadline_at,409,'Ujian belum dimulai atau waktu telah berakhir.');
L34: abort_if($a->blocked_at!==null,423,'Akses ujian diblokir. Hubungi pengawas.');
L36: private function position(ExamAttempt $a,$rows,?int $position,string $mode): int
L39: abort_unless($pos>=1 && $pos<=$rows->count(),404);
L40: abort_if($mode==='sequential' && $pos!==$a->current_position,409,'Navigasi ujian ini harus berurutan tanpa kembali.');
L43: public function start(User $actor,int $session,string $browser,?string $agent,array $input): array
L49: abort_if($a->blocked_at!==null,423,'Akses ujian diblokir. Hubungi pengawas.');
L53: abort_unless($a->status===ExamAttempt::PRACTICE_COMPLETED,409,'Selesaikan latihan terlebih dahulu.');
L59: throw ValidationException::withMessages(['session'=>'Waktu tersisa tidak cukup untuk seluruh ujian.']);
L68: public function show(User $actor,int $session,string $browser,?string $agent,?int $position=null): array
L71: abort_unless($a->status===ExamAttempt::IN_PROGRESS,409,'Ujian utama belum dimulai.');
L89: public function save(User $actor,int $session,int $position,string $browser,?string $agent,array $input): array
L95: abort_unless((int)$data['revision']===$a->main_revision,409,'Jawaban telah berubah. Muat ulang halaman.');
L99: throw ValidationException::withMessages(['action'=>'Ini soal terakhir.']);
L111: public function sync(User $actor,int $session,int $position,string $browser,?string $agent,array $input): array
L122: throw ValidationException::withMessages(['target'=>'Tujuan perpindahan tidak valid.']);
L132: $receipt=ExamMainSyncReceipt::query()->where('school_id',$a->school_id)
L135: abort_unless(hash_equals($receipt->fingerprint,$fingerprint),409,'Permintaan berbeda menggunakan referensi yang sama.');
L139: abort_unless((int)$data['revision']===$a->main_revision,409,'Jawaban telah berubah. Muat ulang halaman.');
L144: if ($pos===$rows->count()) throw ValidationException::withMessages(['action'=>'Ini soal terakhir.']);
L147: abort_unless($c['navigation_mode']==='free',409,'Navigasi ujian ini harus berurutan tanpa kembali.');
L149: abort_unless($destination>=1 && $destination<=$rows->count(),404);
L160: $receipt->school_id=$a->school_id; $receipt->exam_attempt_id=$a->id;
L165: private function canonical(mixed $value): mixed
L172: public function media(User $actor,int $session,int $question,int $media,string $browser,?string $agent): StreamedResponse
L177: abort_unless($q,404);
```

**Test kandidat:** `tests/Feature/ExamAutosaveTest.php`

``` text
L248: public function test_page_has_autosave_and_manual_fallback_without_private_data(): void
L256: public function test_sync_acknowledges_only_committed_answer_and_flag(): void
L269: public function test_retry_same_request_does_not_write_again(): void
L278: public function test_same_id_with_changed_payload_is_conflict(): void
L286: public function test_stale_new_request_cannot_overwrite(): void
L293: public function test_old_ack_exposes_current_revision_without_reapplying(): void
L300: public function test_sequential_next_retry_works_after_position_advanced(): void
L310: public function test_sequential_go_and_skip_are_rejected(): void
L317: public function test_free_navigation_saves_answer_flag_and_resume_position_together(): void
L327: public function test_invalid_destination_rolls_back_everything(): void
L333: public function test_last_question_next_does_not_submit_or_save(): void
L339: public function test_flag_blank_answer_and_unflag_without_counting_as_answered(): void
L346: public function test_invalid_request_id_missing_answer_and_protected_fields_rejected(): void
L356: public function test_invalid_option_does_not_consume_request_id_or_revision(): void
```

**Route kandidat:**

``` text
L737: Route::post('/{session}/ujian/mulai', [MainExamEngineController::class, 'start'])
L739: Route::post('/{session}/ujian/soal/{position}/jawaban', [MainExamEngineController::class, 'answer'])
L741: Route::post('/{session}/ujian/soal/{position}/sinkronisasi', [MainExamEngineController::class, 'sync'])
L743: Route::get('/{session}/ujian/soal/{question}/media/{media}', [MainExamEngineController::class, 'media'])
L752: Route::get('/{session}/ujian/{position?}', [MainExamEngineController::class, 'show'])
```

**Migration kandidat:**
`2026_12_04_094427_add_practice_engine_to_exam_attempts.php`,
`2026_12_04_083826_create_exam_attempts_and_admission_recoveries_tables.php`,
`2026_12_05_053904_add_main_exam_engine_to_exam_attempts.php`,
`2026_12_06_051207_add_supervisor_controls_to_exam_attempts.php`,
`2026_12_06_125838_add_answer_evaluation_to_exam_attempts_and_questions.php`

``` text
L9: Schema::table('exam_attempts', function (Blueprint $table) {
L16: Schema::create('exam_practice_answers', function (Blueprint $table) {
L24: $table->unique(['exam_attempt_id','question_version_id'],'epa_attempt_question_unique');
L25: $table->foreign(['school_id','exam_attempt_id'],'epa_attempt_fk')
L26: ->references(['school_id','id'])->on('exam_attempts')->restrictOnDelete();
L27: $table->foreign(['school_id','question_version_id'],'epa_question_fk')
L28: ->references(['school_id','id'])->on('question_versions')->restrictOnDelete();
L33: Schema::dropIfExists('exam_practice_answers');
L34: Schema::table('exam_attempts', function (Blueprint $table) {
```

``` text
L10: Schema::create('exam_attempts', function (Blueprint $table) {
L21: $table->unique(['exam_session_id','student_id','exam_version_id'], 'ea_student_exam_unique');
L22: $table->unique(['school_id','id'], 'ea_school_id_unique');
L23: $table->index(['school_id','student_id','status'], 'ea_student_idx');
L24: $table->foreign(['school_id','exam_session_id'], 'ea_session_fk')
L25: ->references(['school_id','id'])->on('exam_sessions')->restrictOnDelete();
L26: $table->foreign(['school_id','student_id'], 'ea_user_fk')
L27: ->references(['school_id','id'])->on('users')->restrictOnDelete();
L28: $table->foreign(['school_id','exam_version_id'], 'ea_version_fk')
L29: ->references(['school_id','id'])->on('exam_versions')->restrictOnDelete();
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### S12 — Heartbeat dan reconnect

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/Student/StudentExamHeartbeatController.php`

``` text
L8: public function beat(Request $r,int $session,ExamHeartbeatService $service): JsonResponse
L10: return response()->json($service->beat($r->user(),$session,$r->session()->getId(),$r->userAgent(),$r->all()))
```

**Service/guard:** `app/Services/Exams/ExamHeartbeatService.php`

``` text
L5: use Illuminate\Validation\ValidationException;
L8: public function __construct(private readonly ExamAdmissionService $admission,private readonly ExamAttemptService $attempts) {}
L9: public function beat(User $actor,int $session,string $browser,?string $agent,array $input): array
L11: if(array_diff(array_keys($input),['attempt_id','_token'])!==[]) throw ValidationException::withMessages(['request'=>'Data permintaan tidak valid.']);
L15: abort_unless((int)$a->id===(int)$d['attempt_id'] && in_array($a->status,[ExamAttempt::PRACTICE,ExamAttempt::IN_PROGRESS],true),409,'Pengerjaan tidak aktif.');
L19: abort_unless($deadline && $now<$deadline,409,'Waktu pengerjaan telah berakhir.');
L22: ['school_id'=>$a->school_id,'binding_hash'=>$hash,'seen_at'=>$now]);
```

**Test kandidat:** `tests/Feature/ExamMonitoringTest.php`

``` text
L308: public function test_admin_lists_scheduled_sessions_not_drafts(): void
L315: public function test_assigned_teacher_can_list_view_poll_and_view_detail(): void
L323: public function test_unassigned_teacher_cannot_access_any_session_endpoint(): void
L331: public function test_student_cannot_open_staff_monitoring_routes(): void
L340: public function test_foreign_school_staff_cannot_list_or_access_session(): void
L349: public function test_non_roster_student_cannot_be_accessed_by_detail_id(): void
L354: public function test_roster_includes_students_without_grant_or_attempt(): void
L361: public function test_admission_without_preparation_is_not_started_with_admitted_flag(): void
L367: public function test_prepared_attempt_has_no_running_countdown(): void
L372: public function test_practice_counts_saved_practice_answers_only(): void
L381: public function test_completed_practice_is_not_completed_exam(): void
L387: public function test_main_counts_answers_flags_and_remaining_time(): void
L394: public function test_due_main_is_not_complete_until_worker_commits(): void
L400: public function test_blocked_state_and_security_counter_visible(): void
```

**Route kandidat:**

``` text
L747: Route::post('/{session}/heartbeat', [StudentExamHeartbeatController::class, 'beat'])->whereNumber('session')->middleware('throttle:12,1,exam-heartbeat')->name('heartbeat');
```

**Migration kandidat:**
`2026_12_04_094427_add_practice_engine_to_exam_attempts.php`,
`2026_12_04_083826_create_exam_attempts_and_admission_recoveries_tables.php`,
`2026_12_05_053904_add_main_exam_engine_to_exam_attempts.php`,
`2026_12_06_051207_add_supervisor_controls_to_exam_attempts.php`,
`2026_12_06_125838_add_answer_evaluation_to_exam_attempts_and_questions.php`

``` text
L9: Schema::table('exam_attempts', function (Blueprint $table) {
L16: Schema::create('exam_practice_answers', function (Blueprint $table) {
L24: $table->unique(['exam_attempt_id','question_version_id'],'epa_attempt_question_unique');
L25: $table->foreign(['school_id','exam_attempt_id'],'epa_attempt_fk')
L26: ->references(['school_id','id'])->on('exam_attempts')->restrictOnDelete();
L27: $table->foreign(['school_id','question_version_id'],'epa_question_fk')
L28: ->references(['school_id','id'])->on('question_versions')->restrictOnDelete();
L33: Schema::dropIfExists('exam_practice_answers');
L34: Schema::table('exam_attempts', function (Blueprint $table) {
```

``` text
L10: Schema::create('exam_attempts', function (Blueprint $table) {
L21: $table->unique(['exam_session_id','student_id','exam_version_id'], 'ea_student_exam_unique');
L22: $table->unique(['school_id','id'], 'ea_school_id_unique');
L23: $table->index(['school_id','student_id','status'], 'ea_student_idx');
L24: $table->foreign(['school_id','exam_session_id'], 'ea_session_fk')
L25: ->references(['school_id','id'])->on('exam_sessions')->restrictOnDelete();
L26: $table->foreign(['school_id','student_id'], 'ea_user_fk')
L27: ->references(['school_id','id'])->on('users')->restrictOnDelete();
L28: $table->foreign(['school_id','exam_version_id'], 'ea_version_fk')
L29: ->references(['school_id','id'])->on('exam_versions')->restrictOnDelete();
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### S13 — Pelanggaran dan toleransi

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/Student/StudentExamSecurityController.php`

``` text
L8: public function report(Request $r,int $session,ExamSecurityService $service): JsonResponse
L9: { return response()->json($service->report($r->user(),$session,$r->session()->getId(),$r->userAgent(),$r->all())); }
```

**Service/guard:** `app/Services/Exams/ExamSecurityService.php`

``` text
L6: use Illuminate\Validation\ValidationException;
L9: public function __construct(private readonly ExamAdmissionService $admission,private readonly ExamAttemptService $attempts) {}
L10: public static function tolerance(ExamAttempt $a): int
L14: abort_unless(is_int($n)&&$n>=0&&$n<=20&&($c['fullscreen_required']??null)===true,409,'Aturan pengawasan tidak konsisten.');
L17: public static function state(ExamAttempt $a): array
L22: private function input(array $input,array $rules): array
L25: throw ValidationException::withMessages(['request'=>'Data permintaan tidak valid.']);
L28: private function event(ExamAttempt $a,User $actor,?string $id,string $kind,bool $counted,?string $reason=null): void
L31: $e->forceFill(['school_id'=>$a->school_id,'exam_attempt_id'=>$a->id,'actor_id'=>$actor->id,
L37: public function report(User $actor,int $session,string $browser,?string $agent,array $input): array
L44: abort_unless((int)$d['attempt_id']===(int)$a->id&&$a->status===ExamAttempt::IN_PROGRESS&&now('UTC')<$a->main_deadline_at,409,'Ujian tidak aktif.');
L47: abort_unless((int)$d['epoch']===$a->security_epoch,409,'Akses telah berubah. Muat ulang halaman.');
L48: $prior=ExamSecurityEvent::query()->where('school_id',$a->school_id)->where('exam_attempt_id',$a->id)->where('event_id',$d['event_id'])->first();
L50: abort_unless($prior->kind===$d['kind']&&$prior->security_epoch===$a->security_epoch,409,'Referensi pelanggaran tidak sesuai.');
L67: private function staff(User $actor): void
L69: abort_unless(($actor->isAdmin()||$actor->isTeacher())&&$actor->canAccessSchool(),403);
L70: abort_unless(config('app.timezone')==='UTC'&&date_default_timezone_get()==='UTC',503);
L72: private function visible(User $actor): Builder
L75: return ExamAttempt::query()->where('school_id',$actor->school_id)->whereHas('session',function($q)use($actor){
L76: $q->where('school_id',$actor->school_id);
L77: if($actor->isTeacher()) $q->whereHas('supervisors',fn($s)=>$s->where('users.id',$actor->id)->where('users.school_id',$actor->school_id));
L80: public function listing(User $actor): array
L86: public function history(User $actor,int $attempt): array
L89: return ['attempt'=>$a,'events'=>ExamSecurityEvent::query()->where('school_id',$a->school_id)->where('exam_attempt_id',$a->id)->with('actor')->latest('id')->paginate(30)];
L91: private function activeStaffAttempt(User $actor,int $attempt,\Closure $callback): ExamAttempt
L94: return DB::transaction(function()use($actor,$attempt,$callback){
L95: $school=School::query()->lockForUpdate()->findOrFail($actor->school_id);
L97: $a=$this->visible($fresh)->lockForUpdate()->findOrFail($attempt); $s=$a->session;
L98: abort_unless($s->status==='scheduled' && $a->status===ExamAttempt::IN_PROGRESS && $a->main_deadline_at && now('UTC')<$a->main_deadline_at && now('UTC')<$s->ends_at,409,'Ujian tidak aktif.');
L99: $row=$s->exams()->where('school_id',$a->school_id)->where('exam_version_id',$a->exam_version_id)->with('examVersion')->firstOrFail();
L100: abort_unless($row->planned_revision===$a->planned_revision && $row->examVersion->draft_revision===$a->planned_revision && $row->examVersion->status==='published' && $row->examVersion->published_at!==null,409,'Versi ujian tidak konsisten.');
L102: abort_unless($student->isStudent() && $s->participants()->where('school_id',$a->school_id)->where('student_id',$a->student_id)->exists(),409,'Peserta tidak sesuai jadwal.');
L104: abort_unless((int)$current->id===(int)$a->id,409,'Urutan ujian tidak sesuai.');
L110: public function manualBlock(User $actor,int $attempt,array $input): ExamAttempt
L113: $reason=trim($d['reason']); if($reason==='') throw ValidationException::withMessages(['reason'=>'Alasan wajib diisi.']);
```

**Test kandidat:** `tests/Feature/ExamSecurityTest.php`

``` text
L270: public function test_main_page_has_fullscreen_gate_and_published_tolerance(): void
L277: public function test_first_report_is_counted_and_uses_server_time(): void
L283: public function test_same_event_id_replayed_without_increment(): void
L290: public function test_event_id_reuse_with_different_kind_is_rejected(): void
L296: public function test_clustered_fullscreen_and_visibility_are_deduplicated(): void
L302: public function test_suppressed_event_retry_never_becomes_counted(): void
L308: public function test_boundary_three_seconds_counts_new_report(): void
L313: public function test_tolerance_two_blocks_third_not_second(): void
L321: public function test_zero_tolerance_blocks_first_and_more_events_do_not_increment(): void
L327: public function test_block_hides_questions_and_keeps_deadline(): void
L334: public function test_block_rejects_manual_sync_and_start_retry(): void
L342: public function test_block_rejects_media_before_lookup(): void
L347: public function test_block_rejects_receipt_replay_and_preserves_answer_flag_position(): void
L355: public function test_report_strict_payload_and_network_not_violation(): void
```

**Route kandidat:**

``` text
L745: Route::post('/{session}/ujian/pengawasan/laporan', [StudentExamSecurityController::class, 'report'])
```

**Migration kandidat:**
`2026_12_04_094427_add_practice_engine_to_exam_attempts.php`,
`2026_12_04_083826_create_exam_attempts_and_admission_recoveries_tables.php`,
`2026_12_05_053904_add_main_exam_engine_to_exam_attempts.php`,
`2026_12_06_051207_add_supervisor_controls_to_exam_attempts.php`,
`2026_12_06_125838_add_answer_evaluation_to_exam_attempts_and_questions.php`

``` text
L9: Schema::table('exam_attempts', function (Blueprint $table) {
L16: Schema::create('exam_practice_answers', function (Blueprint $table) {
L24: $table->unique(['exam_attempt_id','question_version_id'],'epa_attempt_question_unique');
L25: $table->foreign(['school_id','exam_attempt_id'],'epa_attempt_fk')
L26: ->references(['school_id','id'])->on('exam_attempts')->restrictOnDelete();
L27: $table->foreign(['school_id','question_version_id'],'epa_question_fk')
L28: ->references(['school_id','id'])->on('question_versions')->restrictOnDelete();
L33: Schema::dropIfExists('exam_practice_answers');
L34: Schema::table('exam_attempts', function (Blueprint $table) {
```

``` text
L10: Schema::create('exam_attempts', function (Blueprint $table) {
L21: $table->unique(['exam_session_id','student_id','exam_version_id'], 'ea_student_exam_unique');
L22: $table->unique(['school_id','id'], 'ea_school_id_unique');
L23: $table->index(['school_id','student_id','status'], 'ea_student_idx');
L24: $table->foreign(['school_id','exam_session_id'], 'ea_session_fk')
L25: ->references(['school_id','id'])->on('exam_sessions')->restrictOnDelete();
L26: $table->foreign(['school_id','student_id'], 'ea_user_fk')
L27: ->references(['school_id','id'])->on('users')->restrictOnDelete();
L28: $table->foreign(['school_id','exam_version_id'], 'ea_version_fk')
L29: ->references(['school_id','id'])->on('exam_versions')->restrictOnDelete();
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### S14 — Pemulihan akses

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/Student/StudentRecoveryController.php`

``` text
L13: public function show(Request $request,int $session,ExamAdmissionService $admission,ExamRecoveryService $recovery): View|RedirectResponse
L15: $record=$admission->detail($request->user(),$session,$request->session()->getId());
L17: abort_unless($record['admission']==='other_browser',403);
L19: return view('student.exam-sessions.recovery',['record'=>$record,'requests'=>$recovery->studentHistory(
L20: $request->user(),$session,$request->session()->getId(),$request->userAgent())]);
L22: if ($request->expectsJson()) throw $e;
L23: return redirect()->route('student.exam-sessions.show',$session)->withErrors($e->errors());
L26: public function store(Request $request,int $session,ExamRecoveryService $recovery): RedirectResponse
L29: $recovery->request($request->user(),$session,$request->session()->getId(),$request->userAgent(),$request->all());
L31: if ($request->expectsJson()) throw $e;
L32: return redirect()->route('student.exam-sessions.recovery',$session)->withErrors($e->errors());
```

**Service/guard:** `app/Services/Exams/ExamRecoveryService.php`

``` text
L10: use Illuminate\Validation\ValidationException;
L14: public function __construct(private readonly ExamAdmissionService $admission,
L17: private function reason(array $input,bool $staff=false): string
L21: throw ValidationException::withMessages(['request'=>'Data permintaan tidak valid.']);
L27: if ($reason==='') throw ValidationException::withMessages(['reason'=>'Alasan wajib diisi.']);
L31: private function assertRecoverable(User $student,ExamSession $session,int $minutes): void
L38: private function queue(ExamSessionAdmission $grant): Builder
L40: return ExamAdmissionRecovery::query()->where('school_id',$grant->school_id)
L44: public function request(User $student,int $id,string $browser,?string $agent,array $input): ExamAdmissionRecovery
L55: throw ValidationException::withMessages(['reason'=>'Terlalu banyak permintaan aktif. Hubungi pengawas.']);
L58: $r->school_id=$grant->school_id;
L72: public function studentHistory(User $student,int $id,string $browser,?string $agent): array
L83: private function staff(User $actor): void
L85: abort_unless(($actor->isAdmin() || $actor->isTeacher()) && $actor->canAccessSchool(),403);
L86: abort_unless(config('app.timezone')==='UTC' && date_default_timezone_get()==='UTC',503);
L89: private function visible(User $actor): Builder
L92: return ExamAdmissionRecovery::query()->where('school_id',$actor->school_id)
L94: $q->where('school_id',$actor->school_id);
L96: ->where('users.school_id',$actor->school_id));
L99: private function mutate(User $actor,Closure $callback): mixed
L102: return DB::transaction(function() use ($actor,$callback) {
L103: $school=School::query()->lockForUpdate()->findOrFail($actor->school_id);
L110: public function listing(User $actor): LengthAwarePaginator
L117: public function decide(User $actor,int $id,array $input,bool $approve): ExamAdmissionRecovery
L121: $r=$this->visible($actor)->lockForUpdate()->findOrFail($id);
L122: abort_unless($r->effectiveStatus()==='pending',409,'Permintaan tidak lagi aktif.');
L123: $grant=ExamSessionAdmission::query()->where('school_id',$actor->school_id)
L124: ->lockForUpdate()->findOrFail($r->exam_session_admission_id);
L125: abort_unless(hash_equals($grant->browser_hash,$r->from_browser_hash)
L127: $session=ExamSession::query()->where('school_id',$actor->school_id)->lockForUpdate()->findOrFail($grant->exam_session_id);
L128: abort_unless($session->status==='scheduled' && now('UTC') >= $session->starts_at && now('UTC') < $session->ends_at,409,
```

**Test kandidat:** `tests/Feature/ExamAttemptRecoveryTest.php`

``` text
L189: public function test_preparation_link_and_attempt_page_require_grant(): void
L198: public function test_prepare_pins_version_and_never_starts_timer(): void
L211: public function test_get_never_creates_attempt_and_output_has_no_question_content(): void
L220: public function test_repeated_prepare_and_token_rotation_keep_attempt(): void
L229: public function test_client_cannot_choose_version_or_status_and_must_confirm(): void
L237: public function test_first_exam_selected_and_later_exam_locked(): void
L265: public function test_new_version_of_package_does_not_replace_pinned_attempt(): void
L281: public function test_attempt_rechecks_remaining_time_and_license(): void
L291: public function test_other_browser_cannot_prepare_or_read_attempt(): void
L299: public function test_attempt_scope_other_student_and_staff(): void
L306: public function test_recovery_requires_existing_grant_and_different_browser(): void
L314: public function test_recovery_request_is_bound_and_idempotent_without_transfer(): void
L328: public function test_recovery_status_is_visible_only_to_requesting_browser(): void
L336: public function test_admin_approval_transfers_grant_and_keeps_prepared_attempt(): void
```

**Route kandidat:**

``` text
L756: Route::get('/{session}/pemulihan', [StudentRecoveryController::class, 'show'])
L758: Route::post('/{session}/pemulihan', [StudentRecoveryController::class, 'store'])
```

**Migration kandidat:**
`2026_12_04_094427_add_practice_engine_to_exam_attempts.php`,
`2026_12_04_083826_create_exam_attempts_and_admission_recoveries_tables.php`,
`2026_12_05_053904_add_main_exam_engine_to_exam_attempts.php`,
`2026_12_06_051207_add_supervisor_controls_to_exam_attempts.php`,
`2026_12_06_125838_add_answer_evaluation_to_exam_attempts_and_questions.php`

``` text
L9: Schema::table('exam_attempts', function (Blueprint $table) {
L16: Schema::create('exam_practice_answers', function (Blueprint $table) {
L24: $table->unique(['exam_attempt_id','question_version_id'],'epa_attempt_question_unique');
L25: $table->foreign(['school_id','exam_attempt_id'],'epa_attempt_fk')
L26: ->references(['school_id','id'])->on('exam_attempts')->restrictOnDelete();
L27: $table->foreign(['school_id','question_version_id'],'epa_question_fk')
L28: ->references(['school_id','id'])->on('question_versions')->restrictOnDelete();
L33: Schema::dropIfExists('exam_practice_answers');
L34: Schema::table('exam_attempts', function (Blueprint $table) {
```

``` text
L10: Schema::create('exam_attempts', function (Blueprint $table) {
L21: $table->unique(['exam_session_id','student_id','exam_version_id'], 'ea_student_exam_unique');
L22: $table->unique(['school_id','id'], 'ea_school_id_unique');
L23: $table->index(['school_id','student_id','status'], 'ea_student_idx');
L24: $table->foreign(['school_id','exam_session_id'], 'ea_session_fk')
L25: ->references(['school_id','id'])->on('exam_sessions')->restrictOnDelete();
L26: $table->foreign(['school_id','student_id'], 'ea_user_fk')
L27: ->references(['school_id','id'])->on('users')->restrictOnDelete();
L28: $table->foreign(['school_id','exam_version_id'], 'ea_version_fk')
L29: ->references(['school_id','id'])->on('exam_versions')->restrictOnDelete();
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### S15 — Submit manual dan timeout

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/Student/ExamSubmissionController.php`

``` text
L10: public function submit(Request $r,int $session,ExamSubmissionService $service): JsonResponse|RedirectResponse
L12: try { $ack=$service->submit($r->user(),$session,$r->session()->getId(),$r->userAgent(),$r->all()); }
L14: if($r->expectsJson()) throw $e;
L15: return redirect()->route('student.exam-sessions.completion',$session)->withErrors($e->errors());
L18: return $r->expectsJson()?response()->json($ack+['redirect_url'=>$url]):redirect()->to($url);
L20: public function completion(Request $r,int $session,ExamSubmissionService $service): View
L22: return view('student.exam-sessions.completion',['record'=>$service->progress($r->user(),$session,$r->session()->getId(),$r->userAgent())]);
```

**Service/guard:** `app/Services/Exams/ExamSubmissionService.php`

``` text
L6: use Illuminate\Validation\ValidationException;
L11: public function __construct(
L20: private function utc(): void
L22: abort_unless(config('app.timezone') === 'UTC' && date_default_timezone_get() === 'UTC', 503, 'Konfigurasi waktu server belum sesuai.');
L26: public static function manualThreshold(ExamAttempt $a): int
L32: abort_unless(is_int($duration) && $duration >= 1 && $duration <= 480
L36: abort_unless($extra >= 0 && $extra <= 30, 409, 'Tambahan waktu tidak konsisten.');
L41: private function row(ExamAttempt $a, ExamSession $s)
L43: abort_unless((int) $a->school_id === (int) $s->school_id && (int) $a->exam_session_id === (int) $s->id && $s->status === 'scheduled', 409, 'Referensi sesi tidak konsisten.');
L44: $row = $s->exams()->where('school_id', $s->school_id)->where('exam_version_id', $a->exam_version_id)->with('examVersion')->firstOrFail();
L46: abort_unless((int) $v->school_id === (int) $s->school_id && $v->status === 'published' && $v->published_at !== null
L54: private function finalizeMain(
L86: private function ack(ExamAttempt $a): array
L91: public function submit(User $actor, int $session, string $browser, ?string $agent, array $input): array
L100: throw ValidationException::withMessages(['request' => 'Data permintaan tidak valid.']);
L102: return $this->admission->withBoundCompletion($actor, $session, $browser, $agent, function (User $actor, ExamSession $s) use ($d) {
L103: $a = ExamAttempt::query()->where('school_id', $actor->school_id)->where('exam_session_id', $s->id)
L104: ->where('student_id', $actor->id)->lockForUpdate()->findOrFail($d['attempt_id']);
L108: abort_unless($a->status === ExamAttempt::IN_PROGRESS, 409, 'Ujian utama belum dimulai.');
L115: abort_unless($d['intent'] === 'manual', 409, 'Waktu ujian belum berakhir.');
L116: abort_if($a->blocked_at !== null, 423, 'Akses ujian diblokir. Hubungi pengawas.');
L117: abort_unless((int) $d['revision'] === $a->main_revision, 409, 'Jawaban telah berubah. Muat ulang halaman.');
L120: abort_unless((int) $current->id === (int) $a->id, 409, 'Urutan ujian tidak sesuai.');
L125: throw ValidationException::withMessages(['submit' => 'Waktu pengumpulan belum tersedia.']);
L134: public function finalizeDue(int $schoolId, int $attemptId): ?string
L137: return DB::transaction(function () use ($schoolId, $attemptId) {
L138: School::query()->lockForUpdate()->findOrFail($schoolId);
L139: $a = ExamAttempt::query()->where('school_id', $schoolId)->lockForUpdate()->findOrFail($attemptId);
L143: abort_unless($deadline, 409, 'Deadline attempt aktif tidak tersedia.');
L146: $s = ExamSession::query()->where('school_id', $schoolId)->lockForUpdate()->findOrFail($a->exam_session_id);
L163: public function sweep(): array
L169: ExamAttempt::query()->select(['id', 'school_id'])->where(function ($q) use ($cutoff) {
L174: })->chunkById(100, function ($rows) use (&$counts) {
L177: $result = $this->finalizeDue((int) $r->school_id, (int) $r->id);
L189: public function progress(User $actor, int $session, string $browser, ?string $agent): array
```

**Test kandidat:** `tests/Feature/ExamSubmissionTest.php`

``` text
L495: public function test_main_page_has_submission_rule_and_completion_route(): void
L503: public function test_flexible_submit_uses_server_time_and_preserves_answers_flags_receipts(): void
L515: public function test_submit_allows_blank_answers_without_fabricating_answers(): void
L522: public function test_submit_is_idempotent_even_with_old_revision(): void
L530: public function test_minimum_rejects_before_boundary_and_accepts_at_boundary(): void
L540: public function test_blocking_rejects_manual_and_auto_submits_at_deadline(): void
L549: public function test_timeout_intent_cannot_submit_early_even_flexible(): void
L555: public function test_submit_rejects_unknown_fields_confirmation_and_intent(): void
L563: public function test_stale_submit_does_not_discard_new_answer(): void
L572: public function test_submission_requires_main_start(): void
L578: public function test_blocked_manual_submit_rejected_but_timeout_allowed(): void
L587: public function test_late_timeout_uses_original_deadline_and_ignores_stale_revision(): void
L596: public function test_other_browser_cannot_submit_or_read_completion(): void
L604: public function test_other_student_staff_and_foreign_student_cannot_submit(): void
```

**Route kandidat:**

``` text
L748: Route::post('/{session}/ujian/kumpulkan', [ExamSubmissionController::class, 'submit'])
L750: Route::get('/{session}/penyelesaian', [ExamSubmissionController::class, 'completion'])
```

**Migration kandidat:**
`2026_12_04_094427_add_practice_engine_to_exam_attempts.php`,
`2026_12_04_083826_create_exam_attempts_and_admission_recoveries_tables.php`,
`2026_12_05_053904_add_main_exam_engine_to_exam_attempts.php`,
`2026_12_06_051207_add_supervisor_controls_to_exam_attempts.php`,
`2026_12_06_125838_add_answer_evaluation_to_exam_attempts_and_questions.php`

``` text
L9: Schema::table('exam_attempts', function (Blueprint $table) {
L16: Schema::create('exam_practice_answers', function (Blueprint $table) {
L24: $table->unique(['exam_attempt_id','question_version_id'],'epa_attempt_question_unique');
L25: $table->foreign(['school_id','exam_attempt_id'],'epa_attempt_fk')
L26: ->references(['school_id','id'])->on('exam_attempts')->restrictOnDelete();
L27: $table->foreign(['school_id','question_version_id'],'epa_question_fk')
L28: ->references(['school_id','id'])->on('question_versions')->restrictOnDelete();
L33: Schema::dropIfExists('exam_practice_answers');
L34: Schema::table('exam_attempts', function (Blueprint $table) {
```

``` text
L10: Schema::create('exam_attempts', function (Blueprint $table) {
L21: $table->unique(['exam_session_id','student_id','exam_version_id'], 'ea_student_exam_unique');
L22: $table->unique(['school_id','id'], 'ea_school_id_unique');
L23: $table->index(['school_id','student_id','status'], 'ea_student_idx');
L24: $table->foreign(['school_id','exam_session_id'], 'ea_session_fk')
L25: ->references(['school_id','id'])->on('exam_sessions')->restrictOnDelete();
L26: $table->foreign(['school_id','student_id'], 'ea_user_fk')
L27: ->references(['school_id','id'])->on('users')->restrictOnDelete();
L28: $table->foreign(['school_id','exam_version_id'], 'ea_version_fk')
L29: ->references(['school_id','id'])->on('exam_versions')->restrictOnDelete();
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### S16 — Status selesai dan cegah submit ulang

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/Student/ExamSubmissionController.php`

``` text
L10: public function submit(Request $r,int $session,ExamSubmissionService $service): JsonResponse|RedirectResponse
L12: try { $ack=$service->submit($r->user(),$session,$r->session()->getId(),$r->userAgent(),$r->all()); }
L14: if($r->expectsJson()) throw $e;
L15: return redirect()->route('student.exam-sessions.completion',$session)->withErrors($e->errors());
L18: return $r->expectsJson()?response()->json($ack+['redirect_url'=>$url]):redirect()->to($url);
L20: public function completion(Request $r,int $session,ExamSubmissionService $service): View
L22: return view('student.exam-sessions.completion',['record'=>$service->progress($r->user(),$session,$r->session()->getId(),$r->userAgent())]);
```

**Service/guard:** `app/Services/Exams/ExamSubmissionService.php`

``` text
L6: use Illuminate\Validation\ValidationException;
L11: public function __construct(
L20: private function utc(): void
L22: abort_unless(config('app.timezone') === 'UTC' && date_default_timezone_get() === 'UTC', 503, 'Konfigurasi waktu server belum sesuai.');
L26: public static function manualThreshold(ExamAttempt $a): int
L32: abort_unless(is_int($duration) && $duration >= 1 && $duration <= 480
L36: abort_unless($extra >= 0 && $extra <= 30, 409, 'Tambahan waktu tidak konsisten.');
L41: private function row(ExamAttempt $a, ExamSession $s)
L43: abort_unless((int) $a->school_id === (int) $s->school_id && (int) $a->exam_session_id === (int) $s->id && $s->status === 'scheduled', 409, 'Referensi sesi tidak konsisten.');
L44: $row = $s->exams()->where('school_id', $s->school_id)->where('exam_version_id', $a->exam_version_id)->with('examVersion')->firstOrFail();
L46: abort_unless((int) $v->school_id === (int) $s->school_id && $v->status === 'published' && $v->published_at !== null
L54: private function finalizeMain(
L86: private function ack(ExamAttempt $a): array
L91: public function submit(User $actor, int $session, string $browser, ?string $agent, array $input): array
L100: throw ValidationException::withMessages(['request' => 'Data permintaan tidak valid.']);
L102: return $this->admission->withBoundCompletion($actor, $session, $browser, $agent, function (User $actor, ExamSession $s) use ($d) {
L103: $a = ExamAttempt::query()->where('school_id', $actor->school_id)->where('exam_session_id', $s->id)
L104: ->where('student_id', $actor->id)->lockForUpdate()->findOrFail($d['attempt_id']);
L108: abort_unless($a->status === ExamAttempt::IN_PROGRESS, 409, 'Ujian utama belum dimulai.');
L115: abort_unless($d['intent'] === 'manual', 409, 'Waktu ujian belum berakhir.');
L116: abort_if($a->blocked_at !== null, 423, 'Akses ujian diblokir. Hubungi pengawas.');
L117: abort_unless((int) $d['revision'] === $a->main_revision, 409, 'Jawaban telah berubah. Muat ulang halaman.');
L120: abort_unless((int) $current->id === (int) $a->id, 409, 'Urutan ujian tidak sesuai.');
L125: throw ValidationException::withMessages(['submit' => 'Waktu pengumpulan belum tersedia.']);
L134: public function finalizeDue(int $schoolId, int $attemptId): ?string
L137: return DB::transaction(function () use ($schoolId, $attemptId) {
L138: School::query()->lockForUpdate()->findOrFail($schoolId);
L139: $a = ExamAttempt::query()->where('school_id', $schoolId)->lockForUpdate()->findOrFail($attemptId);
L143: abort_unless($deadline, 409, 'Deadline attempt aktif tidak tersedia.');
L146: $s = ExamSession::query()->where('school_id', $schoolId)->lockForUpdate()->findOrFail($a->exam_session_id);
L163: public function sweep(): array
L169: ExamAttempt::query()->select(['id', 'school_id'])->where(function ($q) use ($cutoff) {
L174: })->chunkById(100, function ($rows) use (&$counts) {
L177: $result = $this->finalizeDue((int) $r->school_id, (int) $r->id);
L189: public function progress(User $actor, int $session, string $browser, ?string $agent): array
```

**Test kandidat:** `tests/Feature/ExamSubmissionTest.php`

``` text
L495: public function test_main_page_has_submission_rule_and_completion_route(): void
L503: public function test_flexible_submit_uses_server_time_and_preserves_answers_flags_receipts(): void
L515: public function test_submit_allows_blank_answers_without_fabricating_answers(): void
L522: public function test_submit_is_idempotent_even_with_old_revision(): void
L530: public function test_minimum_rejects_before_boundary_and_accepts_at_boundary(): void
L540: public function test_blocking_rejects_manual_and_auto_submits_at_deadline(): void
L549: public function test_timeout_intent_cannot_submit_early_even_flexible(): void
L555: public function test_submit_rejects_unknown_fields_confirmation_and_intent(): void
L563: public function test_stale_submit_does_not_discard_new_answer(): void
L572: public function test_submission_requires_main_start(): void
L578: public function test_blocked_manual_submit_rejected_but_timeout_allowed(): void
L587: public function test_late_timeout_uses_original_deadline_and_ignores_stale_revision(): void
L596: public function test_other_browser_cannot_submit_or_read_completion(): void
L604: public function test_other_student_staff_and_foreign_student_cannot_submit(): void
```

**Route kandidat:**

``` text
L748: Route::post('/{session}/ujian/kumpulkan', [ExamSubmissionController::class, 'submit'])
L750: Route::get('/{session}/penyelesaian', [ExamSubmissionController::class, 'completion'])
```

**Migration kandidat:**
`2026_12_04_094427_add_practice_engine_to_exam_attempts.php`,
`2026_12_04_083826_create_exam_attempts_and_admission_recoveries_tables.php`,
`2026_12_05_053904_add_main_exam_engine_to_exam_attempts.php`,
`2026_12_06_051207_add_supervisor_controls_to_exam_attempts.php`,
`2026_12_06_125838_add_answer_evaluation_to_exam_attempts_and_questions.php`

``` text
L9: Schema::table('exam_attempts', function (Blueprint $table) {
L16: Schema::create('exam_practice_answers', function (Blueprint $table) {
L24: $table->unique(['exam_attempt_id','question_version_id'],'epa_attempt_question_unique');
L25: $table->foreign(['school_id','exam_attempt_id'],'epa_attempt_fk')
L26: ->references(['school_id','id'])->on('exam_attempts')->restrictOnDelete();
L27: $table->foreign(['school_id','question_version_id'],'epa_question_fk')
L28: ->references(['school_id','id'])->on('question_versions')->restrictOnDelete();
L33: Schema::dropIfExists('exam_practice_answers');
L34: Schema::table('exam_attempts', function (Blueprint $table) {
```

``` text
L10: Schema::create('exam_attempts', function (Blueprint $table) {
L21: $table->unique(['exam_session_id','student_id','exam_version_id'], 'ea_student_exam_unique');
L22: $table->unique(['school_id','id'], 'ea_school_id_unique');
L23: $table->index(['school_id','student_id','status'], 'ea_student_idx');
L24: $table->foreign(['school_id','exam_session_id'], 'ea_session_fk')
L25: ->references(['school_id','id'])->on('exam_sessions')->restrictOnDelete();
L26: $table->foreign(['school_id','student_id'], 'ea_user_fk')
L27: ->references(['school_id','id'])->on('users')->restrictOnDelete();
L28: $table->foreign(['school_id','exam_version_id'], 'ea_version_fk')
L29: ->references(['school_id','id'])->on('exam_versions')->restrictOnDelete();
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### S17 — Hasil resmi sendiri dan revisi terbaru

Status: **DISCONNECTED**.
`app/Services/Exams/ResultPublicationService.php`. Route hasil dan
service tersedia, tetapi pencarian seluruh views tidak menemukan
results.student.show; completion hanya menampilkan status. Tambahkan
jalur hasil yang aman dan uji show_result. **Controller/entry:**
`app/Http/Controllers/ResultPublicationController.php`

``` text
L13: public function form(Request $request, ResultPublicationAccess $access, ResultScopeOptions $options)
L15: $access->requireRole($request->user(),'admin');
L16: return response()->view('results.publication',['preview'=>null,'scope'=>$request->only(['period','package','version']),'options'=>$options->forAdmin($request->user())])->header('Cache-Control','private, no-store');
L19: private function scope(Request $request): array
L21: return $request->validate(['period'=>['required','integer','min:1'],
L25: public function preview(Request $request, ResultPublicationService $service, ResultPublicationAccess $access, ResultScopeOptions $options)
L27: $access->requireRole($request->user(),'admin');
L28: $s = $this->scope($request);
L30: $p = $service->preview($request->user(),(int)$s['period'],(int)$s['package'],(int)$s['version']);
L34: return response()->view('results.publication',['preview'=>$p,'scope'=>$s,'options'=>$options->forAdmin($request->user())])->header('Cache-Control','private, no-store');
L37: public function publish(Request $request, ResultPublicationService $service, ResultPublicationAccess $access)
L39: $access->requireRole($request->user(),'admin');
L40: $s = $this->scope($request);
L41: $v = $request->validate(['fingerprint'=>['required','regex:/^[a-f0-9]{64}$/D'],'confirm'=>['accepted'],'previous_id'=>['nullable','integer','min:1'],'reason'=>['nullable','string','min:5','max:500']]);
L43: $service->publish($request->user(),(int)$s['period'],(int)$s['package'],(int)$s['version'],$v['fingerprint'],isset($v['previous_id']) ? (int)$v['previous_id'] : null,$v['reason'] ?? null);
L50: public function recalculate(Request $request, ResultPublicationService $service, ResultPublicationAccess $access)
L52: $access->requireRole($request->user(),'admin');
L53: $s = $this->scope($request);
L54: $request->validate(['confirm'=>['accepted']]);
L56: $service->recalculate($request->user(),(int)$s['period'],(int)$s['package'],(int)$s['version']);
L63: public function history(Request $request, ResultPublicationService $service, ResultPublicationAccess $access, ResultScopeOptions $options)
L65: $access->requireRole($request->user(),'admin');
```

**Service/guard:** `app/Services/Exams/ResultPublicationService.php`

``` text
L8: use Illuminate\Validation\ValidationException;
L12: public function __construct(
L19: private function requireReady(bool $ok): void
L22: throw ValidationException::withMessages(['publication' => 'Hasil belum siap dipublikasikan atau memerlukan peninjauan.']);
L25: private function candidate(int $school, int $period, int $package, int $version, bool $verify): array
L39: $score = DB::table('exam_regular_scores')->where('school_id', $school)
L41: $watermark = (int) DB::table('exam_essay_grades')->where('school_id', $school)
L59: public function preview(User $actor, int $period, int $package, int $version): array
L62: return DB::transaction(function () use ($school, $period, $package, $version) {
L63: School::query()->lockForUpdate()->findOrFail($school);
L75: public function publish(User $actor, int $period, int $package, int $version, string $expected, ?int $previous = null, ?string $reason = null): int
L78: return DB::transaction(function () use ($actor, $school, $period, $package, $version, $expected, $previous, $reason) {
L79: School::query()->lockForUpdate()->findOrFail($school);
L80: $fresh = User::query()->where('school_id', $school)->findOrFail($actor->id);
L93: 'school_id' => $school,
L108: 'school_id' => $school,
L116: private function latest(int $school, int $version, int $revision): ?object
L118: return DB::table('exam_result_publications')->where('school_id', $school)
L123: public function recalculate(User $actor, int $period, int $package, int $version): array
L126: return DB::transaction(function () use ($actor, $school, $period, $package, $version) {
L127: School::query()->lockForUpdate()->findOrFail($school);
L128: $this->access->requireRole(User::query()->where('school_id', $school)->findOrFail($actor->id), 'admin');
L145: public function report(User $actor, int $period, int $package, int $version): array
L148: return DB::transaction(function () use ($actor, $school, $period, $package, $version) {
L149: School::query()->lockForUpdate()->findOrFail($school);
L150: $fresh = User::query()->where('school_id', $school)->findOrFail($actor->id);
L157: $stored = DB::table('exam_published_results')->where('school_id', $school)
L170: $names = User::query()->where('school_id', $school)
L182: public function history(User $actor, int $period, int $package, int $version): array
L185: return DB::transaction(function () use ($school, $period, $package, $version) {
L186: School::query()->lockForUpdate()->findOrFail($school);
L188: $rows = DB::table('exam_result_publications')->where('school_id', $school)
L191: return $rows->map(function ($p) use ($school) {
L197: 'results' => DB::table('exam_published_results')->where('school_id', $school)
L204: public function studentResult(User $actor, int $attempt): array
```

**Test kandidat:** `tests/Support/ResultPublicationCases.php`

``` text
L16: public function test_publication_requires_finished_cohort_and_existing_score(): void
L27: public function test_publication_snapshot_and_idempotency(): void
L48: public function test_publication_rejects_wrong_confirmation_and_roles(): void
L62: public function test_publication_cross_school_and_unpublished_access_denied(): void
L74: public function test_publication_interface_uses_scoped_named_options(): void
```

**Route kandidat:**

``` text
L765: \Illuminate\Support\Facades\Route::get('/admin/result-publication', [\App\Http\Controllers\ResultPublicationController::class, 'form'])->name('results.publication.form');
L766: \Illuminate\Support\Facades\Route::post('/admin/result-publication/preview', [\App\Http\Controllers\ResultPublicationController::class, 'preview'])->name('results.publication.preview');
L767: \Illuminate\Support\Facades\Route::post('/admin/result-publication/publish', [\App\Http\Controllers\ResultPublicationController::class, 'publish'])->name('results.publication.publish');
L768: \Illuminate\Support\Facades\Route::post('/admin/result-publication/recalculate', [\App\Http\Controllers\ResultPublicationController::class, 'recalculate'])->name('results.publication.recalculate');
L769: \Illuminate\Support\Facades\Route::post('/admin/result-publication/history', [\App\Http\Controllers\ResultPublicationController::class, 'history'])->name('results.publication.history');
L774: \Illuminate\Support\Facades\Route::get('/student/results/{attempt}', [\App\Http\Controllers\ResultPublicationController::class, 'student'])->whereNumber('attempt')->name('results.student.show');
```

**Migration kandidat:**
`2026_12_06_160228_add_revision_to_exam_result_publications_table.php`,
`2026_12_06_150439_create_exam_result_publications_tables.php`

``` text
L9: Schema::table('exam_result_publications', function (Blueprint $table) {
L13: $table->unique(['school_id','exam_version_id','planned_revision','publication_revision'],'erp_scope_revision_unique');
L14: $table->foreign(['school_id','previous_publication_id'],'erp_previous_fk')->references(['school_id','id'])->on('exam_result_publications')->restrictOnDelete();
L16: Schema::table('exam_result_publications', fn(Blueprint $table) => $table->dropUnique('erp_scope_unique'));
L23: Schema::table('exam_result_publications', fn(Blueprint $table) => $table->unique(['school_id','exam_version_id','planned_revision'],'erp_scope_unique'));
L24: Schema::table('exam_result_publications', function (Blueprint $table) {
L26: $table->dropUnique('erp_scope_revision_unique');
```

``` text
L10: Schema::create('exam_result_publications', function (Blueprint $table) {
L21: $table->unique(['school_id','exam_version_id','planned_revision'], 'erp_scope_unique');
L22: $table->unique(['school_id','id'], 'erp_school_id_unique');
L23: $table->foreign('school_id')->references('id')->on('schools')->restrictOnDelete();
L24: $table->foreign('published_by')->references('id')->on('users')->restrictOnDelete();
L26: Schema::create('exam_published_results', function (Blueprint $table) {
L35: $table->unique(['publication_id','exam_attempt_id'], 'epr_attempt_unique');
L36: $table->index(['school_id','student_id'], 'epr_student_idx');
L37: $table->foreign(['school_id','publication_id'],'epr_publication_fk')->references(['school_id','id'])->on('exam_result_publications')->restrictOnDelete();
L38: $table->foreign(['school_id','exam_attempt_id'],'epr_attempt_fk')->references(['school_id','id'])->on('exam_attempts')->restrictOnDelete();
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### X01 — Login logout dan session

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/Auth/LoginController.php`

``` text
L17: public function __construct(
L21: public function showStaff(): View
L29: public function showStudent(): View
L37: public function loginStaff(
L45: identifier: $request->validated('email'),
L47: password: $request->validated('password'),
L54: remember: $request->boolean('remember')
L62: public function loginStudent(
L70: identifier: $request->validated('nisn'),
L72: password: $request->validated('password'),
L86: public function logout(
L89: $loginRoute = $request->user()
L95: $request->session()->invalidate();
L97: $request->session()->regenerateToken();
```

**Service/guard:** `app/Services/Auth/PortalAuthentication.php`

``` text
L11: use Illuminate\Validation\ValidationException;
L15: public function school(): School
L21: abort_if(
L30: public function authenticate(
L63: throw ValidationException::withMessages([
L75: 'school_id' => $school->id,
L81: function (Builder $query): void {
L84: function (Builder $schoolQuery): void {
L97: throw ValidationException::withMessages([
L115: private function throttleKey(
```

**Test kandidat:** `tests/Feature/AuthenticationTest.php`

``` text
L33: public function test_login_portals_can_be_opened(): void
L46: public function test_admin_can_login(): void
L69: public function test_teacher_can_login(): void
L92: public function test_student_can_login_using_nisn(): void
L126: public function test_wrong_password_is_rejected(): void
L146: public function test_invalid_nisn_is_rejected(): void
L159: public function test_student_cannot_use_staff_portal(): void
L179: public function test_staff_cannot_use_student_portal(): void
L199: public function test_inactive_account_cannot_login(): void
L219: public function test_inactive_school_cannot_login(): void
L241: public function test_login_is_restricted_to_configured_school(): void
L262: public function test_same_nisn_in_different_schools_is_isolated(): void
L301: public function test_login_is_rate_limited_after_five_failures(): void
L337: public function test_staff_can_use_remember_me(): void
```

**Route kandidat:**

``` text
L88: LoginController::class,
L93: LoginController::class,
L101: LoginController::class,
L106: LoginController::class,
L120: LoginController::class,
```

**Migration kandidat:**
`2026_11_30_124934_add_identity_fields_to_users_table.php`

``` text
L18: Schema::table('users', function (Blueprint $table) {
L19: $table->foreignId('school_id')
L35: $table->unique(['school_id', 'nisn']);
L37: $table->index([
L53: Schema::table('users', function (Blueprint $table) {
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### X02 — Role middleware dan akun nonaktif

Status: **PARTIAL**. `app/Http/Middleware/EnsureRole.php`. Route
results.\* selain export berada pada grup auth saja; service memeriksa
role/aktif, tetapi school.context tidak diterapkan. Uji session sekolah
salah. **Controller/entry:** Tidak terpetakan; bukan bukti tidak ada
implementasi.

``` text
Tidak ditemukan pada pemetaan ini.
```

**Service/guard:** `app/Http/Middleware/EnsureRole.php`

``` text
L12: public function handle(
L19: abort_unless(
```

**Test kandidat:** `tests/Feature/FoundationIntegrationTest.php`

``` text
L30: public function test_user_from_another_school_is_logged_out(): void
L47: public function test_cross_school_json_request_is_denied(): void
L63: public function test_inactive_account_json_request_ends_session(): void
L82: public function test_inactive_school_json_request_ends_session(): void
L103: public function test_logout_invalidates_session_data(): void
L130: public function test_logout_cannot_be_accessed_using_get(): void
L144: public function test_duplicate_nisn_in_same_school_is_rejected(): void
L163: public function test_user_cannot_belong_to_nonexistent_school(): void
L174: public function test_school_with_existing_users_cannot_be_deleted(): void
```

**Route kandidat:**

``` text
Tidak terpetakan langsung; periksa route group/entry terkait.
```

**Migration kandidat:**
`2026_11_30_124934_add_identity_fields_to_users_table.php`

``` text
L18: Schema::table('users', function (Blueprint $table) {
L19: $table->foreignId('school_id')
L35: $table->unique(['school_id', 'nisn']);
L37: $table->index([
L53: Schema::table('users', function (Blueprint $table) {
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### X03 — Tenant isolation seluruh CRUD

Status: **PARTIAL**. `app/Http/Middleware/EnsureSchoolContext.php`.
EnsureSchoolContext memeriksa kode sekolah konfigurasi, tetapi grup
hasil tidak menggunakannya. Query scoped bukan pengganti middleware
konteks. **Controller/entry:** Tidak terpetakan; bukan bukti tidak ada
implementasi.

``` text
Tidak ditemukan pada pemetaan ini.
```

**Service/guard:** `app/Http/Middleware/EnsureSchoolContext.php`

``` text
L13: public function handle(
L19: abort_unless(
L26: abort_unless(
```

**Test kandidat:** `tests/Feature/FoundationIntegrationTest.php`

``` text
L30: public function test_user_from_another_school_is_logged_out(): void
L47: public function test_cross_school_json_request_is_denied(): void
L63: public function test_inactive_account_json_request_ends_session(): void
L82: public function test_inactive_school_json_request_ends_session(): void
L103: public function test_logout_invalidates_session_data(): void
L130: public function test_logout_cannot_be_accessed_using_get(): void
L144: public function test_duplicate_nisn_in_same_school_is_rejected(): void
L163: public function test_user_cannot_belong_to_nonexistent_school(): void
L174: public function test_school_with_existing_users_cannot_be_deleted(): void
```

**Route kandidat:**

``` text
Tidak terpetakan langsung; periksa route group/entry terkait.
```

**Migration kandidat:** `2026_11_30_124859_create_schools_table.php`,
`2026_11_30_155306_add_branding_to_schools_table.php`

``` text
L11: Schema::create('schools', function (Blueprint $table) {
L14: $table->string('code', 50)->unique();
L23: Schema::dropIfExists('schools');
```

``` text
L11: Schema::table('schools', function (Blueprint $table) {
L19: Schema::table('schools', function (Blueprint $table) {
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### X04 — Tenant isolation media dan export

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/ReportExcelExportController.php`

``` text
L18: public function __construct(private ResultPublicationAccess $access,
L21: private function scope(Request $request): array
L23: $this->access->requireRole($request->user(), 'admin');
L24: return $request->validate([
L31: public function results(Request $request)
L33: $s = $this->scope($request);
L35: $r = $this->results->report($request->user(), (int)$s['period'], (int)$s['package'], (int)$s['version']);
L43: return $this->download('Laporan Nilai', $s, [
L50: public function analysis(Request $request)
L52: $s = $this->scope($request);
L54: $r = $this->analysis->report($request->user(), (int)$s['period'], (int)$s['package'], (int)$s['version']);
L58: abort_unless($r['ready'], 409, 'Analisis belum tersedia.');
L65: return $this->download('Analisis Jawaban', $s, [
L73: private function put(Worksheet $sheet, int $line, array $values): void
L78: $sheet->setCellValueExplicit($cell, $value,
L83: private function download(string $title, array $scope, array $meta, array $headers, array $rows, array $formats, string $prefix)
L87: $sheet = $book->getActiveSheet();
L88: $sheet->setTitle($title);
L93: $this->put($sheet, $line++, $row);
L96: $this->put($sheet, $head, $headers);
L98: foreach ($rows as $row) $this->put($sheet, $line++, $row);
L100: $sheet->getStyle("A{$head}:{$last}{$head}")->getFont()->setBold(true);
```

**Service/guard:** `app/Services/Questions/QuestionMediaService.php`

``` text
L12: use Illuminate\Validation\ValidationException;
L18: public function __construct(
L25: private function invalid(string $message): never
L27: throw ValidationException::withMessages(['image' => $message]);
L30: public function files(Question $question)
L32: return QuestionMedia::query()->where('school_id', $question->school_id)
L37: private function encode(UploadedFile $file): array
L89: public function validateImportImage(UploadedFile $file): void
L94: public function upload(User $actor, int $id, int $versionId, UploadedFile $file, ?callable $trackPath = null): QuestionMedia
L99: abort_unless($version !== null, 404);
L101: throw ValidationException::withMessages(['version_id' => 'Versi soal tidak dapat diubah.']);
L108: $path = 'cbt-question-media/' . $question->school_id . '/' . Str::uuid() . '.' . $encoded['extension'];
L122: function (Question $question, QuestionVersion $version) use ($actor, $encoded, $path, &$created) {
L128: $media->school_id = $question->school_id;
L153: public function show(User $actor, int $id, int $mediaId): StreamedResponse
L156: $media = QuestionMedia::query()->where('school_id', $question->school_id)
L166: abort_unless($allowed, 404);
L167: abort_unless(in_array($media->mime, ['image/png', 'image/jpeg'], true), 404);
L169: abort_unless($disk->exists($media->path), 404);
```

**Test kandidat:** `tests/Feature/RichQuestionMediaTest.php`

``` text
L196: public function test_rich_page_requires_saved_basic_content(): void
L206: public function test_markup_renders_format_lists_tables_and_formula_without_html_input(): void
L217: public function test_raw_html_and_external_urls_are_literal_not_executable(): void
L228: public function test_rich_prompt_persists_and_does_not_change_scoring(): void
L243: public function test_option_rich_content_preserves_option_keys_and_correct_answer(): void
L255: public function test_duplicate_option_projection_is_rejected(): void
L264: public function test_stale_rich_fingerprint_cannot_overwrite_new_content(): void
L275: public function test_basic_editor_preserves_unchanged_formats_and_removes_changed_fields(): void
L295: public function test_written_basic_editor_clears_changed_prompt_format_but_preserves_answers(): void
L306: public function test_all_six_types_support_rich_prompts_without_scoring_configuration_changes(): void
L319: public function test_invalid_document_structure_limits_and_fields_are_rejected(): void
L332: public function test_protected_fields_cannot_modify_scoring_or_publication(): void
L343: public function test_valid_image_is_reencoded_stored_privately_and_served_with_headers(): void
L360: public function test_svg_disguised_as_png_and_oversized_files_are_rejected(): void
```

**Route kandidat:**

``` text
L772: \Illuminate\Support\Facades\Route::get('/admin/result-report/excel', [\App\Http\Controllers\ReportExcelExportController::class, 'results'])->middleware(['school.context', 'account.active', 'role:admin', 'private.no-cache', 'throttle:10,1'])->name('results.report.excel');
L773: \Illuminate\Support\Facades\Route::get('/admin/answer-analysis/excel', [\App\Http\Controllers\ReportExcelExportController::class, 'analysis'])->middleware(['school.context', 'account.active', 'role:admin', 'private.no-cache', 'throttle:10,1'])->name('results.analysis.excel');
```

**Migration kandidat:**
`2026_12_03_123744_create_question_rich_content_and_media.php`

``` text
L11: Schema::table('question_versions', function (Blueprint $table) {
L15: Schema::table('question_stimuli', function (Blueprint $table) {
L19: Schema::create('question_media', function (Blueprint $table) {
L25: $table->string('path', 255)->unique();
L32: $table->foreign(
L35: )->references(['school_id', 'subject_id', 'id'])
L38: $table->foreign(['school_id', 'created_by'], 'qm_creator_fk')
L39: ->references(['school_id', 'id'])
L46: Schema::dropIfExists('question_media');
L47: Schema::table('question_stimuli', function (Blueprint $table) {
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### X05 — CSRF dan validasi input

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:** Tidak terpetakan; bukan bukti
tidak ada implementasi.

``` text
Tidak ditemukan pada pemetaan ini.
```

**Service/guard:** `routes/web.php`

``` text
L71: Route::get('/', function () {
L84: Route::middleware('guest')->group(function () {
L137: ])->group(function () {
L139: Route::get('/dashboard', function (Request $request) {
L149: ->group(function () {
L154: Route::prefix('pemulihan-ujian')->name('exam-recoveries.')->group(function () {
L162: Route::prefix('pengawasan-ujian')->name('exam-security.')->group(function () {
L170: Route::prefix('monitoring-ujian')->name('exam-monitoring.')->group(function () {
L177: Route::prefix('koreksi-uraian')->name('essay-grading.')->group(function () {
L201: ->group(function () {
L240: ->group(function () {
L275: ->group(function () {
L309: ->group(function () {
L343: ->group(function () {
L393: ->group(function () {
L455: ->group(function () {
L521: Route::prefix('periode-ujian')->name('exam-periods.')->group(function () {
L530: Route::prefix('paket-ujian')->name('exam-packages.')->group(function () {
L564: Route::prefix('sesi-ujian')->name('exam-sessions.')->group(function () {
L584: ->group(function () {
L589: Route::prefix('pemulihan-ujian')->name('exam-recoveries.')->group(function () {
L597: Route::prefix('pengawasan-ujian')->name('exam-security.')->group(function () {
L605: Route::prefix('monitoring-ujian')->name('exam-monitoring.')->group(function () {
L612: Route::prefix('koreksi-uraian')->name('essay-grading.')->group(function () {
L639: ->group(function () {
L710: ->group(function () {
L717: Route::prefix('sesi-ujian')->name('exam-sessions.')->group(function () {
L764: \Illuminate\Support\Facades\Route::middleware(['auth'])->group(function () {
```

**Test kandidat:** `tests/Feature/FoundationIntegrationTest.php`

``` text
L30: public function test_user_from_another_school_is_logged_out(): void
L47: public function test_cross_school_json_request_is_denied(): void
L63: public function test_inactive_account_json_request_ends_session(): void
L82: public function test_inactive_school_json_request_ends_session(): void
L103: public function test_logout_invalidates_session_data(): void
L130: public function test_logout_cannot_be_accessed_using_get(): void
L144: public function test_duplicate_nisn_in_same_school_is_rejected(): void
L163: public function test_user_cannot_belong_to_nonexistent_school(): void
L174: public function test_school_with_existing_users_cannot_be_deleted(): void
```

**Route kandidat:**

``` text
Tidak terpetakan langsung; periksa route group/entry terkait.
```

**Migration kandidat:** Tidak terpetakan langsung. **Acceptance belum
dijalankan:** jalankan jalur valid fitur ini, input invalid, role yang
tidak berhak dan sekolah lain jika relevan; periksa perubahan
DB/rollback untuk mutasi, serta tampilan dan jalur navigasi. Cocokkan
assertion test dengan kebutuhan spesifik sebelum menyatakan COMPLETE.

### X06 — FK unique dan integritas sekolah

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:** Tidak terpetakan; bukan bukti
tidak ada implementasi.

``` text
Tidak ditemukan pada pemetaan ini.
```

**Service/guard:** `app/Services/Exams/ExamSessionService.php`

``` text
L11: use Illuminate\Validation\ValidationException;
L17: public function __construct(
L24: private function invalid(string $field, string $message): never
L26: throw ValidationException::withMessages([$field => $message]);
L29: public function sessions(User $actor): Builder
L33: return ExamSession::query()->where('school_id', $actor->school_id);
L35: private function mutate(User $actor, Closure $operation): mixed
L38: return DB::transaction(function () use ($actor, $operation) {
L39: $school = School::query()->lockForUpdate()->findOrFail($actor->school_id);
L46: public function find(User $actor, int $id): ExamSession
L57: private function period(User $actor, int $id): ExamPeriod
L68: public function choices(User $actor, ExamPeriod $period): array
L71: $versions = ExamVersion::query()->where('school_id', $actor->school_id)
L81: 'classes' => SchoolClass::query()->where('school_id', $actor->school_id)
L85: 'teachers' => User::query()->where('school_id', $actor->school_id)->where('role', 'teacher')
L89: private function strictFields(array $input, array $allowed): void
L93: throw ValidationException::withMessages(array_fill_keys($unknown, 'Field tidak dapat diubah.'));
L95: private function timezone(string $name): DateTimeZone
L103: private function localDate(string $value, DateTimeZone $tz, string $field): DateTimeImmutable
L109: $offsets = array_unique(array_column($tz->getTransitions($t - 172800, $t + 172800) ?: [], 'offset'));
L120: private function dates(ExamPeriod $period, string $zone, array $data): array
L134: private function refs(array $refs): array
L145: private function activeRoster(User $actor, ExamPeriod $period): \Illuminate\Database\Query\Builder
L147: return DB::table('student_enrollments as e')->join('users as u', function ($join) {
L148: $join->on('u.id', '=', 'e.student_id')->on('u.school_id', '=', 'e.school_id');
L149: })->join('school_classes as c', function ($join) {
L150: $join->on('c.id', '=', 'e.school_class_id')->on('c.school_id', '=', 'e.school_id');
L151: })->where('e.school_id', $actor->school_id)->where('e.academic_year_id', $period->academic_year_id)
L155: private function plan(User $actor, ExamPeriod $period, array $data, int $minutes): array
L158: $versions = ExamVersion::query()->where('school_id', $actor->school_id)
L162: if (count($classIds) !== count(array_unique($classIds)) || count($teachers) !== count(array_unique($teachers))) {
L166: SchoolClass::query()->where('school_id', $actor->school_id)->where('academic_year_id', $period->academic_year_id)
L172: User::query()->where('school_id', $actor->school_id)->where('role', 'teacher')->where('is_active', true)
L189: abort_if($version->draft_revision !== $revision, 409, 'Paket ujian telah berubah. Pilih ulang versi paket.');
L228: $selected !== null && (count($selected) !== count(array_unique($selected)) ||
```

**Test kandidat:** `tests/Feature/ExamSessionTest.php`

``` text
L199: public function test_admin_routes_empty_index_and_create_form(): void
L205: public function test_session_creation_pins_order_duration_and_utc(): void
L218: public function test_http_create_and_search(): void
L225: public function test_enrollment_snapshots_active_students_and_supports_class_splitting(): void
L244: public function test_schedule_must_include_practice_and_all_main_exams(): void
L251: public function test_schedule_must_fit_period_and_be_positive(): void
L256: public function test_invalid_datetime_and_token_ttl_are_rejected(): void
L260: public function test_duplicate_code_is_case_insensitive(): void
L265: public function test_duplicate_and_invalid_version_refs_are_rejected(): void
L296: public function test_unconfigured_package_and_wrong_period_are_rejected(): void
L303: public function test_all_classes_must_be_targeted_by_every_package(): void
L310: public function test_inactive_or_empty_classes_are_rejected(): void
L318: public function test_only_active_same_school_teachers_can_supervise(): void
L327: public function test_overlapping_participant_schedules_are_rejected(): void
```

**Route kandidat:**

``` text
Tidak terpetakan langsung; periksa route group/entry terkait.
```

**Migration kandidat:**
`2026_12_04_051224_create_exam_session_admissions_table.php`,
`2026_12_03_185159_create_exam_session_tables.php`

``` text
L10: Schema::create('exam_session_admissions', function (Blueprint $table) {
L18: $table->unique(['exam_session_id', 'student_id'], 'esa_student_unique');
L19: $table->unique(['school_id', 'id'], 'esa_school_id_unique');
L20: $table->index(['school_id', 'student_id'], 'esa_student_idx');
L21: $table->foreign(['school_id', 'exam_session_id'], 'esa_session_fk')
L22: ->references(['school_id', 'id'])->on('exam_sessions')->restrictOnDelete();
L23: $table->foreign(['school_id', 'student_id'], 'esa_user_fk')
L24: ->references(['school_id', 'id'])->on('users')->restrictOnDelete();
L25: $table->foreign(['exam_session_id', 'student_id'], 'esa_participant_fk')
L26: ->references(['exam_session_id', 'student_id'])->on('exam_session_participants')->restrictOnDelete();
```

``` text
L10: Schema::create('exam_sessions', function (Blueprint $table) {
L12: $table->foreignId('school_id')->constrained()->restrictOnDelete();
L28: $table->unique(['school_id','id'], 'es_school_id_unique');
L29: $table->unique(['school_id','exam_period_id','code'], 'es_period_code_unique');
L30: $table->index(['school_id','status','starts_at','ends_at'], 'es_window_idx');
L31: $table->foreign(['school_id','exam_period_id'], 'es_period_fk')->references(['school_id','id'])->on('exam_periods')->restrictOnDelete();
L32: $table->foreign(['school_id','created_by'], 'es_creator_fk')->references(['school_id','id'])->on('users')->restrictOnDelete();
L34: Schema::create('exam_session_exams', function (Blueprint $table) {
L43: $table->unique(['exam_session_id','position'], 'ese_position_unique');
L44: $table->unique(['exam_session_id','exam_version_id'], 'ese_version_unique');
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### X07 — Transaksi dan concurrency

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:** Tidak terpetakan; bukan bukti
tidak ada implementasi.

``` text
Tidak ditemukan pada pemetaan ini.
```

**Service/guard:** `app/Services/Exams/ExamSessionService.php`

``` text
L11: use Illuminate\Validation\ValidationException;
L17: public function __construct(
L24: private function invalid(string $field, string $message): never
L26: throw ValidationException::withMessages([$field => $message]);
L29: public function sessions(User $actor): Builder
L33: return ExamSession::query()->where('school_id', $actor->school_id);
L35: private function mutate(User $actor, Closure $operation): mixed
L38: return DB::transaction(function () use ($actor, $operation) {
L39: $school = School::query()->lockForUpdate()->findOrFail($actor->school_id);
L46: public function find(User $actor, int $id): ExamSession
L57: private function period(User $actor, int $id): ExamPeriod
L68: public function choices(User $actor, ExamPeriod $period): array
L71: $versions = ExamVersion::query()->where('school_id', $actor->school_id)
L81: 'classes' => SchoolClass::query()->where('school_id', $actor->school_id)
L85: 'teachers' => User::query()->where('school_id', $actor->school_id)->where('role', 'teacher')
L89: private function strictFields(array $input, array $allowed): void
L93: throw ValidationException::withMessages(array_fill_keys($unknown, 'Field tidak dapat diubah.'));
L95: private function timezone(string $name): DateTimeZone
L103: private function localDate(string $value, DateTimeZone $tz, string $field): DateTimeImmutable
L109: $offsets = array_unique(array_column($tz->getTransitions($t - 172800, $t + 172800) ?: [], 'offset'));
L120: private function dates(ExamPeriod $period, string $zone, array $data): array
L134: private function refs(array $refs): array
L145: private function activeRoster(User $actor, ExamPeriod $period): \Illuminate\Database\Query\Builder
L147: return DB::table('student_enrollments as e')->join('users as u', function ($join) {
L148: $join->on('u.id', '=', 'e.student_id')->on('u.school_id', '=', 'e.school_id');
L149: })->join('school_classes as c', function ($join) {
L150: $join->on('c.id', '=', 'e.school_class_id')->on('c.school_id', '=', 'e.school_id');
L151: })->where('e.school_id', $actor->school_id)->where('e.academic_year_id', $period->academic_year_id)
L155: private function plan(User $actor, ExamPeriod $period, array $data, int $minutes): array
L158: $versions = ExamVersion::query()->where('school_id', $actor->school_id)
L162: if (count($classIds) !== count(array_unique($classIds)) || count($teachers) !== count(array_unique($teachers))) {
L166: SchoolClass::query()->where('school_id', $actor->school_id)->where('academic_year_id', $period->academic_year_id)
L172: User::query()->where('school_id', $actor->school_id)->where('role', 'teacher')->where('is_active', true)
L189: abort_if($version->draft_revision !== $revision, 409, 'Paket ujian telah berubah. Pilih ulang versi paket.');
L228: $selected !== null && (count($selected) !== count(array_unique($selected)) ||
```

**Test kandidat:** `tests/Feature/ExamSessionTest.php`

``` text
L199: public function test_admin_routes_empty_index_and_create_form(): void
L205: public function test_session_creation_pins_order_duration_and_utc(): void
L218: public function test_http_create_and_search(): void
L225: public function test_enrollment_snapshots_active_students_and_supports_class_splitting(): void
L244: public function test_schedule_must_include_practice_and_all_main_exams(): void
L251: public function test_schedule_must_fit_period_and_be_positive(): void
L256: public function test_invalid_datetime_and_token_ttl_are_rejected(): void
L260: public function test_duplicate_code_is_case_insensitive(): void
L265: public function test_duplicate_and_invalid_version_refs_are_rejected(): void
L296: public function test_unconfigured_package_and_wrong_period_are_rejected(): void
L303: public function test_all_classes_must_be_targeted_by_every_package(): void
L310: public function test_inactive_or_empty_classes_are_rejected(): void
L318: public function test_only_active_same_school_teachers_can_supervise(): void
L327: public function test_overlapping_participant_schedules_are_rejected(): void
```

**Route kandidat:**

``` text
Tidak terpetakan langsung; periksa route group/entry terkait.
```

**Migration kandidat:**
`2026_12_04_051224_create_exam_session_admissions_table.php`,
`2026_12_03_185159_create_exam_session_tables.php`

``` text
L10: Schema::create('exam_session_admissions', function (Blueprint $table) {
L18: $table->unique(['exam_session_id', 'student_id'], 'esa_student_unique');
L19: $table->unique(['school_id', 'id'], 'esa_school_id_unique');
L20: $table->index(['school_id', 'student_id'], 'esa_student_idx');
L21: $table->foreign(['school_id', 'exam_session_id'], 'esa_session_fk')
L22: ->references(['school_id', 'id'])->on('exam_sessions')->restrictOnDelete();
L23: $table->foreign(['school_id', 'student_id'], 'esa_user_fk')
L24: ->references(['school_id', 'id'])->on('users')->restrictOnDelete();
L25: $table->foreign(['exam_session_id', 'student_id'], 'esa_participant_fk')
L26: ->references(['exam_session_id', 'student_id'])->on('exam_session_participants')->restrictOnDelete();
```

``` text
L10: Schema::create('exam_sessions', function (Blueprint $table) {
L12: $table->foreignId('school_id')->constrained()->restrictOnDelete();
L28: $table->unique(['school_id','id'], 'es_school_id_unique');
L29: $table->unique(['school_id','exam_period_id','code'], 'es_period_code_unique');
L30: $table->index(['school_id','status','starts_at','ends_at'], 'es_window_idx');
L31: $table->foreign(['school_id','exam_period_id'], 'es_period_fk')->references(['school_id','id'])->on('exam_periods')->restrictOnDelete();
L32: $table->foreign(['school_id','created_by'], 'es_creator_fk')->references(['school_id','id'])->on('users')->restrictOnDelete();
L34: Schema::create('exam_session_exams', function (Blueprint $table) {
L43: $table->unique(['exam_session_id','position'], 'ese_position_unique');
L44: $table->unique(['exam_session_id','exam_version_id'], 'ese_version_unique');
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### X08 — Audit trail dan riwayat

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/ResultPublicationController.php`

``` text
L13: public function form(Request $request, ResultPublicationAccess $access, ResultScopeOptions $options)
L15: $access->requireRole($request->user(),'admin');
L16: return response()->view('results.publication',['preview'=>null,'scope'=>$request->only(['period','package','version']),'options'=>$options->forAdmin($request->user())])->header('Cache-Control','private, no-store');
L19: private function scope(Request $request): array
L21: return $request->validate(['period'=>['required','integer','min:1'],
L25: public function preview(Request $request, ResultPublicationService $service, ResultPublicationAccess $access, ResultScopeOptions $options)
L27: $access->requireRole($request->user(),'admin');
L28: $s = $this->scope($request);
L30: $p = $service->preview($request->user(),(int)$s['period'],(int)$s['package'],(int)$s['version']);
L34: return response()->view('results.publication',['preview'=>$p,'scope'=>$s,'options'=>$options->forAdmin($request->user())])->header('Cache-Control','private, no-store');
L37: public function publish(Request $request, ResultPublicationService $service, ResultPublicationAccess $access)
L39: $access->requireRole($request->user(),'admin');
L40: $s = $this->scope($request);
L41: $v = $request->validate(['fingerprint'=>['required','regex:/^[a-f0-9]{64}$/D'],'confirm'=>['accepted'],'previous_id'=>['nullable','integer','min:1'],'reason'=>['nullable','string','min:5','max:500']]);
L43: $service->publish($request->user(),(int)$s['period'],(int)$s['package'],(int)$s['version'],$v['fingerprint'],isset($v['previous_id']) ? (int)$v['previous_id'] : null,$v['reason'] ?? null);
L50: public function recalculate(Request $request, ResultPublicationService $service, ResultPublicationAccess $access)
L52: $access->requireRole($request->user(),'admin');
L53: $s = $this->scope($request);
L54: $request->validate(['confirm'=>['accepted']]);
L56: $service->recalculate($request->user(),(int)$s['period'],(int)$s['package'],(int)$s['version']);
L63: public function history(Request $request, ResultPublicationService $service, ResultPublicationAccess $access, ResultScopeOptions $options)
L65: $access->requireRole($request->user(),'admin');
```

**Service/guard:** `app/Services/Exams/ResultPublicationService.php`

``` text
L8: use Illuminate\Validation\ValidationException;
L12: public function __construct(
L19: private function requireReady(bool $ok): void
L22: throw ValidationException::withMessages(['publication' => 'Hasil belum siap dipublikasikan atau memerlukan peninjauan.']);
L25: private function candidate(int $school, int $period, int $package, int $version, bool $verify): array
L39: $score = DB::table('exam_regular_scores')->where('school_id', $school)
L41: $watermark = (int) DB::table('exam_essay_grades')->where('school_id', $school)
L59: public function preview(User $actor, int $period, int $package, int $version): array
L62: return DB::transaction(function () use ($school, $period, $package, $version) {
L63: School::query()->lockForUpdate()->findOrFail($school);
L75: public function publish(User $actor, int $period, int $package, int $version, string $expected, ?int $previous = null, ?string $reason = null): int
L78: return DB::transaction(function () use ($actor, $school, $period, $package, $version, $expected, $previous, $reason) {
L79: School::query()->lockForUpdate()->findOrFail($school);
L80: $fresh = User::query()->where('school_id', $school)->findOrFail($actor->id);
L93: 'school_id' => $school,
L108: 'school_id' => $school,
L116: private function latest(int $school, int $version, int $revision): ?object
L118: return DB::table('exam_result_publications')->where('school_id', $school)
L123: public function recalculate(User $actor, int $period, int $package, int $version): array
L126: return DB::transaction(function () use ($actor, $school, $period, $package, $version) {
L127: School::query()->lockForUpdate()->findOrFail($school);
L128: $this->access->requireRole(User::query()->where('school_id', $school)->findOrFail($actor->id), 'admin');
L145: public function report(User $actor, int $period, int $package, int $version): array
L148: return DB::transaction(function () use ($actor, $school, $period, $package, $version) {
L149: School::query()->lockForUpdate()->findOrFail($school);
L150: $fresh = User::query()->where('school_id', $school)->findOrFail($actor->id);
L157: $stored = DB::table('exam_published_results')->where('school_id', $school)
L170: $names = User::query()->where('school_id', $school)
L182: public function history(User $actor, int $period, int $package, int $version): array
L185: return DB::transaction(function () use ($school, $period, $package, $version) {
L186: School::query()->lockForUpdate()->findOrFail($school);
L188: $rows = DB::table('exam_result_publications')->where('school_id', $school)
L191: return $rows->map(function ($p) use ($school) {
L197: 'results' => DB::table('exam_published_results')->where('school_id', $school)
L204: public function studentResult(User $actor, int $attempt): array
```

**Test kandidat:** `tests/Support/ResultHistoryCases.php`

``` text
L7: public function test_result_history_recalculation_is_idempotent(): void
L18: public function test_result_history_regrade_and_republish_preserves_snapshots(): void
L48: public function test_result_history_routes_deny_non_admin(): void
```

**Route kandidat:**

``` text
L765: \Illuminate\Support\Facades\Route::get('/admin/result-publication', [\App\Http\Controllers\ResultPublicationController::class, 'form'])->name('results.publication.form');
L766: \Illuminate\Support\Facades\Route::post('/admin/result-publication/preview', [\App\Http\Controllers\ResultPublicationController::class, 'preview'])->name('results.publication.preview');
L767: \Illuminate\Support\Facades\Route::post('/admin/result-publication/publish', [\App\Http\Controllers\ResultPublicationController::class, 'publish'])->name('results.publication.publish');
L768: \Illuminate\Support\Facades\Route::post('/admin/result-publication/recalculate', [\App\Http\Controllers\ResultPublicationController::class, 'recalculate'])->name('results.publication.recalculate');
L769: \Illuminate\Support\Facades\Route::post('/admin/result-publication/history', [\App\Http\Controllers\ResultPublicationController::class, 'history'])->name('results.publication.history');
L774: \Illuminate\Support\Facades\Route::get('/student/results/{attempt}', [\App\Http\Controllers\ResultPublicationController::class, 'student'])->whereNumber('attempt')->name('results.student.show');
```

**Migration kandidat:**
`2026_12_06_160228_add_revision_to_exam_result_publications_table.php`,
`2026_12_06_150439_create_exam_result_publications_tables.php`

``` text
L9: Schema::table('exam_result_publications', function (Blueprint $table) {
L13: $table->unique(['school_id','exam_version_id','planned_revision','publication_revision'],'erp_scope_revision_unique');
L14: $table->foreign(['school_id','previous_publication_id'],'erp_previous_fk')->references(['school_id','id'])->on('exam_result_publications')->restrictOnDelete();
L16: Schema::table('exam_result_publications', fn(Blueprint $table) => $table->dropUnique('erp_scope_unique'));
L23: Schema::table('exam_result_publications', fn(Blueprint $table) => $table->unique(['school_id','exam_version_id','planned_revision'],'erp_scope_unique'));
L24: Schema::table('exam_result_publications', function (Blueprint $table) {
L26: $table->dropUnique('erp_scope_revision_unique');
```

``` text
L10: Schema::create('exam_result_publications', function (Blueprint $table) {
L21: $table->unique(['school_id','exam_version_id','planned_revision'], 'erp_scope_unique');
L22: $table->unique(['school_id','id'], 'erp_school_id_unique');
L23: $table->foreign('school_id')->references('id')->on('schools')->restrictOnDelete();
L24: $table->foreign('published_by')->references('id')->on('users')->restrictOnDelete();
L26: Schema::create('exam_published_results', function (Blueprint $table) {
L35: $table->unique(['publication_id','exam_attempt_id'], 'epr_attempt_unique');
L36: $table->index(['school_id','student_id'], 'epr_student_idx');
L37: $table->foreign(['school_id','publication_id'],'epr_publication_fk')->references(['school_id','id'])->on('exam_result_publications')->restrictOnDelete();
L38: $table->foreign(['school_id','exam_attempt_id'],'epr_attempt_fk')->references(['school_id','id'])->on('exam_attempts')->restrictOnDelete();
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### X09 — Dark mode layout navigasi

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/DashboardController.php`

``` text
L16: public function __invoke(
L25: $user = $request->user();
L28: $current = $calendar->current($school);
L31: 'licenseSummary' => $user->isAdmin()
L32: ? $licenses->summary($school)
L37: 'masterSummary' => $user->isAdmin()
L38: ? $catalog->summary(
L44: 'teacherSummary' => $user->isAdmin()
L45: ? $teachers->summary($school)
L48: 'teachingSummary' => $user->isTeacher()
L49: ? $assignments->summary($user)
L52: 'studentSummary' => $user->isAdmin()
L53: ? $students->summary($school)
L56: 'rosterCount' => $user->isTeacher()
L57: ? $students->teacherRoster($user)->count()
L60: 'studentEnrollment' => $user->isStudent()
L61: ? $students->currentEnrollment($user)
```

**Service/guard:** `resources/js/components/app-shell.js`

``` text
L1: export default function appShell() {
```

**Test kandidat:** `tests/Feature/LayoutFoundationTest.php`

``` text
L29: public function test_admin_dashboard_uses_staff_layout(): void
L46: public function test_teacher_menu_is_restricted(): void
L63: public function test_student_dashboard_uses_student_layout(): void
L82: public function test_dashboard_menu_has_active_state(): void
L96: public function test_pending_modules_are_disabled(): void
```

**Route kandidat:**

``` text
L151: Route::get('/dashboard', DashboardController::class)
L586: Route::get('/dashboard', DashboardController::class)
L712: Route::get('/dashboard', DashboardController::class)
```

**Migration kandidat:** Tidak terpetakan langsung. **Acceptance belum
dijalankan:** jalankan jalur valid fitur ini, input invalid, role yang
tidak berhak dan sekolah lain jika relevan; periksa perubahan
DB/rollback untuk mutasi, serta tampilan dan jalur navigasi. Cocokkan
assertion test dengan kebutuhan spesifik sebelum menyatakan COMPLETE.

### X10 — Empty error dan forbidden states

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:**
`app/Http/Controllers/ExamResultReportController.php`

``` text
L11: public function __invoke(Request $request, ResultPublicationAccess $access, ResultPublicationService $service, ResultScopeOptions $catalog)
L13: $access->requireRole($request->user(), 'admin');
L14: $input = $request->validate([
L20: $options = $catalog->forAdmin($request->user());
L21: $scope = $catalog->normalize($input, $options);
L34: $report = $service->report($request->user(), $scope['period'], $scope['package'], $scope['version']);
```

**Service/guard:** `app/Services/Exams/ResultScopeOptions.php`

``` text
L11: public function __construct(private ResultPublicationAccess $access) {}
L13: public function forAdmin(User $actor): array
L17: ->join('exam_packages as k', function ($join) {
L18: $join->on('k.exam_period_id', '=', 'p.id')->on('k.school_id', '=', 'p.school_id');
L20: ->join('exam_versions as v', function ($join) {
L21: $join->on('v.exam_package_id', '=', 'k.id')->on('v.school_id', '=', 'k.school_id');
L23: ->where('p.school_id', $school)->where('v.status', 'published')
L32: public function normalize(array $scope, array $options): array
```

**Test kandidat:** `tests/Unit/ResultScopeOptionsTest.php`

``` text
L10: public function test_normalize_keeps_only_a_valid_catalog_prefix(): void
```

**Route kandidat:**

``` text
L770: \Illuminate\Support\Facades\Route::get('/admin/result-report', [\App\Http\Controllers\ExamResultReportController::class, '__invoke'])->name('results.report');
```

**Migration kandidat:** Tidak terpetakan langsung. **Acceptance belum
dijalankan:** jalankan jalur valid fitur ini, input invalid, role yang
tidak berhak dan sekolah lain jika relevan; periksa perubahan
DB/rollback untuk mutasi, serta tampilan dan jalur navigasi. Cocokkan
assertion test dengan kebutuhan spesifik sebelum menyatakan COMPLETE.

### X11 — Data privacy dan no-store

Status: **UNVERIFIED**. Runtime belum dibuktikan; lihat kontrak dan
skenario di bawah. **Controller/entry:** Tidak terpetakan; bukan bukti
tidak ada implementasi.

``` text
Tidak ditemukan pada pemetaan ini.
```

**Service/guard:**
`app/Http/Middleware/PreventPrivateResponseCaching.php`

``` text
L11: public function handle(
```

**Test kandidat:** `tests/Feature/FoundationIntegrationTest.php`

``` text
L30: public function test_user_from_another_school_is_logged_out(): void
L47: public function test_cross_school_json_request_is_denied(): void
L63: public function test_inactive_account_json_request_ends_session(): void
L82: public function test_inactive_school_json_request_ends_session(): void
L103: public function test_logout_invalidates_session_data(): void
L130: public function test_logout_cannot_be_accessed_using_get(): void
L144: public function test_duplicate_nisn_in_same_school_is_rejected(): void
L163: public function test_user_cannot_belong_to_nonexistent_school(): void
L174: public function test_school_with_existing_users_cannot_be_deleted(): void
```

**Route kandidat:**

``` text
Tidak terpetakan langsung; periksa route group/entry terkait.
```

**Migration kandidat:** Tidak terpetakan langsung. **Acceptance belum
dijalankan:** jalankan jalur valid fitur ini, input invalid, role yang
tidak berhak dan sekolah lain jika relevan; periksa perubahan
DB/rollback untuk mutasi, serta tampilan dan jalur navigasi. Cocokkan
assertion test dengan kebutuhan spesifik sebelum menyatakan COMPLETE.

### X12 — Konsistensi alur ujian sampai laporan

Status: **PARTIAL**. `app/Services/Exams/ExamSubmissionService.php`.
Alur hasil siswa terputus dan mode alternatif belum operasional. Uji
seluruh rantai multi-role. **Controller/entry:**
`app/Http/Controllers/Student/ExamSubmissionController.php`

``` text
L10: public function submit(Request $r,int $session,ExamSubmissionService $service): JsonResponse|RedirectResponse
L12: try { $ack=$service->submit($r->user(),$session,$r->session()->getId(),$r->userAgent(),$r->all()); }
L14: if($r->expectsJson()) throw $e;
L15: return redirect()->route('student.exam-sessions.completion',$session)->withErrors($e->errors());
L18: return $r->expectsJson()?response()->json($ack+['redirect_url'=>$url]):redirect()->to($url);
L20: public function completion(Request $r,int $session,ExamSubmissionService $service): View
L22: return view('student.exam-sessions.completion',['record'=>$service->progress($r->user(),$session,$r->session()->getId(),$r->userAgent())]);
```

**Service/guard:** `app/Services/Exams/ExamSubmissionService.php`

``` text
L6: use Illuminate\Validation\ValidationException;
L11: public function __construct(
L20: private function utc(): void
L22: abort_unless(config('app.timezone') === 'UTC' && date_default_timezone_get() === 'UTC', 503, 'Konfigurasi waktu server belum sesuai.');
L26: public static function manualThreshold(ExamAttempt $a): int
L32: abort_unless(is_int($duration) && $duration >= 1 && $duration <= 480
L36: abort_unless($extra >= 0 && $extra <= 30, 409, 'Tambahan waktu tidak konsisten.');
L41: private function row(ExamAttempt $a, ExamSession $s)
L43: abort_unless((int) $a->school_id === (int) $s->school_id && (int) $a->exam_session_id === (int) $s->id && $s->status === 'scheduled', 409, 'Referensi sesi tidak konsisten.');
L44: $row = $s->exams()->where('school_id', $s->school_id)->where('exam_version_id', $a->exam_version_id)->with('examVersion')->firstOrFail();
L46: abort_unless((int) $v->school_id === (int) $s->school_id && $v->status === 'published' && $v->published_at !== null
L54: private function finalizeMain(
L86: private function ack(ExamAttempt $a): array
L91: public function submit(User $actor, int $session, string $browser, ?string $agent, array $input): array
L100: throw ValidationException::withMessages(['request' => 'Data permintaan tidak valid.']);
L102: return $this->admission->withBoundCompletion($actor, $session, $browser, $agent, function (User $actor, ExamSession $s) use ($d) {
L103: $a = ExamAttempt::query()->where('school_id', $actor->school_id)->where('exam_session_id', $s->id)
L104: ->where('student_id', $actor->id)->lockForUpdate()->findOrFail($d['attempt_id']);
L108: abort_unless($a->status === ExamAttempt::IN_PROGRESS, 409, 'Ujian utama belum dimulai.');
L115: abort_unless($d['intent'] === 'manual', 409, 'Waktu ujian belum berakhir.');
L116: abort_if($a->blocked_at !== null, 423, 'Akses ujian diblokir. Hubungi pengawas.');
L117: abort_unless((int) $d['revision'] === $a->main_revision, 409, 'Jawaban telah berubah. Muat ulang halaman.');
L120: abort_unless((int) $current->id === (int) $a->id, 409, 'Urutan ujian tidak sesuai.');
L125: throw ValidationException::withMessages(['submit' => 'Waktu pengumpulan belum tersedia.']);
L134: public function finalizeDue(int $schoolId, int $attemptId): ?string
L137: return DB::transaction(function () use ($schoolId, $attemptId) {
L138: School::query()->lockForUpdate()->findOrFail($schoolId);
L139: $a = ExamAttempt::query()->where('school_id', $schoolId)->lockForUpdate()->findOrFail($attemptId);
L143: abort_unless($deadline, 409, 'Deadline attempt aktif tidak tersedia.');
L146: $s = ExamSession::query()->where('school_id', $schoolId)->lockForUpdate()->findOrFail($a->exam_session_id);
L163: public function sweep(): array
L169: ExamAttempt::query()->select(['id', 'school_id'])->where(function ($q) use ($cutoff) {
L174: })->chunkById(100, function ($rows) use (&$counts) {
L177: $result = $this->finalizeDue((int) $r->school_id, (int) $r->id);
L189: public function progress(User $actor, int $session, string $browser, ?string $agent): array
```

**Test kandidat:** `tests/Feature/ExamEngineIntegrationTest.php`

``` text
L311: public function test_active_main_continues_after_license_expiry(): void
L320: public function test_started_practice_and_same_attempt_main_survive_license_expiry(): void
L330: public function test_master_data_drift_does_not_stop_started_attempt(): void
L343: public function test_prepared_attempt_does_not_bypass_expired_license(): void
L349: public function test_next_exam_requires_fresh_eligibility_after_first_submission(): void
L357: public function test_active_recovery_after_license_expiry_preserves_snapshot_and_revokes_old_browser(): void
L369: public function test_recovery_of_completed_practice_is_continuation_not_new_admission(): void
L377: public function test_pre_start_recovery_remains_strict(): void
L384: public function test_account_revocation_still_stops_active_access_but_not_worker(): void
L392: public function test_active_continuation_still_rejects_corrupt_pinned_revision(): void
L398: public function test_fabricated_active_status_cannot_bypass_eligibility(): void
L405: public function test_security_block_remains_enforced_after_eligibility_drift(): void
L414: public function test_historical_validation_does_not_relax_default_publication_validation(): void
L424: public function test_audit_accepts_prepared_practice_and_completed_practice(): void
```

**Route kandidat:**

``` text
L748: Route::post('/{session}/ujian/kumpulkan', [ExamSubmissionController::class, 'submit'])
L750: Route::get('/{session}/penyelesaian', [ExamSubmissionController::class, 'completion'])
```

**Migration kandidat:**
`2026_12_04_094427_add_practice_engine_to_exam_attempts.php`,
`2026_12_04_083826_create_exam_attempts_and_admission_recoveries_tables.php`,
`2026_12_05_053904_add_main_exam_engine_to_exam_attempts.php`,
`2026_12_06_051207_add_supervisor_controls_to_exam_attempts.php`,
`2026_12_06_125838_add_answer_evaluation_to_exam_attempts_and_questions.php`

``` text
L9: Schema::table('exam_attempts', function (Blueprint $table) {
L16: Schema::create('exam_practice_answers', function (Blueprint $table) {
L24: $table->unique(['exam_attempt_id','question_version_id'],'epa_attempt_question_unique');
L25: $table->foreign(['school_id','exam_attempt_id'],'epa_attempt_fk')
L26: ->references(['school_id','id'])->on('exam_attempts')->restrictOnDelete();
L27: $table->foreign(['school_id','question_version_id'],'epa_question_fk')
L28: ->references(['school_id','id'])->on('question_versions')->restrictOnDelete();
L33: Schema::dropIfExists('exam_practice_answers');
L34: Schema::table('exam_attempts', function (Blueprint $table) {
```

``` text
L10: Schema::create('exam_attempts', function (Blueprint $table) {
L21: $table->unique(['exam_session_id','student_id','exam_version_id'], 'ea_student_exam_unique');
L22: $table->unique(['school_id','id'], 'ea_school_id_unique');
L23: $table->index(['school_id','student_id','status'], 'ea_student_idx');
L24: $table->foreign(['school_id','exam_session_id'], 'ea_session_fk')
L25: ->references(['school_id','id'])->on('exam_sessions')->restrictOnDelete();
L26: $table->foreign(['school_id','student_id'], 'ea_user_fk')
L27: ->references(['school_id','id'])->on('users')->restrictOnDelete();
L28: $table->foreign(['school_id','exam_version_id'], 'ea_version_fk')
L29: ->references(['school_id','id'])->on('exam_versions')->restrictOnDelete();
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

### X13 — Dokumentasi dan coverage test

Status: **PARTIAL**. `docs/QA_BACKLOG.md`. Inventaris test tersedia
tetapi hasil eksekusi terbaru tidak ada; handoff F2/F3/F4 masih perlu
konsolidasi. **Controller/entry:** Tidak terpetakan; bukan bukti tidak
ada implementasi.

``` text
Tidak ditemukan pada pemetaan ini.
```

**Service/guard:** `docs/QA_BACKLOG.md`

``` text
L374: | B65-QA-04 | No score/ledger leakage to student, unauthorized staff or other school | PENDING |
```

**Test kandidat:** `tests/Feature/MonitoringScoringContractTest.php`

``` text
L15: public function test_monitoring_scoring_contracts_are_registered(): void
L24: public function test_monitoring_scoring_diagnostic_is_available_in_testing(): void
```

**Route kandidat:**

``` text
Tidak terpetakan langsung; periksa route group/entry terkait.
```

**Migration kandidat:** Tidak terpetakan langsung. **Acceptance belum
dijalankan:** jalankan jalur valid fitur ini, input invalid, role yang
tidak berhak dan sekolah lain jika relevan; periksa perubahan
DB/rollback untuk mutasi, serta tampilan dan jalur navigasi. Cocokkan
assertion test dengan kebutuhan spesifik sebelum menyatakan COMPLETE.

### X14 — Import PDF soal sebagai kebutuhan lanjutan

Status: **MISSING**.
`app/Services/Questions/QuestionImportDocument.php`.
QuestionImportDocument hanya membaca xlsx/docx; PDF kebutuhan lanjutan,
bukan blocker rilis awal. **Controller/entry:**
`app/Http/Controllers/QuestionImportController.php`

``` text
L15: private function prefix(User $actor): string { return $actor->isAdmin() ? 'admin.questions' : 'teacher.questions'; }
L17: public function index(Request $request, QuestionBankService $bank)
L19: $actor = $request->user();
L20: $subjects = $bank->availableSubjects($actor)->orderBy('name')->get();
L22: ->join('subjects as s', function ($join) { $join->on('s.id','=','i.subject_id')->on('s.school_id','=','i.school_id'); })
L23: ->join('users as u', function ($join) { $join->on('u.id','=','i.actor_id')->on('u.school_id','=','i.school_id'); })
L26: if ($actor->isTeacher()) {
L27: $history->where('i.actor_id',$actor->id)->whereIn('i.subject_id',$bank->availableSubjects($actor)->select('id'));
L30: 'subjects'=>$subjects,'history'=>$history->orderByDesc('i.id')->paginate(10), 'routePrefix'=>$this->prefix($actor),
L34: public function template(Request $request, string $format, QuestionBankService $bank, QuestionImportTemplate $templates)
L37: $bank->availableSubjects($request->user());
L38: abort_unless(in_array($format,['xlsx','docx'],true),404);
L39: $bytes = $format==='xlsx' ? $templates->xlsx() : $templates->docx();
L46: public function preview(Request $request, QuestionImportService $imports, QuestionBankService $bank)
L48: $actor=$request->user(); $prefix=$this->prefix($actor);
L50: $data=$request->validate(['subject_id'=>['required','integer','min:1'],
L52: $result=$imports->preview($actor,$request->session()->getId(),(int)$data['subject_id'],$data['file']);
L54: return redirect()->route($prefix.'.import.index')->withErrors($e->errors());
L56: $subject=$bank->availableSubjects($actor)->findOrFail($result['subjectId']);
L61: public function commit(Request $request, QuestionImportService $imports)
L63: $actor=$request->user(); $prefix=$this->prefix($actor);
L65: $data=$request->validate(['token'=>['required','uuid'],'subject_id'=>['missing'],'school_id'=>['missing'],
```

**Service/guard:** `app/Services/Questions/QuestionImportDocument.php`

``` text
L10: use Illuminate\Validation\ValidationException;
L32: private function invalid(string $message): never
L34: throw ValidationException::withMessages(['file' => $message]);
L37: private function nodes(DOMNode $node, string $query): array
L49: private function bytes(string $name): string
L59: private function xml(string $name): DOMDocument
L78: private function inspect(): void
L113: private function relationships(string $part): array
L126: private function target(string $part, array $rels, string $id, string $type, string $prefix): string
L148: private function image(string $part, array $rels, DOMElement $blip, string $prefix): string
L160: private function text(DOMNode $node, string $path): string
L165: private function xlsx(): array
L237: private function docx(): array
L278: public function read(UploadedFile $file): array
```

**Test kandidat:** `tests/Feature/QuestionImportTest.php`

``` text
L207: public function test_both_portals_and_templates_are_available(): void
L220: public function test_excel_preview_all_six_types_without_writing_database(): void
L228: public function test_excel_commit_preserves_all_six_scoring_contracts(): void
L252: public function test_word_template_roundtrip_all_six_types(): void
L260: public function test_invalid_header_and_non_office_file_are_rejected(): void
L270: public function test_formula_and_numeric_excel_cells_are_rejected(): void
L297: public function test_external_relationship_and_xml_doctype_are_rejected(): void
L310: public function test_archive_entry_size_and_unsafe_paths_are_rejected(): void
L320: public function test_invalid_question_prevents_token_for_entire_file(): void
L330: public function test_wrong_question_type_protected_fields_and_duplicate_metadata_are_rejected(): void
L338: public function test_invalid_choice_count_and_duplicate_answers_use_existing_validation(): void
L349: public function test_invalid_mapped_target_and_short_answer_without_full_credit_are_rejected(): void
L365: public function test_import_question_limit_and_noncontiguous_blocks_are_rejected(): void
L376: public function test_rich_text_and_shared_stimulus_import_preserve_markup(): void
```

**Route kandidat:**

``` text
L505: Route::get('/import', [QuestionImportController::class, 'index'])->name('import.index');
L506: Route::get('/import/template/{format}', [QuestionImportController::class, 'template'])
L508: Route::post('/import/preview', [QuestionImportController::class, 'preview'])
L510: Route::post('/import/commit', [QuestionImportController::class, 'commit'])
L689: Route::get('/import', [QuestionImportController::class, 'index'])->name('import.index');
L690: Route::get('/import/template/{format}', [QuestionImportController::class, 'template'])
L692: Route::post('/import/preview', [QuestionImportController::class, 'preview'])
L694: Route::post('/import/commit', [QuestionImportController::class, 'commit'])
```

**Migration kandidat:**
`2026_12_03_132938_create_question_import_tables.php`

``` text
L10: Schema::create('question_imports', function (Blueprint $table) {
L12: $table->foreignId('school_id')->constrained('schools')->restrictOnDelete();
L15: $table->uuid('token')->unique();
L19: $table->foreign(['school_id','subject_id'],'qi_subject_fk')->references(['school_id','id'])->on('subjects')->restrictOnDelete();
L20: $table->foreign(['school_id','actor_id'],'qi_actor_fk')->references(['school_id','id'])->on('users')->restrictOnDelete();
L21: $table->unique(['school_id','subject_id','id'],'qi_school_subject_id_unique');
L22: $table->index(['school_id','actor_id','created_at'],'qi_school_actor_date_index');
L24: Schema::create('question_import_items', function (Blueprint $table) {
L29: $table->unsignedBigInteger('question_id')->unique();
L30: $table->foreign(['school_id','subject_id','question_import_id'],'qii_import_fk')->references(['school_id','subject_id','id'])->on('question_imports')->restrictOnDelete();
```

**Acceptance belum dijalankan:** jalankan jalur valid fitur ini, input
invalid, role yang tidak berhak dan sekolah lain jika relevan; periksa
perubahan DB/rollback untuk mutasi, serta tampilan dan jalur navigasi.
Cocokkan assertion test dengan kebutuhan spesifik sebelum menyatakan
COMPLETE.

## Temuan dan keputusan lanjutan

- Pertahankan backlog F5-01–07 dari laporan awal: akses hasil siswa,
  metode alternatif, middleware, kartu, perangkat, QA, PDF.
- F.6 perlu requirement primer; jangan menetapkan formula alternatif
  atau hak laporan guru sendiri.
- F.7 prioritaskan akses hasil dan middleware, lalu kartu; PDF tetap
  lanjutan.
- F.8 susun E2E dengan dua sekolah sintetis, tiga role, dua sesi, enam
  tipe soal, publikasi/revisi dan hasil siswa.
- Phase 8 HOLD; tidak ada perubahan repository. \## Lampiran laporan
  awal (baseline dan inventaris) Laporan awal tetap menjadi baseline;
  bagian berikut bukan hasil eksekusi baru. \# Feature Audit Report —
  Batch F.5

Snapshot ce93b3375424467d0fad86df8d57209c6a0c1f46 \| 7 Desember 2026

## 1. Evidence dan batas audit

ZIP 427 entri, 411 file hasil ekstraksi; CRC lolos. 276 file PHP
non-Blade diperiksa dengan php -l pada container, tanpa kesalahan
sintaks. Inventaris berisi 839 nama test (bukan hasil eksekusi).
Migration status menunjukkan migration terakhir revisi publikasi Ran.
Git log mencatat F.2, F.3 dan F.4. Tidak ada vendor, database aktual
atau browser berjalan; tidak ada klaim PASS runtime. Audit ini adalah
triase statis berdasarkan inventaris, pemeriksaan source terarah dan
lint, bukan pembuktian setiap cabang kode. Requirement primer klien
belum tersedia dalam ZIP; docs/SCORING_METHOD_RESEARCH.md dan
PROJECT_BLUEPRINT.md merupakan sumber internal sekunder.

## 2. Matriks 86 kelompok

COMPLETE memerlukan evidence runtime relevan; UNVERIFIED berarti ada
indikasi implementasi tetapi belum terbukti. PARTIAL, MISSING,
DISCONNECTED berdasarkan gap statis. BUG hanya untuk cacat yang dapat
dibuktikan. Prioritas P0 kritis, P1 tinggi, P2 sedang, P3 rendah.

| ID  | Fitur                                             | Status       | Prioritas | Evidence path / pemeriksaan berikutnya                                                                                                                                                                                                                                           |
|-----|---------------------------------------------------|--------------|-----------|----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|
| A01 | Dashboard analytics                               | UNVERIFIED   | —         | `app/Services/Diagnostics/AdminDashboardAnalytics.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                         |
| A02 | Identitas dan branding sekolah                    | UNVERIFIED   | —         | `app/Services/Schools/SchoolBrandingService.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                               |
| A03 | Lisensi dan kuota                                 | UNVERIFIED   | —         | `app/Services/Schools/LicenseService.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                                      |
| A04 | Tahun ajaran                                      | UNVERIFIED   | —         | `app/Services/Academic/AcademicCalendarService.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                            |
| A05 | Semester                                          | UNVERIFIED   | —         | `app/Services/Academic/AcademicCalendarService.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                            |
| A06 | Mata pelajaran                                    | UNVERIFIED   | —         | `app/Services/Academic/MasterCatalogService.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                               |
| A07 | Kelas                                             | UNVERIFIED   | —         | `app/Services/Academic/MasterCatalogService.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                               |
| A08 | Akun guru dan reset password                      | UNVERIFIED   | —         | `app/Services/Teachers/TeacherService.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                                     |
| A09 | Penugasan guru                                    | UNVERIFIED   | —         | `app/Services/Teachers/TeacherAssignmentService.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                           |
| A10 | Akun siswa dan enrollment                         | UNVERIFIED   | —         | `app/Services/Students/StudentService.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                                     |
| A11 | Import siswa Excel preview commit rollback        | UNVERIFIED   | —         | `app/Services/Students/StudentImportService.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                               |
| A12 | Bank soal akses admin                             | UNVERIFIED   | —         | `app/Services/Questions/QuestionBankService.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                               |
| A13 | Periode ujian                                     | UNVERIFIED   | —         | `app/Services/Exams/ExamFoundationService.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                                 |
| A14 | Paket ujian                                       | UNVERIFIED   | —         | `app/Services/Exams/ExamFoundationService.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                                 |
| A15 | Versi dan publikasi paket                         | UNVERIFIED   | —         | `app/Services/Exams/ExamLifecycleService.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                                  |
| A16 | Aturan waktu dan navigasi                         | UNVERIFIED   | —         | `app/Services/Exams/ExamConfigurationService.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                              |
| A17 | Aturan toleransi pelanggaran                      | UNVERIFIED   | —         | `app/Services/Exams/ExamConfigurationService.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                              |
| A18 | Sesi dan penjadwalan                              | UNVERIFIED   | —         | `app/Services/Exams/ExamSessionService.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                                    |
| A19 | Roster kelas dan peserta                          | UNVERIFIED   | —         | `app/Services/Exams/ExamSessionService.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                                    |
| A20 | Penugasan pengawas                                | UNVERIFIED   | —         | `app/Services/Exams/ExamSessionService.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                                    |
| A21 | Token dan akses                                   | UNVERIFIED   | —         | `app/Services/Exams/ExamAdmissionService.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                                  |
| A22 | Kartu per periode individual dan bulk             | PARTIAL      | P2        | `app/Services/Exams/PeriodParticipantCardService.php`. Kartu periode individual/semua tersedia; filter kelas tidak ada; tautan kartu sesi lama masih tampil. Uji periode multi-sesi dan kapasitas.                                                                               |
| A23 | Monitoring progres dan heartbeat                  | UNVERIFIED   | —         | `app/Services/Exams/ExamMonitoringService.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                                 |
| A24 | Pengawasan pelanggaran                            | UNVERIFIED   | —         | `app/Services/Exams/ExamSecurityService.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                                   |
| A25 | Pemulihan akses                                   | UNVERIFIED   | —         | `app/Services/Exams/ExamRecoveryService.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                                   |
| A26 | Koreksi uraian                                    | UNVERIFIED   | —         | `app/Services/Exams/EssayGradingService.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                                   |
| A27 | Penilaian reguler                                 | UNVERIFIED   | —         | `app/Services/Exams/RegularExamScoringService.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                             |
| A28 | Pilihan penilaian alternatif dan guard resmi      | PARTIAL      | P1        | `app/Services/Scoring/Research/ResponseResearchService.php`. Pilihan response_based tersedia; RegularExamScoringService melewati mode ini dan ResultPublicationService hanya menerima regular. Formula resmi belum disetujui. Jangan gunakan kandidat riset sebagai nilai resmi. |
| A29 | Kesiapan cohort lintas sesi                       | UNVERIFIED   | —         | `app/Services/Exams/ScoringCohortService.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                                  |
| A30 | Publikasi hasil                                   | UNVERIFIED   | —         | `app/Services/Exams/ResultPublicationService.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                              |
| A31 | Hitung ulang dan revisi                           | UNVERIFIED   | —         | `app/Services/Exams/ResultPublicationService.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                              |
| A32 | Riwayat publikasi                                 | UNVERIFIED   | —         | `app/Services/Exams/ResultPublicationService.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                              |
| A33 | Laporan nilai dan pagination                      | UNVERIFIED   | —         | `app/Http/Controllers/ExamResultReportController.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                          |
| A34 | Analisis jawaban dan statistik                    | UNVERIFIED   | —         | `app/Services/Exams/AnswerAnalysisReportService.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                           |
| A35 | Export Excel nilai                                | UNVERIFIED   | —         | `app/Http/Controllers/ReportExcelExportController.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                         |
| A36 | Export Excel analisis                             | UNVERIFIED   | —         | `app/Http/Controllers/ReportExcelExportController.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                         |
| A37 | Pengaturan akhir                                  | UNVERIFIED   | P2        | `app/Http/Controllers/Admin/SchoolSettingsController.php`. Hub pengaturan tersedia melalui dashboard; menu Pengaturan menuju settings.edit. Uji keterjangkauan dan kebutuhan konfigurasi.                                                                                        |
| G01 | Dashboard                                         | UNVERIFIED   | —         | `app/Http/Controllers/DashboardController.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                                 |
| G02 | Akses mata pelajaran kelas siswa sesuai penugasan | UNVERIFIED   | —         | `app/Http/Controllers/Teacher/TeachingController.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                          |
| G03 | Bank soal CRUD dan versi                          | UNVERIFIED   | —         | `app/Services/Questions/QuestionBankService.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                               |
| G04 | Empat tipe objektif termasuk PG kategori          | UNVERIFIED   | —         | `app/Services/Questions/ObjectiveQuestionService.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                          |
| G05 | Partial credit                                    | UNVERIFIED   | —         | `app/Services/Questions/ObjectiveCreditService.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                            |
| G06 | Short answer                                      | UNVERIFIED   | —         | `app/Services/Questions/WrittenQuestionService.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                            |
| G07 | Essay                                             | UNVERIFIED   | —         | `app/Services/Questions/WrittenQuestionService.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                            |
| G08 | Preview soal                                      | UNVERIFIED   | —         | `app/Http/Controllers/QuestionLifecycleController.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                         |
| G09 | Rich text dan sanitasi                            | UNVERIFIED   | —         | `app/Services/Questions/RichDocumentService.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                               |
| G10 | Gambar privat                                     | UNVERIFIED   | —         | `app/Services/Questions/QuestionMediaService.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                              |
| G11 | Tabel dan rumus                                   | UNVERIFIED   | —         | `app/Services/Questions/RichDocumentService.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                               |
| G12 | Stimulus bersama                                  | UNVERIFIED   | —         | `app/Services/Questions/RichQuestionService.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                               |
| G13 | Import Excel soal                                 | UNVERIFIED   | —         | `app/Services/Questions/QuestionImportDocument.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                            |
| G14 | Import Word soal                                  | UNVERIFIED   | —         | `app/Services/Questions/QuestionImportDocument.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                            |
| G15 | Proteksi versi terpakai                           | UNVERIFIED   | —         | `app/Services/Questions/QuestionPublicationService.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                        |
| G16 | Monitoring sesi ditugaskan                        | UNVERIFIED   | —         | `app/Services/Exams/ExamMonitoringService.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                                 |
| G17 | Pelanggaran dan recovery sesuai wewenang          | UNVERIFIED   | —         | `app/Services/Exams/ExamRecoveryService.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                                   |
| G18 | Koreksi jawaban tertulis                          | UNVERIFIED   | —         | `app/Services/Exams/EssayGradingAccess.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                                    |
| G19 | Akses laporan sesuai requirement                  | UNVERIFIED   | P2        | `app/Services/Exams/ResultPublicationAccess.php`. Laporan admin-only; belum ada persetujuan bahwa guru harus mendapat akses laporan. Konfirmasi F.6.                                                                                                                             |
| S01 | Login dan dashboard                               | UNVERIFIED   | —         | `app/Services/Auth/PortalAuthentication.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                                   |
| S02 | Jadwal sesi sendiri                               | UNVERIFIED   | —         | `app/Services/Exams/ExamAdmissionService.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                                  |
| S03 | Kartu periode sendiri dan cetak                   | UNVERIFIED   | —         | `app/Services/Exams/PeriodParticipantCardService.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                          |
| S04 | Pembatasan perangkat                              | PARTIAL      | P2        | `app/Services/Exams/ExamAdmissionService.php`. Pemeriksaan user-agent menolak mobile, bukan bukti perangkat fisik; uji spoofing dan tetapkan batas kebijakan.                                                                                                                    |
| S05 | Token bila diwajibkan                             | UNVERIFIED   | —         | `app/Services/Exams/ExamAdmissionService.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                                  |
| S06 | Admission dan aturan sesi                         | UNVERIFIED   | —         | `app/Services/Exams/ExamAdmissionService.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                                  |
| S07 | Latihan bila tersedia                             | UNVERIFIED   | —         | `app/Services/Exams/PracticeEngineService.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                                 |
| S08 | Ujian utama enam tipe soal                        | UNVERIFIED   | —         | `app/Services/Exams/MainExamEngineService.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                                 |
| S09 | Timer server                                      | UNVERIFIED   | —         | `app/Services/Exams/MainExamClock.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                                         |
| S10 | Navigasi dan flag                                 | UNVERIFIED   | —         | `app/Services/Exams/MainExamEngineService.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                                 |
| S11 | Autosave dan idempotensi                          | UNVERIFIED   | —         | `tests/JavaScript/exam-autosave.test.mjs`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                                      |
| S12 | Heartbeat dan reconnect                           | UNVERIFIED   | —         | `tests/JavaScript/exam-heartbeat.test.mjs`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                                     |
| S13 | Pelanggaran dan toleransi                         | UNVERIFIED   | —         | `app/Services/Exams/ExamSecurityService.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                                   |
| S14 | Pemulihan akses                                   | UNVERIFIED   | —         | `app/Services/Exams/ExamRecoveryService.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                                   |
| S15 | Submit manual dan timeout                         | UNVERIFIED   | —         | `app/Services/Exams/ExamSubmissionService.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                                 |
| S16 | Status selesai dan cegah submit ulang             | UNVERIFIED   | —         | `app/Services/Exams/ExamSubmissionService.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                                 |
| S17 | Hasil resmi sendiri dan revisi terbaru            | DISCONNECTED | P1        | `app/Services/Exams/ResultPublicationService.php`. Route hasil dan service tersedia, tetapi pencarian seluruh views tidak menemukan results.student.show; completion hanya menampilkan status. Tambahkan jalur hasil yang aman dan uji show_result.                              |
| X01 | Login logout dan session                          | UNVERIFIED   | —         | `app/Services/Auth/PortalAuthentication.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                                   |
| X02 | Role middleware dan akun nonaktif                 | PARTIAL      | P1        | `app/Http/Middleware/EnsureRole.php`. Route results.\* selain export berada pada grup auth saja; service memeriksa role/aktif, tetapi school.context tidak diterapkan. Uji session sekolah salah.                                                                                |
| X03 | Tenant isolation seluruh CRUD                     | PARTIAL      | P1        | `app/Http/Middleware/EnsureSchoolContext.php`. EnsureSchoolContext memeriksa kode sekolah konfigurasi, tetapi grup hasil tidak menggunakannya. Query scoped bukan pengganti middleware konteks.                                                                                  |
| X04 | Tenant isolation media dan export                 | UNVERIFIED   | —         | `app/Services/Questions/QuestionMediaService.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                              |
| X05 | CSRF dan validasi input                           | UNVERIFIED   | —         | `routes/web.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                                                               |
| X06 | FK unique dan integritas sekolah                  | UNVERIFIED   | —         | `database/migrations/2026_12_03_164654_create_exam_foundation_tables.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                      |
| X07 | Transaksi dan concurrency                         | UNVERIFIED   | —         | `app/Services/Exams/ExamSessionService.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                                    |
| X08 | Audit trail dan riwayat                           | UNVERIFIED   | —         | `app/Services/Exams/ResultPublicationService.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                              |
| X09 | Dark mode layout navigasi                         | UNVERIFIED   | —         | `resources/js/components/app-shell.js`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                                         |
| X10 | Empty error dan forbidden states                  | UNVERIFIED   | —         | `resources/views/results/partials/scope-selector.blade.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                    |
| X11 | Data privacy dan no-store                         | UNVERIFIED   | —         | `app/Http/Middleware/PreventPrivateResponseCaching.php`. Artefak kandidat tersedia; verifikasi kontrak, akses role, data valid/invalid dan hasil UI melalui test terkait.                                                                                                        |
| X12 | Konsistensi alur ujian sampai laporan             | PARTIAL      | P1        | `app/Services/Exams/ExamSubmissionService.php`. Alur hasil siswa terputus dan mode alternatif belum operasional. Uji seluruh rantai multi-role.                                                                                                                                  |
| X13 | Dokumentasi dan coverage test                     | PARTIAL      | P2        | `docs/QA_BACKLOG.md`. Inventaris test tersedia tetapi hasil eksekusi terbaru tidak ada; handoff F2/F3/F4 masih perlu konsolidasi.                                                                                                                                                |
| X14 | Import PDF soal sebagai kebutuhan lanjutan        | MISSING      | P3        | `app/Services/Questions/QuestionImportDocument.php`. QuestionImportDocument hanya membaca xlsx/docx; PDF kebutuhan lanjutan, bukan blocker rilis awal.                                                                                                                           |

## 3. Ringkasan klasifikasi

{‘UNVERIFIED’: 78, ‘PARTIAL’: 7, ‘DISCONNECTED’: 1, ‘MISSING’: 1} Tidak
ada COMPLETE atau BUG runtime yang dikonfirmasi. Tidak ada P0
terkonfirmasi; ini bukan jaminan keamanan. \## 4. Backlog perbaikan
F.7 - **A22 / P2 / PARTIAL:** Kartu periode individual/semua tersedia;
filter kelas tidak ada; tautan kartu sesi lama masih tampil. Uji periode
multi-sesi dan kapasitas. - **A28 / P1 / PARTIAL:** Pilihan
response_based tersedia; RegularExamScoringService melewati mode ini dan
ResultPublicationService hanya menerima regular. Formula resmi belum
disetujui. Jangan gunakan kandidat riset sebagai nilai resmi. - **S04 /
P2 / PARTIAL:** Pemeriksaan user-agent menolak mobile, bukan bukti
perangkat fisik; uji spoofing dan tetapkan batas kebijakan. - **S17 / P1
/ DISCONNECTED:** Route hasil dan service tersedia, tetapi pencarian
seluruh views tidak menemukan results.student.show; completion hanya
menampilkan status. Tambahkan jalur hasil yang aman dan uji
show_result. - **X02 / P1 / PARTIAL:** Route results.\* selain export
berada pada grup auth saja; service memeriksa role/aktif, tetapi
school.context tidak diterapkan. Uji session sekolah salah. - **X03 / P1
/ PARTIAL:** EnsureSchoolContext memeriksa kode sekolah konfigurasi,
tetapi grup hasil tidak menggunakannya. Query scoped bukan pengganti
middleware konteks. - **X12 / P1 / PARTIAL:** Alur hasil siswa terputus
dan mode alternatif belum operasional. Uji seluruh rantai multi-role. -
**X14 / P3 / MISSING:** QuestionImportDocument hanya membaca xlsx/docx;
PDF kebutuhan lanjutan, bukan blocker rilis awal. - **G19 / P2 /
UNVERIFIED:** Laporan admin-only; belum ada persetujuan bahwa guru harus
mendapat akses laporan. Konfirmasi F.6. - **X13 / P2 / PARTIAL:**
Inventaris test tersedia tetapi hasil eksekusi terbaru tidak ada;
handoff F2/F3/F4 masih perlu konsolidasi. - **A37 / P2 / UNVERIFIED:**
Hub pengaturan tersedia melalui dashboard; menu Pengaturan menuju
settings.edit. Uji keterjangkauan dan kebutuhan konfigurasi. \## 5.
Audit lintas lapisan - Route: routes/web.php grup hasil sekitar baris
764–774 hanya auth kecuali export. Pertahankan nama route; tambah parity
middleware setelah uji fixture dan school context. Jangan mengubah
service scoring. - Navigasi: config/navigation.php menyediakan
publikasi, laporan, analisis dan kartu periode;
resources/views/admin/exam-sessions/form.blade.php masih mengarah ke
kartu sesi lama.
resources/views/student/exam-sessions/completion.blade.php tidak
mempunyai link hasil. - Database: migration status adalah evidence
migrasi, bukan pemeriksaan constraint database aktual. Uji FK lintas
sekolah, unique roster, revisi publikasi, rollback dan concurrent writes
di DB testing. - ResultScopeOptions menggunakan join school_id pada
periode/paket/versi dan normalize longest prefix; uji pilihan stale dan
forged ID, pagination dan export. - Scheduler: routes/console.php
menjadwalkan finalize, evaluate dan score-regular setiap menit dengan
withoutOverlapping. Belum ada bukti worker produksi berjalan. \## 6.
Mapping pengujian dan flow E2E Gunakan database testing terisolasi, akun
sintetis dua sekolah, browser context terpisah untuk tiga role. Jangan
menjalankan destructive tests pada DB produksi. \| Flow \| Kelompok \|
Evidence test kandidat \| Acceptance \| \|—\|—\|—\|—\| \| Admin setup \|
A01–A11 \| SchoolSettingsTest, AcademicCalendarTest, MasterCatalogTest,
TeacherManagementTest, StudentImportTest \| Sekolah, kelas, guru, siswa
siap dan isolasi teruji \| \| Guru bank soal \| G01–G15 \|
QuestionBankIntegrationTest, ObjectiveQuestionEditorTest,
WrittenQuestionEditorTest, RichQuestionMediaTest, QuestionImportTest \|
Enam tipe, import, media, versi, kredit \| \| Admin jadwal \| A12–A22 \|
ExamFoundationTest, ExamConfigurationTest, ExamSessionTest \| Paket
terbit, dua sesi, roster, pengawas, kartu \| \| Siswa ujian \| S01–S16
\| ExamAdmissionTest, PracticeEngineTest, MainExamEngineTest,
ExamAutosaveTest, ExamSubmissionTest \| Token, timer, reconnect, submit
dan timeout \| \| Pengawas \| A23–A26, G16–G18 \| ExamMonitoringTest,
ExamSecurityTest, ExamSupervisorActionsTest, ExamAttemptRecoveryTest,
EssayGradingCases \| Monitoring dan tindakan sesuai assignment \| \|
Nilai dan laporan \| A27–A36, S17 \| RegularScoringCases,
ScoringCohortCases, ResultPublicationCases, ResultHistoryCases,
ExamItemAnalysisCases, ResultScopeOptionsTest \| Cohort lintas sesi,
nilai resmi, revisi, export, hasil sendiri \| \| Keamanan \| X01–X14 \|
FoundationIntegrationTest, MonitoringScoringContractTest,
ExamEngineIntegrationTest \| Denial lintas sekolah, CSRF, concurrency,
no-store, recovery \| \## 7. Acceptance dan langkah berikutnya F.5:
review matriks, konfirmasi requirement yang belum jelas di F.6,
prioritaskan F.7, susun script E2E di F.8. Phase 8 HOLD. Simpan laporan
ini di docs/F5_FEATURE_AUDIT_REPORT.md, git add file tersebut saja, git
diff –cached –check, git commit -m “Document static feature audit and
remediation backlog”, git push origin main. Jangan menandai test PASS
sebelum hasil aktual. \## Lampiran — inventaris evidence Daftar nama
file sumber berikut memungkinkan penelusuran ulang; tidak berarti semua
file telah direview baris demi baris. -
`app/Console/Commands/AuditExamEngine.php` -
`app/Console/Commands/CalculateRegularScores.php` -
`app/Console/Commands/EvaluateExamAttempts.php` -
`app/Console/Commands/FinalizeExamAttempts.php` -
`app/Console/Commands/InspectExamItemAnalysis.php` -
`app/Console/Commands/InspectMonitoringScoring.php` -
`app/Console/Commands/InspectReportingFinishing.php` -
`app/Console/Commands/InspectScoringCohort.php` -
`app/Console/Commands/ManageSchoolLicense.php` -
`app/Console/Commands/RunResponseResearch.php` -
`app/Console/Commands/SetupSchool.php` -
`app/Enums/QuestionCreditMethod.php` - `app/Enums/QuestionType.php` -
`app/Enums/QuestionVersionStatus.php` - `app/Enums/UserRole.php` -
`app/Http/Controllers/Admin/AcademicYearController.php` -
`app/Http/Controllers/Admin/ExamConfigurationController.php` -
`app/Http/Controllers/Admin/ExamLifecycleController.php` -
`app/Http/Controllers/Admin/ExamPackageController.php` -
`app/Http/Controllers/Admin/ExamParticipantCardController.php` -
`app/Http/Controllers/Admin/ExamPeriodController.php` -
`app/Http/Controllers/Admin/ExamPracticeController.php` -
`app/Http/Controllers/Admin/ExamQuestionController.php` -
`app/Http/Controllers/Admin/ExamSessionController.php` -
`app/Http/Controllers/Admin/SchoolClassController.php` -
`app/Http/Controllers/Admin/SchoolSettingsController.php` -
`app/Http/Controllers/Admin/SemesterController.php` -
`app/Http/Controllers/Admin/StudentController.php` -
`app/Http/Controllers/Admin/StudentImportController.php` -
`app/Http/Controllers/Admin/SubjectController.php` -
`app/Http/Controllers/Admin/TeacherAssignmentController.php` -
`app/Http/Controllers/Admin/TeacherController.php` -
`app/Http/Controllers/AnswerAnalysisReportController.php` -
`app/Http/Controllers/Auth/LoginController.php` -
`app/Http/Controllers/BrandingLogoController.php` -
`app/Http/Controllers/Controller.php` -
`app/Http/Controllers/DashboardController.php` -
`app/Http/Controllers/ExamResultReportController.php` -
`app/Http/Controllers/ObjectiveQuestionController.php` -
`app/Http/Controllers/PeriodParticipantCardController.php` -
`app/Http/Controllers/QuestionBankController.php` -
`app/Http/Controllers/QuestionImportController.php` -
`app/Http/Controllers/QuestionLifecycleController.php` -
`app/Http/Controllers/ReportExcelExportController.php` -
`app/Http/Controllers/ResultPublicationController.php` -
`app/Http/Controllers/RichQuestionController.php` -
`app/Http/Controllers/Staff/EssayGradingController.php` -
`app/Http/Controllers/Staff/ExamMonitoringController.php` -
`app/Http/Controllers/Staff/ExamRecoveryController.php` -
`app/Http/Controllers/Staff/ExamSecurityController.php` -
`app/Http/Controllers/Student/ExamAdmissionController.php` -
`app/Http/Controllers/Student/ExamAttemptController.php` -
`app/Http/Controllers/Student/ExamSubmissionController.php` -
`app/Http/Controllers/Student/MainExamEngineController.php` -
`app/Http/Controllers/Student/PracticeEngineController.php` -
`app/Http/Controllers/Student/StudentExamHeartbeatController.php` -
`app/Http/Controllers/Student/StudentExamSecurityController.php` -
`app/Http/Controllers/Student/StudentRecoveryController.php` -
`app/Http/Controllers/Teacher/StudentController.php` -
`app/Http/Controllers/Teacher/TeachingController.php` -
`app/Http/Controllers/WrittenQuestionController.php` -
`app/Http/Middleware/EnsureActiveAccount.php` -
`app/Http/Middleware/EnsureRole.php` -
`app/Http/Middleware/EnsureSchoolContext.php` -
`app/Http/Middleware/PreventPrivateResponseCaching.php` -
`app/Http/Middleware/RequireQuestionRevision.php` -
`app/Http/Requests/AcademicYearRequest.php` -
`app/Http/Requests/Auth/StaffLoginRequest.php` -
`app/Http/Requests/Auth/StudentLoginRequest.php` -
`app/Http/Requests/QuestionDraftRequest.php` -
`app/Http/Requests/SchoolClassRequest.php` -
`app/Http/Requests/SemesterRequest.php` -
`app/Http/Requests/StudentRequest.php` -
`app/Http/Requests/SubjectRequest.php` -
`app/Http/Requests/TeacherAssignmentRequest.php` -
`app/Http/Requests/TeacherPasswordRequest.php` -
`app/Http/Requests/TeacherRequest.php` -
`app/Http/Requests/UpdateSchoolSettingsRequest.php` -
`app/Models/AcademicYear.php` - `app/Models/ExamAdmissionRecovery.php` -
`app/Models/ExamAttempt.php` - `app/Models/ExamAttemptQuestion.php` -
`app/Models/ExamMainSyncReceipt.php` - `app/Models/ExamPackage.php` -
`app/Models/ExamPeriod.php` - `app/Models/ExamPracticeAnswer.php` -
`app/Models/ExamSecurityEvent.php` - `app/Models/ExamSession.php` -
`app/Models/ExamSessionAdmission.php` -
`app/Models/ExamSessionExam.php` -
`app/Models/ExamSessionParticipant.php` - `app/Models/ExamVersion.php` -
`app/Models/ExamVersionPracticeQuestion.php` -
`app/Models/ExamVersionQuestion.php` - `app/Models/Question.php` -
`app/Models/QuestionMedia.php` - `app/Models/QuestionOption.php` -
`app/Models/QuestionStimulus.php` - `app/Models/QuestionVersion.php` -
`app/Models/School.php` - `app/Models/SchoolClass.php` -
`app/Models/SchoolLicense.php` - `app/Models/Semester.php` -
`app/Models/StudentEnrollment.php` - `app/Models/Subject.php` -
`app/Models/TeacherAssignment.php` - `app/Models/User.php` -
`app/Policies/SchoolPolicy.php` - `app/Policies/UserPolicy.php` -
`app/Providers/AppServiceProvider.php` -
`app/Services/Academic/AcademicCalendarService.php` -
`app/Services/Academic/MasterCatalogService.php` -
`app/Services/Auth/PortalAuthentication.php` -
`app/Services/Diagnostics/AdminDashboardAnalytics.php` -
`app/Services/Diagnostics/MonitoringScoringContract.php` -
`app/Services/Exams/AnswerAnalysisReportService.php` -
`app/Services/Exams/CohortItemReader.php` -
`app/Services/Exams/EssayGradingAccess.php` -
`app/Services/Exams/EssayGradingService.php` -
`app/Services/Exams/ExamAdmissionService.php` -
`app/Services/Exams/ExamAnswerCreditService.php` -
`app/Services/Exams/ExamAnswerEvaluationService.php` -
`app/Services/Exams/ExamAttemptService.php` -
`app/Services/Exams/ExamConfigurationService.php` -
`app/Services/Exams/ExamEngineAuditService.php` -
`app/Services/Exams/ExamFoundationService.php` -
`app/Services/Exams/ExamHeartbeatService.php` -
`app/Services/Exams/ExamItemAnalysisService.php` -
`app/Services/Exams/ExamLifecycleService.php` -
`app/Services/Exams/ExamMonitoringService.php` -
`app/Services/Exams/ExamPracticeService.php` -
`app/Services/Exams/ExamQuestionService.php` -
`app/Services/Exams/ExamReadinessService.php` -
`app/Services/Exams/ExamRecoveryService.php` -
`app/Services/Exams/ExamSecurityService.php` -
`app/Services/Exams/ExamSessionService.php` -
`app/Services/Exams/ExamSubmissionService.php` -
`app/Services/Exams/ItemStatisticsCalculator.php` -
`app/Services/Exams/MainExamClock.php` -
`app/Services/Exams/MainExamEngineService.php` -
`app/Services/Exams/MainExamQuestionService.php` -
`app/Services/Exams/PeriodParticipantCardService.php` -
`app/Services/Exams/PracticeClock.php` -
`app/Services/Exams/PracticeEngineService.php` -
`app/Services/Exams/PracticeQuestionService.php` -
`app/Services/Exams/RegularExamScoringService.php` -
`app/Services/Exams/ResultPublicationAccess.php` -
`app/Services/Exams/ResultPublicationService.php` -
`app/Services/Exams/ResultScopeOptions.php` -
`app/Services/Exams/ScoringCohortService.php` -
`app/Services/Questions/DraftRevision.php` -
`app/Services/Questions/ObjectiveCreditService.php` -
`app/Services/Questions/ObjectiveQuestionService.php` -
`app/Services/Questions/QuestionBankService.php` -
`app/Services/Questions/QuestionCreditService.php` -
`app/Services/Questions/QuestionImportCompiler.php` -
`app/Services/Questions/QuestionImportDocument.php` -
`app/Services/Questions/QuestionImportService.php` -
`app/Services/Questions/QuestionImportTemplate.php` -
`app/Services/Questions/QuestionMediaService.php` -
`app/Services/Questions/QuestionPublicationService.php` -
`app/Services/Questions/RichDocumentService.php` -
`app/Services/Questions/RichQuestionService.php` -
`app/Services/Questions/WrittenCreditService.php` -
`app/Services/Questions/WrittenQuestionService.php` -
`app/Services/Schools/LicenseService.php` -
`app/Services/Schools/SchoolBrandingService.php` -
`app/Services/Scoring/RegularScoringStrategy.php` -
`app/Services/Scoring/Research/ErbsV1.php` -
`app/Services/Scoring/Research/ResponseMatrix.php` -
`app/Services/Scoring/Research/ResponseResearchService.php` -
`app/Services/Scoring/ScoringStrategy.php` -
`app/Services/Students/StudentImportService.php` -
`app/Services/Students/StudentService.php` -
`app/Services/Students/StudentWorkbookService.php` -
`app/Services/Teachers/TeacherAssignmentService.php` -
`app/Services/Teachers/TeacherService.php` - `bootstrap/app.php` -
`composer.json` - `config/auth.php` - `config/navigation.php` -
`config/session.php` - `database/factories/SchoolFactory.php` -
`database/factories/UserFactory.php` -
`database/migrations/0001_01_01_000000_create_users_table.php` -
`database/migrations/0001_01_01_000001_create_cache_table.php` -
`database/migrations/0001_01_01_000002_create_jobs_table.php` -
`database/migrations/2026_11_30_124859_create_schools_table.php` -
`database/migrations/2026_11_30_124934_add_identity_fields_to_users_table.php` -
`database/migrations/2026_11_30_155306_add_branding_to_schools_table.php` -
`database/migrations/2026_11_30_155307_create_school_licenses_table.php` -
`database/migrations/2026_11_30_161837_create_academic_years_table.php` -
`database/migrations/2026_11_30_161838_create_semesters_table.php` -
`database/migrations/2026_11_30_163646_create_school_classes_table.php` -
`database/migrations/2026_11_30_163646_create_subjects_table.php` -
`database/migrations/2026_11_30_171920_add_teacher_assignment_reference_keys.php` -
`database/migrations/2026_11_30_171921_create_teacher_assignments_table.php` -
`database/migrations/2026_12_01_130127_add_gender_to_users_table.php` -
`database/migrations/2026_12_01_130128_create_student_enrollments_table.php` -
`database/migrations/2026_12_01_130128_create_student_imports_table.php` -
`database/migrations/2026_12_03_071323_create_question_bank_tables.php` -
`database/migrations/2026_12_03_123744_create_question_rich_content_and_media.php` -
`database/migrations/2026_12_03_132938_create_question_import_tables.php` -
`database/migrations/2026_12_03_140232_add_draft_revision_to_question_versions_table.php` -
`database/migrations/2026_12_03_164654_create_exam_foundation_tables.php` -
`database/migrations/2026_12_03_171152_add_exam_configuration_and_class_targets.php` -
`database/migrations/2026_12_03_174052_create_exam_version_questions_table.php` -
`database/migrations/2026_12_03_181841_add_practice_configuration_and_questions.php` -
`database/migrations/2026_12_03_185159_create_exam_session_tables.php` -
`database/migrations/2026_12_04_051224_create_exam_session_admissions_table.php` -
`database/migrations/2026_12_04_083826_create_exam_attempts_and_admission_recoveries_tables.php` -
`database/migrations/2026_12_04_094427_add_practice_engine_to_exam_attempts.php` -
`database/migrations/2026_12_05_053904_add_main_exam_engine_to_exam_attempts.php` -
`database/migrations/2026_12_05_061450_add_exam_main_autosave_support.php` -
`database/migrations/2026_12_05_072141_add_exam_security_to_attempts.php` -
`database/migrations/2026_12_06_025600_add_exam_finalization_indexes_to_attempts.php` -
`database/migrations/2026_12_06_051207_add_supervisor_controls_to_exam_attempts.php` -
`database/migrations/2026_12_06_125838_add_answer_evaluation_to_exam_attempts_and_questions.php` -
`database/migrations/2026_12_06_131517_create_exam_essay_grades_table.php` -
`database/migrations/2026_12_06_135008_create_exam_regular_scores_table.php` -
`database/migrations/2026_12_06_145354_create_exam_response_research_runs_table.php` -
`database/migrations/2026_12_06_150439_create_exam_result_publications_tables.php` -
`database/migrations/2026_12_06_160228_add_revision_to_exam_result_publications_table.php` -
`database/seeders/DatabaseSeeder.php` -
`docs/ANSWER_EVALUATION_ARCHITECTURE.md` - `docs/ARCHITECTURE.md` -
`docs/DATABASE_SCHEMA.md` - `docs/DECISIONS.md` -
`docs/DEVELOPMENT_PROGRESS.md` - `docs/ESSAY_GRADING_ARCHITECTURE.md` -
`docs/EXAM_ENGINE_ARCHITECTURE.md` -
`docs/EXAM_MANAGEMENT_ARCHITECTURE.md` -
`docs/F2_PARTICIPANT_CARD_QA.md` -
`docs/F3_PUBLICATION_INTERFACE_QA.md` -
`docs/F4_REPORTING_INTERFACE_QA.md` - `docs/FINAL_SYSTEM_SETTINGS.md` -
`docs/ITEM_ANALYSIS_ARCHITECTURE.md` -
`docs/MASTER_DATA_ARCHITECTURE.md` -
`docs/MONITORING_SCORING_ARCHITECTURE.md` -
`docs/PHASE_6_QA_HANDOFF.md` - `docs/PHASE_7_INTEGRATION.md` -
`docs/PROJECT_BLUEPRINT.md` - `docs/QA_AUTOMATION.md` -
`docs/QA_BACKLOG.md` - `docs/QUESTION_BANK_ARCHITECTURE.md` -
`docs/REGULAR_SCORING_ARCHITECTURE.md` -
`docs/REPORTING_ARCHITECTURE.md` -
`docs/SCORING_COHORT_ARCHITECTURE.md` -
`docs/SCORING_METHOD_RESEARCH.md` - `docs/TESTING_CHECKLIST.md` -
`package.json` - `phpunit.xml` - `resources/css/app.css` -
`resources/css/layout.css` - `resources/js/app.js` -
`resources/js/bootstrap.js` - `resources/js/components/app-shell.js` -
`resources/js/components/exam-autosave.js` -
`resources/js/components/exam-heartbeat.js` -
`resources/js/components/exam-monitor.js` -
`resources/js/components/exam-questions.js` -
`resources/js/components/objective-editor.js` -
`resources/js/components/rich-editor.js` -
`resources/js/components/rich-math.js` -
`resources/js/components/written-editor.js` -
`resources/views/admin/academic-years/form.blade.php` -
`resources/views/admin/academic-years/index.blade.php` -
`resources/views/admin/exam-cards/print.blade.php` -
`resources/views/admin/exam-packages/configuration.blade.php` -
`resources/views/admin/exam-packages/form.blade.php` -
`resources/views/admin/exam-packages/index.blade.php` -
`resources/views/admin/exam-packages/practice.blade.php` -
`resources/views/admin/exam-packages/questions.blade.php` -
`resources/views/admin/exam-packages/version.blade.php` -
`resources/views/admin/exam-packages/versions.blade.php` -
`resources/views/admin/exam-periods/form.blade.php` -
`resources/views/admin/exam-periods/index.blade.php` -
`resources/views/admin/exam-sessions/form.blade.php` -
`resources/views/admin/exam-sessions/index.blade.php` -
`resources/views/admin/exam-sessions/token.blade.php` -
`resources/views/admin/master-data/form.blade.php` -
`resources/views/admin/master-data/index.blade.php` -
`resources/views/admin/partials/dashboard-analytics.blade.php` -
`resources/views/admin/semesters/form.blade.php` -
`resources/views/admin/settings/edit.blade.php` -
`resources/views/admin/settings-hub.blade.php` -
`resources/views/admin/students/form.blade.php` -
`resources/views/admin/students/import.blade.php` -
`resources/views/admin/students/index.blade.php` -
`resources/views/admin/students/preview.blade.php` -
`resources/views/admin/teachers/assignments.blade.php` -
`resources/views/admin/teachers/form.blade.php` -
`resources/views/admin/teachers/index.blade.php` -
`resources/views/auth/login.blade.php` -
`resources/views/components/icon.blade.php` -
`resources/views/components/school-logo.blade.php` -
`resources/views/components/ui/badge.blade.php` -
`resources/views/components/ui/button.blade.php` -
`resources/views/components/ui/card.blade.php` -
`resources/views/components/ui/confirm.blade.php` -
`resources/views/components/ui/empty-state.blade.php` -
`resources/views/components/ui/flash.blade.php` -
`resources/views/components/ui/input.blade.php` -
`resources/views/components/ui/pagination.blade.php` -
`resources/views/components/ui/table.blade.php` -
`resources/views/dashboard/index.blade.php` -
`resources/views/errors/409.blade.php` -
`resources/views/exam-cards/index.blade.php` -
`resources/views/exam-cards/print.blade.php` -
`resources/views/layouts/app.blade.php` -
`resources/views/layouts/auth.blade.php` -
`resources/views/layouts/staff.blade.php` -
`resources/views/layouts/student.blade.php` -
`resources/views/partials/license-summary.blade.php` -
`resources/views/partials/sidebar.blade.php` -
`resources/views/partials/topbar.blade.php` -
`resources/views/question-bank/form.blade.php` -
`resources/views/question-bank/import/index.blade.php` -
`resources/views/question-bank/import/preview.blade.php` -
`resources/views/question-bank/index.blade.php` -
`resources/views/question-bank/partials/lifecycle.blade.php` -
`resources/views/question-bank/partials/objective-editor.blade.php` -
`resources/views/question-bank/partials/revision-token.blade.php` -
`resources/views/question-bank/partials/rich-toolbar.blade.php` -
`resources/views/question-bank/partials/written-editor.blade.php` -
`resources/views/question-bank/rich.blade.php` -
`resources/views/question-bank/version-detail.blade.php` -
`resources/views/question-bank/versions.blade.php` -
`resources/views/results/analysis.blade.php` -
`resources/views/results/history.blade.php` -
`resources/views/results/partials/scope-selector.blade.php` -
`resources/views/results/publication.blade.php` -
`resources/views/results/report.blade.php` -
`resources/views/results/student.blade.php` -
`resources/views/staff/essay-grading/index.blade.php` -
`resources/views/staff/essay-grading/show.blade.php` -
`resources/views/staff/exam-monitoring/index.blade.php` -
`resources/views/staff/exam-monitoring/participant.blade.php` -
`resources/views/staff/exam-monitoring/show.blade.php` -
`resources/views/staff/exam-recoveries/index.blade.php` -
`resources/views/staff/exam-security/index.blade.php` -
`resources/views/staff/exam-security/show.blade.php` -
`resources/views/student/exam-sessions/attempt.blade.php` -
`resources/views/student/exam-sessions/completion.blade.php` -
`resources/views/student/exam-sessions/index.blade.php` -
`resources/views/student/exam-sessions/main.blade.php` -
`resources/views/student/exam-sessions/practice.blade.php` -
`resources/views/student/exam-sessions/preparation.blade.php` -
`resources/views/student/exam-sessions/recovery.blade.php` -
`resources/views/student/exam-sessions/show.blade.php` -
`resources/views/teacher/students/index.blade.php` -
`resources/views/teacher/teaching/index.blade.php` -
`resources/views/welcome.blade.php` - `routes/console.php` -
`routes/web.php` - `tests/Feature/AcademicCalendarTest.php` -
`tests/Feature/AuthenticationTest.php` -
`tests/Feature/ExamAdmissionTest.php` -
`tests/Feature/ExamAttemptRecoveryTest.php` -
`tests/Feature/ExamAutosaveTest.php` -
`tests/Feature/ExamConfigurationTest.php` -
`tests/Feature/ExamEngineIntegrationTest.php` -
`tests/Feature/ExamFoundationTest.php` -
`tests/Feature/ExamManagementIntegrationTest.php` -
`tests/Feature/ExamMonitoringTest.php` -
`tests/Feature/ExamPracticeTest.php` -
`tests/Feature/ExamQuestionAssignmentTest.php` -
`tests/Feature/ExamSecurityTest.php` -
`tests/Feature/ExamSessionTest.php` -
`tests/Feature/ExamSubmissionTest.php` -
`tests/Feature/ExamSupervisorActionsTest.php` -
`tests/Feature/ExampleTest.php` -
`tests/Feature/FoundationIntegrationTest.php` -
`tests/Feature/IdentityFoundationTest.php` -
`tests/Feature/LayoutFoundationTest.php` -
`tests/Feature/MainExamEngineTest.php` -
`tests/Feature/MasterCatalogTest.php` -
`tests/Feature/MasterDataIntegrationTest.php` -
`tests/Feature/MonitoringScoringContractTest.php` -
`tests/Feature/ObjectiveQuestionEditorTest.php` -
`tests/Feature/PracticeEngineTest.php` -
`tests/Feature/QuestionBankFoundationTest.php` -
`tests/Feature/QuestionBankIntegrationTest.php` -
`tests/Feature/QuestionImportTest.php` -
`tests/Feature/RichQuestionMediaTest.php` -
`tests/Feature/SchoolSettingsTest.php` -
`tests/Feature/StudentImportTest.php` -
`tests/Feature/StudentManagementTest.php` -
`tests/Feature/TeacherManagementTest.php` -
`tests/Feature/WrittenQuestionEditorTest.php` -
`tests/JavaScript/exam-autosave.test.mjs` -
`tests/JavaScript/exam-heartbeat.test.mjs` -
`tests/JavaScript/exam-monitor.test.mjs` -
`tests/JavaScript/exam-security.test.mjs` -
`tests/JavaScript/exam-submission.test.mjs` -
`tests/Manual/mysql-quota-concurrency.php` -
`tests/Support/EssayGradingCases.php` -
`tests/Support/ExamAnswerEvaluationCases.php` -
`tests/Support/ExamItemAnalysisCases.php` -
`tests/Support/LegacyQuestionRevisionMiddleware.php` -
`tests/Support/RegularScoringCases.php` -
`tests/Support/ResultHistoryCases.php` -
`tests/Support/ResultPublicationCases.php` -
`tests/Support/ScoringCohortCases.php` - `tests/TestCase.php` -
`tests/Unit/ErbsV1Test.php` - `tests/Unit/ExampleTest.php` -
`tests/Unit/ItemStatisticsCalculatorTest.php` -
`tests/Unit/RegularScoringStrategyTest.php` -
`tests/Unit/ResponseMatrixTest.php` -
`tests/Unit/ResultScopeOptionsTest.php` \## Lampiran — inventaris test
Nama test dari 04-tests-inventory.txt, belum dijalankan.

``` text

PHPUnit 11.5.58 by Sebastian Bergmann and contributors.

Available tests:
 - Tests\Unit\ErbsV1Test::test_difficult_item_contributes_more
 - Tests\Unit\ErbsV1Test::test_partial_and_endpoints
 - Tests\Unit\ErbsV1Test::test_half_up
 - Tests\Unit\ErbsV1Test::test_no_centering
 - Tests\Unit\ErbsV1Test::test_regular_rejected
 - Tests\Unit\ErbsV1Test::test_duplicate_rejected
 - Tests\Unit\ErbsV1Test::test_invalid_credit_rejected
 - Tests\Unit\ExampleTest::test_that_true_is_true
 - Tests\Unit\ItemStatisticsCalculatorTest::test_item_statistics_empirical_difficulty_90_and_10_percent
 - Tests\Unit\ItemStatisticsCalculatorTest::test_item_statistics_distinct_credit_buckets_and_population_sd
 - Tests\Unit\ItemStatisticsCalculatorTest::test_item_statistics_absence_not_in_denominator
 - Tests\Unit\ItemStatisticsCalculatorTest::test_item_statistics_positive_item_rest_correlation
 - Tests\Unit\ItemStatisticsCalculatorTest::test_item_statistics_negative_item_rest_correlation
 - Tests\Unit\ItemStatisticsCalculatorTest::test_item_statistics_zero_item_rest_correlation
 - Tests\Unit\ItemStatisticsCalculatorTest::test_item_statistics_constant_item_and_constant_rest
 - Tests\Unit\ItemStatisticsCalculatorTest::test_item_statistics_single_item_has_no_rest
 - Tests\Unit\ItemStatisticsCalculatorTest::test_item_statistics_single_participant_is_not_calibration
 - Tests\Unit\ItemStatisticsCalculatorTest::test_item_statistics_six_types_and_ignores_manual_weights
 - Tests\Unit\ItemStatisticsCalculatorTest::test_item_statistics_rejects_credit_outside_range
 - Tests\Unit\ItemStatisticsCalculatorTest::test_item_statistics_rejects_blank_with_nonzero_credit
 - Tests\Unit\ItemStatisticsCalculatorTest::test_item_statistics_rejects_misaligned_question_version
 - Tests\Unit\ItemStatisticsCalculatorTest::test_item_statistics_rejects_duplicate_response
 - Tests\Unit\RegularScoringStrategyTest::test_regular_equal_ignores_individual_weights
 - Tests\Unit\RegularScoringStrategyTest::test_regular_per_question_relative_weights
 - Tests\Unit\RegularScoringStrategyTest::test_regular_by_type_distributes_type_total_not_per_item
 - Tests\Unit\RegularScoringStrategyTest::test_regular_rounds_only_final_value_half_up
 - Tests\Unit\RegularScoringStrategyTest::test_regular_by_type_exact_fractional_rounding
 - Tests\Unit\RegularScoringStrategyTest::test_regular_maximum_size_and_all_six_types
 - Tests\Unit\RegularScoringStrategyTest::test_regular_rejects_empty_items
 - Tests\Unit\RegularScoringStrategyTest::test_regular_rejects_invalid_credit
 - Tests\Unit\RegularScoringStrategyTest::test_regular_rejects_duplicate_question
 - Tests\Unit\RegularScoringStrategyTest::test_regular_rejects_invalid_individual_weight
 - Tests\Unit\RegularScoringStrategyTest::test_regular_rejects_invalid_type_total_and_composition
 - Tests\Unit\RegularScoringStrategyTest::test_regular_rejects_response_based_mode
 - Tests\Unit\ResponseMatrixTest::test_partial_credit_is_included
 - Tests\Unit\ResponseMatrixTest::test_missing_item_is_rejected
 - Tests\Unit\ResponseMatrixTest::test_invalid_credit_is_rejected
 - Tests\Unit\ResponseMatrixTest::test_empty_cohort_is_rejected
 - Tests\Unit\ResultScopeOptionsTest::test_normalize_keeps_only_a_valid_catalog_prefix
 - Tests\Feature\AcademicCalendarTest::test_admin_can_open_academic_year_pages
 - Tests\Feature\AcademicCalendarTest::test_admin_can_create_and_update_year
 - Tests\Feature\AcademicCalendarTest::test_search_and_status_filter_work
 - Tests\Feature\AcademicCalendarTest::test_duplicate_and_overlapping_years_are_rejected
 - Tests\Feature\AcademicCalendarTest::test_invalid_academic_year_dates_are_rejected
 - Tests\Feature\AcademicCalendarTest::test_admin_can_create_and_update_semesters
 - Tests\Feature\AcademicCalendarTest::test_invalid_semester_periods_are_rejected
 - Tests\Feature\AcademicCalendarTest::test_year_activation_preserves_school_isolation
 - Tests\Feature\AcademicCalendarTest::test_semester_activation_requires_active_year
 - Tests\Feature\AcademicCalendarTest::test_year_cannot_exclude_existing_semester_dates
 - Tests\Feature\AcademicCalendarTest::test_active_and_referenced_periods_cannot_be_deleted
 - Tests\Feature\AcademicCalendarTest::test_inactive_periods_can_be_deleted
 - Tests\Feature\AcademicCalendarTest::test_cross_school_resources_are_not_accessible
 - Tests\Feature\AcademicCalendarTest::test_protected_fields_and_non_admin_access_are_rejected
 - Tests\Feature\AcademicCalendarTest::test_dashboard_displays_current_academic_period
 - Tests\Feature\AcademicCalendarTest::test_database_rejects_cross_school_semester_relation
 - Tests\Feature\AuthenticationTest::test_login_portals_can_be_opened
 - Tests\Feature\AuthenticationTest::test_admin_can_login
 - Tests\Feature\AuthenticationTest::test_teacher_can_login
 - Tests\Feature\AuthenticationTest::test_student_can_login_using_nisn
 - Tests\Feature\AuthenticationTest::test_wrong_password_is_rejected
 - Tests\Feature\AuthenticationTest::test_invalid_nisn_is_rejected
 - Tests\Feature\AuthenticationTest::test_student_cannot_use_staff_portal
 - Tests\Feature\AuthenticationTest::test_staff_cannot_use_student_portal
 - Tests\Feature\AuthenticationTest::test_inactive_account_cannot_login
 - Tests\Feature\AuthenticationTest::test_inactive_school_cannot_login
 - Tests\Feature\AuthenticationTest::test_login_is_restricted_to_configured_school
 - Tests\Feature\AuthenticationTest::test_same_nisn_in_different_schools_is_isolated
 - Tests\Feature\AuthenticationTest::test_login_is_rate_limited_after_five_failures
 - Tests\Feature\AuthenticationTest::test_staff_can_use_remember_me
 - Tests\Feature\AuthenticationTest::test_guests_are_redirected_to_correct_portal
 - Tests\Feature\AuthenticationTest::test_authenticated_user_cannot_open_login_page
 - Tests\Feature\AuthenticationTest::test_wrong_role_cannot_access_dashboard
 - Tests\Feature\AuthenticationTest::test_inactive_logged_in_user_is_logged_out
 - Tests\Feature\AuthenticationTest::test_student_can_logout
 - Tests\Feature\ExamAdmissionTest::test_student_dashboard_link_and_empty_list
 - Tests\Feature\ExamAdmissionTest::test_only_scheduled_enrolled_sessions_are_visible
 - Tests\Feature\ExamAdmissionTest::test_detail_shows_wib_and_order_without_question_content
 - Tests\Feature\ExamAdmissionTest::test_other_student_cannot_read_or_join_session
 - Tests\Feature\ExamAdmissionTest::test_foreign_school_student_cannot_access_session
 - Tests\Feature\ExamAdmissionTest::test_staff_roles_cannot_use_student_admission
 - Tests\Feature\ExamAdmissionTest::test_early_access_is_rejected
 - Tests\Feature\ExamAdmissionTest::test_end_is_exclusive_and_session_cannot_be_joined
 - Tests\Feature\ExamAdmissionTest::test_draft_and_cancelled_sessions_cannot_be_joined
 - Tests\Feature\ExamAdmissionTest::test_correct_token_creates_one_hashed_browser_binding
 - Tests\Feature\ExamAdmissionTest::test_wrong_and_malformed_tokens_are_rejected
 - Tests\Feature\ExamAdmissionTest::test_expired_token_at_exact_boundary_is_rejected
 - Tests\Feature\ExamAdmissionTest::test_rotated_token_old_fails_new_succeeds
 - Tests\Feature\ExamAdmissionTest::test_no_token_issued_and_not_yet_valid_are_rejected
 - Tests\Feature\ExamAdmissionTest::test_same_browser_retry_and_rotation_do_not_create_new_grant
 - Tests\Feature\ExamAdmissionTest::test_other_browser_cannot_replace_grant_even_with_fresh_token
 - Tests\Feature\ExamAdmissionTest::test_preparation_requires_grant_and_escapes_instructions
 - Tests\Feature\ExamAdmissionTest::test_expired_license_blocks_new_admission
 - Tests\Feature\ExamAdmissionTest::test_deactivated_student_cannot_obtain_grant
 - Tests\Feature\ExamAdmissionTest::test_enrollment_drift_and_inactive_supervisors_are_rechecked
 - Tests\Feature\ExamAdmissionTest::test_pinned_version_revision_is_rechecked
 - Tests\Feature\ExamAdmissionTest::test_late_admission_requires_time_for_all_exams_and_practice
 - Tests\Feature\ExamAdmissionTest::test_obvious_mobile_browser_is_rejected
 - Tests\Feature\ExamAdmissionTest::test_token_attempts_are_throttled_and_html_error_does_not_flash_token
 - Tests\Feature\ExamAdmissionTest::test_admission_pages_are_private_and_utc_misconfiguration_fails_closed
 - Tests\Feature\ExamAttemptRecoveryTest::test_preparation_link_and_attempt_page_require_grant
 - Tests\Feature\ExamAttemptRecoveryTest::test_prepare_pins_version_and_never_starts_timer
 - Tests\Feature\ExamAttemptRecoveryTest::test_get_never_creates_attempt_and_output_has_no_question_content
 - Tests\Feature\ExamAttemptRecoveryTest::test_repeated_prepare_and_token_rotation_keep_attempt
 - Tests\Feature\ExamAttemptRecoveryTest::test_client_cannot_choose_version_or_status_and_must_confirm
 - Tests\Feature\ExamAttemptRecoveryTest::test_first_exam_selected_and_later_exam_locked
 - Tests\Feature\ExamAttemptRecoveryTest::test_new_version_of_package_does_not_replace_pinned_attempt
 - Tests\Feature\ExamAttemptRecoveryTest::test_attempt_rechecks_remaining_time_and_license
 - Tests\Feature\ExamAttemptRecoveryTest::test_other_browser_cannot_prepare_or_read_attempt
 - Tests\Feature\ExamAttemptRecoveryTest::test_attempt_scope_other_student_and_staff
 - Tests\Feature\ExamAttemptRecoveryTest::test_recovery_requires_existing_grant_and_different_browser
 - Tests\Feature\ExamAttemptRecoveryTest::test_recovery_request_is_bound_and_idempotent_without_transfer
 - Tests\Feature\ExamAttemptRecoveryTest::test_recovery_status_is_visible_only_to_requesting_browser
 - Tests\Feature\ExamAttemptRecoveryTest::test_admin_approval_transfers_grant_and_keeps_prepared_attempt
 - Tests\Feature\ExamAttemptRecoveryTest::test_old_browser_loses_access_after_transfer
 - Tests\Feature\ExamAttemptRecoveryTest::test_assigned_teacher_can_list_and_approve
 - Tests\Feature\ExamAttemptRecoveryTest::test_unassigned_teacher_cannot_read_or_decide
 - Tests\Feature\ExamAttemptRecoveryTest::test_foreign_school_staff_and_student_cannot_decide
 - Tests\Feature\ExamAttemptRecoveryTest::test_rejection_keeps_binding_and_records_staff_reason
 - Tests\Feature\ExamAttemptRecoveryTest::test_expiry_exact_boundary_blocks_approval
 - Tests\Feature\ExamAttemptRecoveryTest::test_approval_supersedes_other_tickets_and_cannot_replay
 - Tests\Feature\ExamAttemptRecoveryTest::test_recovery_rechecks_license_and_enrollment_before_approval
 - Tests\Feature\ExamAttemptRecoveryTest::test_started_attempt_cannot_use_pre_attempt_recovery
 - Tests\Feature\ExamAttemptRecoveryTest::test_staff_decision_is_atomic_on_audit_failure
 - Tests\Feature\ExamAttemptRecoveryTest::test_recovery_rejects_protected_fields_and_requires_confirmation
 - Tests\Feature\ExamAutosaveTest::test_page_has_autosave_and_manual_fallback_without_private_data
 - Tests\Feature\ExamAutosaveTest::test_sync_acknowledges_only_committed_answer_and_flag
 - Tests\Feature\ExamAutosaveTest::test_retry_same_request_does_not_write_again
 - Tests\Feature\ExamAutosaveTest::test_same_id_with_changed_payload_is_conflict
 - Tests\Feature\ExamAutosaveTest::test_stale_new_request_cannot_overwrite
 - Tests\Feature\ExamAutosaveTest::test_old_ack_exposes_current_revision_without_reapplying
 - Tests\Feature\ExamAutosaveTest::test_sequential_next_retry_works_after_position_advanced
 - Tests\Feature\ExamAutosaveTest::test_sequential_go_and_skip_are_rejected
 - Tests\Feature\ExamAutosaveTest::test_free_navigation_saves_answer_flag_and_resume_position_together
 - Tests\Feature\ExamAutosaveTest::test_invalid_destination_rolls_back_everything
 - Tests\Feature\ExamAutosaveTest::test_last_question_next_does_not_submit_or_save
 - Tests\Feature\ExamAutosaveTest::test_flag_blank_answer_and_unflag_without_counting_as_answered
 - Tests\Feature\ExamAutosaveTest::test_invalid_request_id_missing_answer_and_protected_fields_rejected
 - Tests\Feature\ExamAutosaveTest::test_invalid_option_does_not_consume_request_id_or_revision
 - Tests\Feature\ExamAutosaveTest::test_multiple_choice_sync_and_clear
 - Tests\Feature\ExamAutosaveTest::test_categorical_map_key_order_does_not_change_retry_fingerprint
 - Tests\Feature\ExamAutosaveTest::test_matching_invalid_duplicate_target_not_saved
 - Tests\Feature\ExamAutosaveTest::test_written_answers_keep_length_bounds_and_escaping
 - Tests\Feature\ExamAutosaveTest::test_deadline_rejects_new_and_replayed_sync
 - Tests\Feature\ExamAutosaveTest::test_sync_before_main_start_is_rejected
 - Tests\Feature\ExamAutosaveTest::test_wrong_attempt_and_browser_cannot_read_receipt
 - Tests\Feature\ExamAutosaveTest::test_other_student_foreign_school_and_staff_cannot_sync
 - Tests\Feature\ExamAutosaveTest::test_recovery_preserves_answer_flag_position_clock_and_revokes_old_browser
 - Tests\Feature\ExamAutosaveTest::test_receipt_failure_rolls_back_answer_flag_position_and_revision
 - Tests\Feature\ExamAutosaveTest::test_manual_fallback_keeps_flag_and_shares_revision_guard
 - Tests\Feature\ExamConfigurationTest::test_configuration_routes_and_initial_page
 - Tests\Feature\ExamConfigurationTest::test_configuration_saves_multiple_classes_and_canonical_types
 - Tests\Feature\ExamConfigurationTest::test_class_replacement_does_not_create_new_version
 - Tests\Feature\ExamConfigurationTest::test_invalid_class_lists_are_rejected
 - Tests\Feature\ExamConfigurationTest::test_inactive_class_is_rejected
 - Tests\Feature\ExamConfigurationTest::test_class_from_different_year_is_rejected_and_hidden
 - Tests\Feature\ExamConfigurationTest::test_class_from_other_school_is_rejected_and_hidden
 - Tests\Feature\ExamConfigurationTest::test_duration_boundaries_and_integer_validation
 - Tests\Feature\ExamConfigurationTest::test_minimum_submit_time_is_saved_and_validated
 - Tests\Feature\ExamConfigurationTest::test_switch_to_flexible_or_blocking_removes_minimum
 - Tests\Feature\ExamConfigurationTest::test_navigation_and_randomization_flags_are_validated_and_persisted
 - Tests\Feature\ExamConfigurationTest::test_equal_and_per_question_modes_do_not_accept_type_weights
 - Tests\Feature\ExamConfigurationTest::test_type_weights_are_saved_with_exact_total
 - Tests\Feature\ExamConfigurationTest::test_invalid_type_weight_total_keys_and_values_are_rejected
 - Tests\Feature\ExamConfigurationTest::test_response_based_mode_has_no_manual_weights_or_formula
 - Tests\Feature\ExamConfigurationTest::test_security_tolerance_and_fixed_policy_cannot_be_bypassed
 - Tests\Feature\ExamConfigurationTest::test_configuration_and_metadata_reject_protected_fields
 - Tests\Feature\ExamConfigurationTest::test_metadata_and_configuration_share_revision_guard
 - Tests\Feature\ExamConfigurationTest::test_missing_or_wrong_version_reference_is_rejected
 - Tests\Feature\ExamConfigurationTest::test_published_version_is_read_only
 - Tests\Feature\ExamConfigurationTest::test_inactive_subject_or_archived_period_blocks_configuration
 - Tests\Feature\ExamConfigurationTest::test_other_school_packages_and_non_admin_roles_are_blocked
 - Tests\Feature\ExamConfigurationTest::test_invalid_update_preserves_config_classes_and_revision
 - Tests\Feature\ExamConfigurationTest::test_failure_during_version_save_rolls_back_class_replacement
 - Tests\Feature\ExamConfigurationTest::test_composite_foreign_key_blocks_cross_school_target
 - Tests\Feature\ExamEngineIntegrationTest::test_active_main_continues_after_license_expiry
 - Tests\Feature\ExamEngineIntegrationTest::test_started_practice_and_same_attempt_main_survive_license_expiry
 - Tests\Feature\ExamEngineIntegrationTest::test_master_data_drift_does_not_stop_started_attempt
 - Tests\Feature\ExamEngineIntegrationTest::test_prepared_attempt_does_not_bypass_expired_license
 - Tests\Feature\ExamEngineIntegrationTest::test_next_exam_requires_fresh_eligibility_after_first_submission
 - Tests\Feature\ExamEngineIntegrationTest::test_active_recovery_after_license_expiry_preserves_snapshot_and_revokes_old_browser
 - Tests\Feature\ExamEngineIntegrationTest::test_recovery_of_completed_practice_is_continuation_not_new_admission
 - Tests\Feature\ExamEngineIntegrationTest::test_pre_start_recovery_remains_strict
 - Tests\Feature\ExamEngineIntegrationTest::test_account_revocation_still_stops_active_access_but_not_worker
 - Tests\Feature\ExamEngineIntegrationTest::test_active_continuation_still_rejects_corrupt_pinned_revision
 - Tests\Feature\ExamEngineIntegrationTest::test_fabricated_active_status_cannot_bypass_eligibility
 - Tests\Feature\ExamEngineIntegrationTest::test_security_block_remains_enforced_after_eligibility_drift
 - Tests\Feature\ExamEngineIntegrationTest::test_historical_validation_does_not_relax_default_publication_validation
 - Tests\Feature\ExamEngineIntegrationTest::test_audit_accepts_prepared_practice_and_completed_practice
 - Tests\Feature\ExamEngineIntegrationTest::test_audit_accepts_manual_submission_and_never_writes
 - Tests\Feature\ExamEngineIntegrationTest::test_audit_detects_due_then_passes_after_worker
 - Tests\Feature\ExamEngineIntegrationTest::test_audit_scope_and_invalid_school_option
 - Tests\Feature\ExamEngineIntegrationTest::test_audit_reports_invalid_clock_and_worker_does_not_ignore_missing_deadline
 - Tests\Feature\ExamEngineIntegrationTest::test_audit_and_worker_reject_corrupt_snapshot
 - Tests\Feature\ExamEngineIntegrationTest::test_audit_rejects_corrupt_stored_response_without_exposing_it
 - Tests\Feature\ExamEngineIntegrationTest::test_audit_rejects_corrupt_practice_response
 - Tests\Feature\ExamEngineIntegrationTest::test_audit_rejects_inconsistent_receipt
 - Tests\Feature\ExamEngineIntegrationTest::test_audit_accepts_security_history_and_detects_counter_drift
 - Tests\Feature\ExamEngineIntegrationTest::test_audit_rejects_nonterminal_gap_in_multi_exam_sequence
 - Tests\Feature\ExamEngineIntegrationTest::test_full_lifecycle_two_exams_with_audit_and_terminal_retry
 - Tests\Feature\ExamFoundationTest::test_admin_routes_and_empty_pages
 - Tests\Feature\ExamFoundationTest::test_period_creation_uses_server_calendar_and_school
 - Tests\Feature\ExamFoundationTest::test_period_dates_must_fit_semester
 - Tests\Feature\ExamFoundationTest::test_period_rejects_bad_dates_and_code
 - Tests\Feature\ExamFoundationTest::test_duplicate_code_is_rejected_case_insensitively
 - Tests\Feature\ExamFoundationTest::test_overlapping_periods_with_distinct_codes_are_allowed
 - Tests\Feature\ExamFoundationTest::test_period_rejects_server_owned_fields
 - Tests\Feature\ExamFoundationTest::test_period_update_advances_revision
 - Tests\Feature\ExamFoundationTest::test_stale_period_and_missing_revision_are_rejected
 - Tests\Feature\ExamFoundationTest::test_period_identity_cannot_be_reassigned
 - Tests\Feature\ExamFoundationTest::test_empty_period_can_be_archived_with_confirmation
 - Tests\Feature\ExamFoundationTest::test_archived_period_blocks_updates_and_package_creation
 - Tests\Feature\ExamFoundationTest::test_package_creates_exactly_one_draft_version
 - Tests\Feature\ExamFoundationTest::test_nonempty_period_cannot_be_archived_or_have_dates_changed
 - Tests\Feature\ExamFoundationTest::test_package_update_preserves_version_and_identity
 - Tests\Feature\ExamFoundationTest::test_stale_or_wrong_package_version_is_rejected
 - Tests\Feature\ExamFoundationTest::test_package_rejects_protected_fields_and_identity_changes
 - Tests\Feature\ExamFoundationTest::test_published_version_cannot_be_edited
 - Tests\Feature\ExamFoundationTest::test_inactive_subject_blocks_new_packages_and_edits
 - Tests\Feature\ExamFoundationTest::test_other_school_calendar_period_and_subject_are_rejected
 - Tests\Feature\ExamFoundationTest::test_other_school_records_are_hidden_on_read_and_write
 - Tests\Feature\ExamFoundationTest::test_teacher_and_student_cannot_manage_exam_foundation
 - Tests\Feature\ExamFoundationTest::test_fresh_admin_authorization_is_checked_inside_transaction
 - Tests\Feature\ExamFoundationTest::test_cross_school_package_foreign_key_is_enforced
 - Tests\Feature\ExamFoundationTest::test_failed_version_creation_rolls_back_package_and_period_revision
 - Tests\Feature\ExamManagementIntegrationTest::test_lifecycle_routes_forms_and_history
 - Tests\Feature\ExamManagementIntegrationTest::test_publish_preserves_config_and_assignments_and_increments_revision
 - Tests\Feature\ExamManagementIntegrationTest::test_incomplete_package_and_missing_confirmation_are_rejected
 - Tests\Feature\ExamManagementIntegrationTest::test_corrupt_config_is_rejected_without_revision_change
 - Tests\Feature\ExamManagementIntegrationTest::test_missing_practice_is_rejected
 - Tests\Feature\ExamManagementIntegrationTest::test_missing_main_questions_are_rejected
 - Tests\Feature\ExamManagementIntegrationTest::test_composition_mismatch_blocks_publication
 - Tests\Feature\ExamManagementIntegrationTest::test_unpublished_question_reference_blocks_publication
 - Tests\Feature\ExamManagementIntegrationTest::test_corrupt_question_scoring_blocks_publication
 - Tests\Feature\ExamManagementIntegrationTest::test_overlap_and_noncontiguous_positions_block_publication
 - Tests\Feature\ExamManagementIntegrationTest::test_published_package_rejects_all_existing_write_routes
 - Tests\Feature\ExamManagementIntegrationTest::test_revision_copies_all_rows_and_old_version_remains_immutable
 - Tests\Feature\ExamManagementIntegrationTest::test_stale_publish_and_repeat_revision_are_rejected
 - Tests\Feature\ExamManagementIntegrationTest::test_history_is_scoped_to_package_school_and_role
 - Tests\Feature\ExamManagementIntegrationTest::test_schedule_requires_publication_and_fresh_plan
 - Tests\Feature\ExamManagementIntegrationTest::test_scheduling_freezes_roster_order_and_clears_planning_token
 - Tests\Feature\ExamManagementIntegrationTest::test_schedule_rejects_expired_and_missing_license
 - Tests\Feature\ExamManagementIntegrationTest::test_license_must_cover_session_end_and_past_start_is_rejected
 - Tests\Feature\ExamManagementIntegrationTest::test_roster_drift_requires_resave_and_is_not_silently_changed
 - Tests\Feature\ExamManagementIntegrationTest::test_deactivated_participant_and_supervisor_block_scheduling
 - Tests\Feature\ExamManagementIntegrationTest::test_scheduled_session_pins_old_version_after_second_publication
 - Tests\Feature\ExamManagementIntegrationTest::test_scheduled_token_rotation_is_hashed_and_bound_to_window
 - Tests\Feature\ExamManagementIntegrationTest::test_cancel_scheduled_before_start_but_not_at_start
 - Tests\Feature\ExamManagementIntegrationTest::test_schedule_checks_conflicts_again_and_keeps_plan_on_failure
 - Tests\Feature\ExamManagementIntegrationTest::test_schedule_rejects_stale_and_protected_inputs_and_non_admin
 - Tests\Feature\ExamMonitoringTest::test_admin_lists_scheduled_sessions_not_drafts
 - Tests\Feature\ExamMonitoringTest::test_assigned_teacher_can_list_view_poll_and_view_detail
 - Tests\Feature\ExamMonitoringTest::test_unassigned_teacher_cannot_access_any_session_endpoint
 - Tests\Feature\ExamMonitoringTest::test_student_cannot_open_staff_monitoring_routes
 - Tests\Feature\ExamMonitoringTest::test_foreign_school_staff_cannot_list_or_access_session
 - Tests\Feature\ExamMonitoringTest::test_non_roster_student_cannot_be_accessed_by_detail_id
 - Tests\Feature\ExamMonitoringTest::test_roster_includes_students_without_grant_or_attempt
 - Tests\Feature\ExamMonitoringTest::test_admission_without_preparation_is_not_started_with_admitted_flag
 - Tests\Feature\ExamMonitoringTest::test_prepared_attempt_has_no_running_countdown
 - Tests\Feature\ExamMonitoringTest::test_practice_counts_saved_practice_answers_only
 - Tests\Feature\ExamMonitoringTest::test_completed_practice_is_not_completed_exam
 - Tests\Feature\ExamMonitoringTest::test_main_counts_answers_flags_and_remaining_time
 - Tests\Feature\ExamMonitoringTest::test_due_main_is_not_complete_until_worker_commits
 - Tests\Feature\ExamMonitoringTest::test_blocked_state_and_security_counter_visible
 - Tests\Feature\ExamMonitoringTest::test_worker_completes_blocked_attempt_without_historic_live_block
 - Tests\Feature\ExamMonitoringTest::test_manual_submission_marks_one_exam_complete
 - Tests\Feature\ExamMonitoringTest::test_first_submission_does_not_complete_two_exam_session
 - Tests\Feature\ExamMonitoringTest::test_two_exam_session_completed_only_after_both_terminal
 - Tests\Feature\ExamMonitoringTest::test_closed_session_without_attempt_is_not_falsely_submitted
 - Tests\Feature\ExamMonitoringTest::test_activity_uses_server_recorded_time_and_school_timezone
 - Tests\Feature\ExamMonitoringTest::test_detail_includes_security_and_recovery_history_without_hashes
 - Tests\Feature\ExamMonitoringTest::test_poll_is_private_and_explicitly_projects_only_safe_metadata
 - Tests\Feature\ExamMonitoringTest::test_monitoring_queries_do_not_modify_exam_tables
 - Tests\Feature\ExamMonitoringTest::test_pagination_summary_covers_entire_roster_not_only_page
 - Tests\Feature\ExamMonitoringTest::test_missing_active_deadline_is_inconsistent_not_completed
 - Tests\Feature\ExamPracticeTest::test_practice_routes_and_unconfigured_default_are_available
 - Tests\Feature\ExamPracticeTest::test_unconfigured_exam_cannot_save_practice
 - Tests\Feature\ExamPracticeTest::test_practice_saves_config_and_does_not_change_main_exam_duration_or_scoring
 - Tests\Feature\ExamPracticeTest::test_all_six_types_are_available_for_practice_without_weight_storage
 - Tests\Feature\ExamPracticeTest::test_invalid_practice_duration_is_rejected
 - Tests\Feature\ExamPracticeTest::test_blank_and_oversized_instructions_are_rejected
 - Tests\Feature\ExamPracticeTest::test_practice_requires_at_least_one_and_at_most_twenty_questions
 - Tests\Feature\ExamPracticeTest::test_invalid_selection_json_shape_is_rejected
 - Tests\Feature\ExamPracticeTest::test_practice_cannot_be_disabled_or_given_scoring_fields
 - Tests\Feature\ExamPracticeTest::test_catalog_excludes_main_questions_and_does_not_expose_keys
 - Tests\Feature\ExamPracticeTest::test_main_catalog_excludes_practice_questions
 - Tests\Feature\ExamPracticeTest::test_catalog_filters_random_selection_and_excludes_existing_main_identity
 - Tests\Feature\ExamPracticeTest::test_practice_rejects_main_question_even_when_version_is_different
 - Tests\Feature\ExamPracticeTest::test_main_save_rejects_practice_question_even_when_version_is_different
 - Tests\Feature\ExamPracticeTest::test_duplicate_versions_and_duplicate_identities_are_rejected
 - Tests\Feature\ExamPracticeTest::test_unknown_draft_and_wrong_subject_versions_are_rejected
 - Tests\Feature\ExamPracticeTest::test_practice_keeps_pinned_historical_version_until_explicit_replacement
 - Tests\Feature\ExamPracticeTest::test_reorder_and_remove_preserve_contiguous_positions
 - Tests\Feature\ExamPracticeTest::test_stale_practice_revision_conflicts_with_main_and_config_changes
 - Tests\Feature\ExamPracticeTest::test_stale_main_and_practice_tabs_cannot_overwrite_after_practice_save
 - Tests\Feature\ExamPracticeTest::test_published_package_and_wrong_version_cannot_change_practice
 - Tests\Feature\ExamPracticeTest::test_invalid_replacement_preserves_configuration_rows_and_revision
 - Tests\Feature\ExamPracticeTest::test_transaction_rolls_back_practice_rows_and_settings_after_version_save_failure
 - Tests\Feature\ExamPracticeTest::test_cross_school_package_question_and_database_reference_are_blocked
 - Tests\Feature\ExamPracticeTest::test_teacher_and_student_cannot_access_practice_admin_routes
 - Tests\Feature\ExamQuestionAssignmentTest::test_routes_and_empty_configured_editor
 - Tests\Feature\ExamQuestionAssignmentTest::test_unconfigured_package_requires_configuration_before_assignment
 - Tests\Feature\ExamQuestionAssignmentTest::test_catalog_excludes_draft_and_other_subject_and_never_returns_keys
 - Tests\Feature\ExamQuestionAssignmentTest::test_catalog_filters_title_competency_and_type
 - Tests\Feature\ExamQuestionAssignmentTest::test_catalog_uses_latest_published_even_with_newer_draft
 - Tests\Feature\ExamQuestionAssignmentTest::test_random_selection_respects_filter_excludes_selected_and_does_not_write
 - Tests\Feature\ExamQuestionAssignmentTest::test_all_six_types_are_assigned_with_version_ids_and_preserve_scoring
 - Tests\Feature\ExamQuestionAssignmentTest::test_reorder_replace_and_clear_keep_exam_version_and_advance_revision
 - Tests\Feature\ExamQuestionAssignmentTest::test_individual_weights_are_relative_points_and_survive_mode_change
 - Tests\Feature\ExamQuestionAssignmentTest::test_invalid_weights_are_rejected
 - Tests\Feature\ExamQuestionAssignmentTest::test_invalid_json_shape_and_protected_fields_are_rejected
 - Tests\Feature\ExamQuestionAssignmentTest::test_nested_payload_cannot_set_position_or_question_identity
 - Tests\Feature\ExamQuestionAssignmentTest::test_duplicate_version_and_distinct_versions_of_same_question_are_rejected
 - Tests\Feature\ExamQuestionAssignmentTest::test_selection_limit_rejects_more_than_200_rows
 - Tests\Feature\ExamQuestionAssignmentTest::test_draft_unknown_and_wrong_subject_versions_are_rejected
 - Tests\Feature\ExamQuestionAssignmentTest::test_pinned_version_survives_new_publication_and_can_be_explicitly_replaced
 - Tests\Feature\ExamQuestionAssignmentTest::test_type_weight_composition_warnings_are_recomputed
 - Tests\Feature\ExamQuestionAssignmentTest::test_response_based_selection_does_not_change_scoring_configuration
 - Tests\Feature\ExamQuestionAssignmentTest::test_stale_assignment_conflicts_with_configuration_and_other_assignments
 - Tests\Feature\ExamQuestionAssignmentTest::test_wrong_exam_version_and_published_exam_version_cannot_be_mutated
 - Tests\Feature\ExamQuestionAssignmentTest::test_invalid_replacement_preserves_all_existing_rows_and_revision
 - Tests\Feature\ExamQuestionAssignmentTest::test_transaction_rolls_back_selection_after_version_save_failure
 - Tests\Feature\ExamQuestionAssignmentTest::test_cross_school_package_catalog_and_question_ids_are_blocked
 - Tests\Feature\ExamQuestionAssignmentTest::test_teacher_and_student_cannot_access_admin_assignment_routes
 - Tests\Feature\ExamQuestionAssignmentTest::test_database_rejects_cross_school_question_version_reference
 - Tests\Feature\ExamSecurityTest::test_main_page_has_fullscreen_gate_and_published_tolerance
 - Tests\Feature\ExamSecurityTest::test_first_report_is_counted_and_uses_server_time
 - Tests\Feature\ExamSecurityTest::test_same_event_id_replayed_without_increment
 - Tests\Feature\ExamSecurityTest::test_event_id_reuse_with_different_kind_is_rejected
 - Tests\Feature\ExamSecurityTest::test_clustered_fullscreen_and_visibility_are_deduplicated
 - Tests\Feature\ExamSecurityTest::test_suppressed_event_retry_never_becomes_counted
 - Tests\Feature\ExamSecurityTest::test_boundary_three_seconds_counts_new_report
 - Tests\Feature\ExamSecurityTest::test_tolerance_two_blocks_third_not_second
 - Tests\Feature\ExamSecurityTest::test_zero_tolerance_blocks_first_and_more_events_do_not_increment
 - Tests\Feature\ExamSecurityTest::test_block_hides_questions_and_keeps_deadline
 - Tests\Feature\ExamSecurityTest::test_block_rejects_manual_sync_and_start_retry
 - Tests\Feature\ExamSecurityTest::test_block_rejects_media_before_lookup
 - Tests\Feature\ExamSecurityTest::test_block_rejects_receipt_replay_and_preserves_answer_flag_position
 - Tests\Feature\ExamSecurityTest::test_report_strict_payload_and_network_not_violation
 - Tests\Feature\ExamSecurityTest::test_report_wrong_attempt_and_before_main_rejected
 - Tests\Feature\ExamSecurityTest::test_report_exact_deadline_rejected
 - Tests\Feature\ExamSecurityTest::test_wrong_browser_other_student_and_staff_cannot_report
 - Tests\Feature\ExamSecurityTest::test_admin_can_unblock_and_audit_without_resetting_clock
 - Tests\Feature\ExamSecurityTest::test_assigned_teacher_can_unblock_unassigned_cannot_view_or_unblock
 - Tests\Feature\ExamSecurityTest::test_foreign_school_staff_and_student_cannot_unblock
 - Tests\Feature\ExamSecurityTest::test_unblock_requires_reason_confirmation_and_current_epoch
 - Tests\Feature\ExamSecurityTest::test_unblock_after_deadline_rejected
 - Tests\Feature\ExamSecurityTest::test_old_epoch_and_old_answer_revision_rejected_after_unblock
 - Tests\Feature\ExamSecurityTest::test_recovery_does_not_clear_block_or_grant_old_browser_access
 - Tests\Feature\ExamSecurityTest::test_event_failure_rolls_back_block_and_counter
 - Tests\Feature\ExamSessionTest::test_admin_routes_empty_index_and_create_form
 - Tests\Feature\ExamSessionTest::test_session_creation_pins_order_duration_and_utc
 - Tests\Feature\ExamSessionTest::test_http_create_and_search
 - Tests\Feature\ExamSessionTest::test_enrollment_snapshots_active_students_and_supports_class_splitting
 - Tests\Feature\ExamSessionTest::test_schedule_must_include_practice_and_all_main_exams
 - Tests\Feature\ExamSessionTest::test_schedule_must_fit_period_and_be_positive
 - Tests\Feature\ExamSessionTest::test_invalid_datetime_and_token_ttl_are_rejected
 - Tests\Feature\ExamSessionTest::test_duplicate_code_is_case_insensitive
 - Tests\Feature\ExamSessionTest::test_duplicate_and_invalid_version_refs_are_rejected
 - Tests\Feature\ExamSessionTest::test_unconfigured_package_and_wrong_period_are_rejected
 - Tests\Feature\ExamSessionTest::test_all_classes_must_be_targeted_by_every_package
 - Tests\Feature\ExamSessionTest::test_inactive_or_empty_classes_are_rejected
 - Tests\Feature\ExamSessionTest::test_only_active_same_school_teachers_can_supervise
 - Tests\Feature\ExamSessionTest::test_overlapping_participant_schedules_are_rejected
 - Tests\Feature\ExamSessionTest::test_overlapping_supervisors_and_adjacent_windows
 - Tests\Feature\ExamSessionTest::test_same_student_cannot_repeat_package_across_sessions
 - Tests\Feature\ExamSessionTest::test_session_update_refreshes_roster_and_revision
 - Tests\Feature\ExamSessionTest::test_stale_session_revision_and_protected_fields_are_rejected
 - Tests\Feature\ExamSessionTest::test_package_revision_change_requires_explicit_reselection
 - Tests\Feature\ExamSessionTest::test_token_is_hashed_window_bounded_rotated_and_not_serialized
 - Tests\Feature\ExamSessionTest::test_update_invalidates_token_and_expired_session_cannot_issue
 - Tests\Feature\ExamSessionTest::test_cancel_releases_conflicts_and_keeps_history
 - Tests\Feature\ExamSessionTest::test_cross_school_and_non_admin_access_are_denied
 - Tests\Feature\ExamSessionTest::test_failed_replacement_rolls_back_session_and_child_rows
 - Tests\Feature\ExamSessionTest::test_composite_foreign_key_rejects_foreign_school_participant
 - Tests\Feature\ExamSubmissionTest::test_main_page_has_submission_rule_and_completion_route
 - Tests\Feature\ExamSubmissionTest::test_flexible_submit_uses_server_time_and_preserves_answers_flags_receipts
 - Tests\Feature\ExamSubmissionTest::test_submit_allows_blank_answers_without_fabricating_answers
 - Tests\Feature\ExamSubmissionTest::test_submit_is_idempotent_even_with_old_revision
 - Tests\Feature\ExamSubmissionTest::test_minimum_rejects_before_boundary_and_accepts_at_boundary
 - Tests\Feature\ExamSubmissionTest::test_blocking_rejects_manual_and_auto_submits_at_deadline
 - Tests\Feature\ExamSubmissionTest::test_timeout_intent_cannot_submit_early_even_flexible
 - Tests\Feature\ExamSubmissionTest::test_submit_rejects_unknown_fields_confirmation_and_intent
 - Tests\Feature\ExamSubmissionTest::test_stale_submit_does_not_discard_new_answer
 - Tests\Feature\ExamSubmissionTest::test_submission_requires_main_start
 - Tests\Feature\ExamSubmissionTest::test_blocked_manual_submit_rejected_but_timeout_allowed
 - Tests\Feature\ExamSubmissionTest::test_late_timeout_uses_original_deadline_and_ignores_stale_revision
 - Tests\Feature\ExamSubmissionTest::test_other_browser_cannot_submit_or_read_completion
 - Tests\Feature\ExamSubmissionTest::test_other_student_staff_and_foreign_student_cannot_submit
 - Tests\Feature\ExamSubmissionTest::test_wrong_attempt_id_is_scoped_to_owner_and_session
 - Tests\Feature\ExamSubmissionTest::test_scheduler_does_not_finalize_before_deadline
 - Tests\Feature\ExamSubmissionTest::test_scheduler_finalizes_without_request_even_after_session_end_and_license_expiry
 - Tests\Feature\ExamSubmissionTest::test_scheduler_finalizes_blocked_attempt_and_repeated_run_is_noop
 - Tests\Feature\ExamSubmissionTest::test_scheduler_finishes_practice_only_and_never_creates_main
 - Tests\Feature\ExamSubmissionTest::test_never_started_main_not_fabricated_after_session_end
 - Tests\Feature\ExamSubmissionTest::test_terminal_locks_main_answer_sync_media_and_start
 - Tests\Feature\ExamSubmissionTest::test_next_exam_requires_new_preparation_and_practice_and_old_submit_cannot_affect_it
 - Tests\Feature\ExamSubmissionTest::test_progress_after_first_deadline_allows_next_if_time_sufficient
 - Tests\Feature\ExamSubmissionTest::test_completion_is_read_only_after_session_end_and_hides_internal_data
 - Tests\Feature\ExamSubmissionTest::test_failed_finalization_rolls_back_and_scheduler_reports_failure
 - Tests\Feature\ExamSubmissionTest::test_evaluation_manual_submit_marks_only_attempt_pending
 - Tests\Feature\ExamSubmissionTest::test_evaluation_browser_timeout_marks_pending
 - Tests\Feature\ExamSubmissionTest::test_evaluation_finalizer_marks_pending
 - Tests\Feature\ExamSubmissionTest::test_evaluation_all_six_question_types
 - Tests\Feature\ExamSubmissionTest::test_evaluation_unanswered_questions
 - Tests\Feature\ExamSubmissionTest::test_evaluation_wrong_answer_is_zero
 - Tests\Feature\ExamSubmissionTest::test_evaluation_partial_credit_decimal_precision
 - Tests\Feature\ExamSubmissionTest::test_evaluation_short_answer_partial_credit
 - Tests\Feature\ExamSubmissionTest::test_evaluation_worker_is_idempotent
 - Tests\Feature\ExamSubmissionTest::test_evaluation_preserves_original_answer_attributes
 - Tests\Feature\ExamSubmissionTest::test_evaluation_ignores_active_attempt
 - Tests\Feature\ExamSubmissionTest::test_evaluation_excludes_historical_terminal_attempt
 - Tests\Feature\ExamSubmissionTest::test_evaluation_excludes_practice_attempt
 - Tests\Feature\ExamSubmissionTest::test_evaluation_preserves_practice_answers
 - Tests\Feature\ExamSubmissionTest::test_evaluation_rejects_foreign_school
 - Tests\Feature\ExamSubmissionTest::test_evaluation_invalid_answer_fails_without_partial_results
 - Tests\Feature\ExamSubmissionTest::test_evaluation_persistence_failure_rolls_back_all_questions
 - Tests\Feature\ExamSubmissionTest::test_evaluation_failed_attempt_requires_explicit_retry
 - Tests\Feature\ExamSubmissionTest::test_evaluation_fields_are_hidden_from_serialization
 - Tests\Feature\ExamSubmissionTest::test_evaluation_does_not_change_submission_ack
 - Tests\Feature\ExamSubmissionTest::test_evaluation_does_not_block_next_exam
 - Tests\Feature\ExamSubmissionTest::test_evaluation_scheduler_processes_pending_attempt
 - Tests\Feature\ExamSubmissionTest::test_evaluation_remains_compatible_with_integrity_audit
 - Tests\Feature\ExamSubmissionTest::test_essay_grading_admin_list_and_detail_show_pinned_rubric
 - Tests\Feature\ExamSubmissionTest::test_essay_grading_initial_credit_preserves_answer_and_attempt
 - Tests\Feature\ExamSubmissionTest::test_essay_grading_regrade_appends_history
 - Tests\Feature\ExamSubmissionTest::test_essay_grading_rejects_stale_revision
 - Tests\Feature\ExamSubmissionTest::test_essay_grading_regrade_requires_reason_and_changed_points
 - Tests\Feature\ExamSubmissionTest::test_essay_grading_rejects_invalid_points_and_keys
 - Tests\Feature\ExamSubmissionTest::test_essay_grading_empty_answer_can_only_receive_zero
 - Tests\Feature\ExamSubmissionTest::test_essay_grading_teacher_assignment_allows_read_and_write
 - Tests\Feature\ExamSubmissionTest::test_essay_grading_supervisor_without_assignment_cannot_access
 - Tests\Feature\ExamSubmissionTest::test_essay_grading_revoked_assignment_denies_stale_form
 - Tests\Feature\ExamSubmissionTest::test_essay_grading_assignment_to_other_class_is_not_enough
 - Tests\Feature\ExamSubmissionTest::test_essay_grading_school_isolation_at_service_boundary
 - Tests\Feature\ExamSubmissionTest::test_essay_grading_student_cannot_access_staff_routes
 - Tests\Feature\ExamSubmissionTest::test_essay_grading_closed_session_required
 - Tests\Feature\ExamSubmissionTest::test_essay_grading_requires_completed_automatic_evaluation
 - Tests\Feature\ExamSubmissionTest::test_essay_grading_rejects_objective_question_target
 - Tests\Feature\ExamSubmissionTest::test_essay_grading_filter_completion_and_search
 - Tests\Feature\ExamSubmissionTest::test_essay_grading_transaction_rolls_back_ledger_on_projection_failure
 - Tests\Feature\ExamSubmissionTest::test_essay_grading_private_media_is_scoped
 - Tests\Feature\ExamSubmissionTest::test_essay_grading_student_answer_is_escaped_and_evaluator_stays_idempotent
 - Tests\Feature\ExamSubmissionTest::test_regular_scoring_equal_and_partial_credit
 - Tests\Feature\ExamSubmissionTest::test_regular_scoring_by_type_uses_published_configuration
 - Tests\Feature\ExamSubmissionTest::test_regular_scoring_individual_weights_from_snapshot
 - Tests\Feature\ExamSubmissionTest::test_regular_scoring_blank_objective_is_zero
 - Tests\Feature\ExamSubmissionTest::test_regular_scoring_waits_for_essay_and_scheduler_calculates_after_grade
 - Tests\Feature\ExamSubmissionTest::test_regular_scoring_blank_essay_waits_for_explicit_zero
 - Tests\Feature\ExamSubmissionTest::test_regular_scoring_regrade_same_second_creates_new_revision
 - Tests\Feature\ExamSubmissionTest::test_regular_scoring_idempotent_and_preserves_existing_rows
 - Tests\Feature\ExamSubmissionTest::test_regular_scoring_skips_active_and_pending_attempts
 - Tests\Feature\ExamSubmissionTest::test_regular_scoring_excludes_response_based
 - Tests\Feature\ExamSubmissionTest::test_regular_scoring_school_scope
 - Tests\Feature\ExamSubmissionTest::test_regular_scoring_rejects_inconsistent_objective_credit
 - Tests\Feature\ExamSubmissionTest::test_regular_scoring_ledger_insert_rolls_back_on_failure
 - Tests\Feature\ExamSubmissionTest::test_regular_scoring_scheduler_and_student_completion_privacy
 - Tests\Feature\ExamSubmissionTest::test_regular_scoring_targeted_recalculation_rejects_corrupt_ledger
 - Tests\Feature\ExamSubmissionTest::test_regular_scoring_all_six_types_after_manual_grading
 - Tests\Feature\ExamSubmissionTest::test_regular_scoring_automatic_finalization_pipeline
 - Tests\Feature\ExamSubmissionTest::test_regular_scoring_excludes_historical_null_evaluation
 - Tests\Feature\ExamSubmissionTest::test_regular_scoring_rejects_inconsistent_essay_projection
 - Tests\Feature\ExamSubmissionTest::test_publication_requires_finished_cohort_and_existing_score
 - Tests\Feature\ExamSubmissionTest::test_publication_snapshot_and_idempotency
 - Tests\Feature\ExamSubmissionTest::test_publication_rejects_wrong_confirmation_and_roles
 - Tests\Feature\ExamSubmissionTest::test_publication_cross_school_and_unpublished_access_denied
 - Tests\Feature\ExamSubmissionTest::test_publication_interface_uses_scoped_named_options
 - Tests\Feature\ExamSubmissionTest::test_result_history_recalculation_is_idempotent
 - Tests\Feature\ExamSubmissionTest::test_result_history_regrade_and_republish_preserves_snapshots
 - Tests\Feature\ExamSubmissionTest::test_result_history_routes_deny_non_admin
 - Tests\Feature\ExamSubmissionTest::test_cohort_merges_two_real_sessions
 - Tests\Feature\ExamSubmissionTest::test_cohort_waits_for_session_end_even_after_submission
 - Tests\Feature\ExamSubmissionTest::test_cohort_draft_blocks_and_cancelled_is_excluded
 - Tests\Feature\ExamSubmissionTest::test_cohort_absent_student_is_not_a_zero_response
 - Tests\Feature\ExamSubmissionTest::test_cohort_blank_and_partial_credit_are_distinct
 - Tests\Feature\ExamSubmissionTest::test_cohort_pending_evaluation_is_not_excluded
 - Tests\Feature\ExamSubmissionTest::test_cohort_historical_null_evaluation_blocks
 - Tests\Feature\ExamSubmissionTest::test_cohort_waits_for_manual_grade_and_fingerprint_changes_on_regrade
 - Tests\Feature\ExamSubmissionTest::test_cohort_read_only_and_stable_fingerprint
 - Tests\Feature\ExamSubmissionTest::test_cohort_response_based_does_not_create_regular_score
 - Tests\Feature\ExamSubmissionTest::test_cohort_wrong_school_is_rejected
 - Tests\Feature\ExamSubmissionTest::test_cohort_wrong_package_version_pair_is_rejected
 - Tests\Feature\ExamSubmissionTest::test_cohort_corrupt_credit_is_rejected
 - Tests\Feature\ExamSubmissionTest::test_cohort_duplicate_roster_is_rejected
 - Tests\Feature\ExamSubmissionTest::test_cohort_no_scheduled_sessions_has_no_eligible
 - Tests\Feature\ExamSubmissionTest::test_cohort_cli_only_outputs_summary
 - Tests\Feature\ExamSubmissionTest::test_item_analysis_merges_actual_sessions
 - Tests\Feature\ExamSubmissionTest::test_item_analysis_waits_for_session_end
 - Tests\Feature\ExamSubmissionTest::test_item_analysis_waits_for_evaluation
 - Tests\Feature\ExamSubmissionTest::test_item_analysis_manual_grading_and_regrade_changes_fingerprint
 - Tests\Feature\ExamSubmissionTest::test_item_analysis_absent_blank_and_partial_credit
 - Tests\Feature\ExamSubmissionTest::test_item_analysis_read_only_and_stable_fingerprint
 - Tests\Feature\ExamSubmissionTest::test_item_analysis_wrong_school_rejected
 - Tests\Feature\ExamSubmissionTest::test_item_analysis_cli_summary_only
 - Tests\Feature\ExamSupervisorActionsTest::test_heartbeat_requires_prepared_active_attempt
 - Tests\Feature\ExamSupervisorActionsTest::test_practice_heartbeat_does_not_change_revision
 - Tests\Feature\ExamSupervisorActionsTest::test_main_heartbeat_safe_metadata
 - Tests\Feature\ExamSupervisorActionsTest::test_heartbeat_repeated_updates_single_row
 - Tests\Feature\ExamSupervisorActionsTest::test_heartbeat_rejects_forged_identity_and_timestamp
 - Tests\Feature\ExamSupervisorActionsTest::test_heartbeat_other_browser_denied
 - Tests\Feature\ExamSupervisorActionsTest::test_heartbeat_expired_denied
 - Tests\Feature\ExamSupervisorActionsTest::test_monitoring_signal_unobserved_recent_stale
 - Tests\Feature\ExamSupervisorActionsTest::test_recovery_drops_old_binding_signal
 - Tests\Feature\ExamSupervisorActionsTest::test_manual_block_does_not_count_as_violation
 - Tests\Feature\ExamSupervisorActionsTest::test_manual_block_preserves_answers_and_denies_write
 - Tests\Feature\ExamSupervisorActionsTest::test_heartbeat_allowed_while_manually_blocked
 - Tests\Feature\ExamSupervisorActionsTest::test_existing_unblock_works_after_manual_block
 - Tests\Feature\ExamSupervisorActionsTest::test_unassigned_teacher_cannot_block_or_extend
 - Tests\Feature\ExamSupervisorActionsTest::test_foreign_admin_cannot_extend
 - Tests\Feature\ExamSupervisorActionsTest::test_extension_updates_deadline_not_answer_revision
 - Tests\Feature\ExamSupervisorActionsTest::test_stale_extension_rejected_without_second_ledger_row
 - Tests\Feature\ExamSupervisorActionsTest::test_extension_rejects_invalid_input_and_session_budget
 - Tests\Feature\ExamSupervisorActionsTest::test_extension_cannot_take_reserved_next_exam_time
 - Tests\Feature\ExamSupervisorActionsTest::test_extension_after_deadline_rejected
 - Tests\Feature\ExamSupervisorActionsTest::test_minimum_elapsed_unchanged_after_extension
 - Tests\Feature\ExamSupervisorActionsTest::test_worker_uses_extended_deadline_and_preserves_block
 - Tests\Feature\ExamSupervisorActionsTest::test_audit_accepts_manual_block_and_extension
 - Tests\Feature\ExamSupervisorActionsTest::test_audit_rejects_tampered_extension_ledger
 - Tests\Feature\ExamSupervisorActionsTest::test_monitor_detail_shows_extension_without_binding_hash
 - Tests\Feature\ExampleTest::test_the_application_redirects_to_login
 - Tests\Feature\FoundationIntegrationTest::test_user_from_another_school_is_logged_out
 - Tests\Feature\FoundationIntegrationTest::test_cross_school_json_request_is_denied
 - Tests\Feature\FoundationIntegrationTest::test_inactive_account_json_request_ends_session
 - Tests\Feature\FoundationIntegrationTest::test_inactive_school_json_request_ends_session
 - Tests\Feature\FoundationIntegrationTest::test_logout_invalidates_session_data
 - Tests\Feature\FoundationIntegrationTest::test_logout_cannot_be_accessed_using_get
 - Tests\Feature\FoundationIntegrationTest::test_duplicate_nisn_in_same_school_is_rejected
 - Tests\Feature\FoundationIntegrationTest::test_user_cannot_belong_to_nonexistent_school
 - Tests\Feature\FoundationIntegrationTest::test_school_with_existing_users_cannot_be_deleted
 - Tests\Feature\IdentityFoundationTest::test_user_belongs_to_a_school
 - Tests\Feature\IdentityFoundationTest::test_roles_are_cast_correctly
 - Tests\Feature\IdentityFoundationTest::test_password_is_hashed
 - Tests\Feature\IdentityFoundationTest::test_admin_only_lists_users_from_own_school
 - Tests\Feature\IdentityFoundationTest::test_admin_cannot_access_another_school_user
 - Tests\Feature\IdentityFoundationTest::test_admin_can_access_user_from_own_school
 - Tests\Feature\IdentityFoundationTest::test_teacher_cannot_access_admin_route
 - Tests\Feature\IdentityFoundationTest::test_student_cannot_access_admin_route
 - Tests\Feature\IdentityFoundationTest::test_inactive_user_is_denied
 - Tests\Feature\IdentityFoundationTest::test_inactive_school_is_denied
 - Tests\Feature\IdentityFoundationTest::test_guest_cannot_access_protected_route
 - Tests\Feature\LayoutFoundationTest::test_admin_dashboard_uses_staff_layout
 - Tests\Feature\LayoutFoundationTest::test_teacher_menu_is_restricted
 - Tests\Feature\LayoutFoundationTest::test_student_dashboard_uses_student_layout
 - Tests\Feature\LayoutFoundationTest::test_dashboard_menu_has_active_state
 - Tests\Feature\LayoutFoundationTest::test_pending_modules_are_disabled
 - Tests\Feature\MainExamEngineTest::test_main_requires_completed_practice_and_never_starts_from_get
 - Tests\Feature\MainExamEngineTest::test_expired_practice_requires_completion_first
 - Tests\Feature\MainExamEngineTest::test_main_timer_is_server_utc_and_separate_from_practice
 - Tests\Feature\MainExamEngineTest::test_start_retry_refresh_and_old_routes_do_not_reset_main
 - Tests\Feature\MainExamEngineTest::test_start_rejects_client_timer_and_wrong_attempt
 - Tests\Feature\MainExamEngineTest::test_insufficient_time_rolls_back_snapshot_and_timer
 - Tests\Feature\MainExamEngineTest::test_snapshot_failure_rolls_back_attempt
 - Tests\Feature\MainExamEngineTest::test_disabled_shuffle_preserves_assignment_and_option_order
 - Tests\Feature\MainExamEngineTest::test_enabled_shuffle_is_permutation_and_persists_per_attempt
 - Tests\Feature\MainExamEngineTest::test_corrupt_option_snapshot_fails_closed
 - Tests\Feature\MainExamEngineTest::test_corrupt_or_missing_assignment_snapshot_fails_closed
 - Tests\Feature\MainExamEngineTest::test_projection_has_one_question_and_no_answer_keys_or_practice
 - Tests\Feature\MainExamEngineTest::test_single_choice_saves_and_restores_by_stable_key
 - Tests\Feature\MainExamEngineTest::test_multiple_choice_normalizes_and_rejects_duplicates
 - Tests\Feature\MainExamEngineTest::test_categorical_accepts_reuse_and_partial_mapping
 - Tests\Feature\MainExamEngineTest::test_matching_rejects_reused_target
 - Tests\Feature\MainExamEngineTest::test_short_answer_length_and_essay_escaping
 - Tests\Feature\MainExamEngineTest::test_free_navigation_can_go_back_and_save_next
 - Tests\Feature\MainExamEngineTest::test_sequential_navigation_blocks_skip_back_and_old_save
 - Tests\Feature\MainExamEngineTest::test_stale_and_protected_inputs_cannot_change_answer
 - Tests\Feature\MainExamEngineTest::test_exact_deadline_locks_answers_and_hides_questions
 - Tests\Feature\MainExamEngineTest::test_other_browser_student_and_staff_cannot_access_main
 - Tests\Feature\MainExamEngineTest::test_recovery_preserves_main_clock_snapshot_and_saved_answer
 - Tests\Feature\MainExamEngineTest::test_main_media_is_scoped_and_denied_at_deadline
 - Tests\Feature\MainExamEngineTest::test_answer_and_revision_are_atomic_and_main_not_submitted
 - Tests\Feature\MasterCatalogTest::test_admin_can_open_master_data_pages
 - Tests\Feature\MasterCatalogTest::test_admin_can_create_and_update_subject
 - Tests\Feature\MasterCatalogTest::test_duplicate_subject_code_is_school_scoped
 - Tests\Feature\MasterCatalogTest::test_invalid_and_protected_subject_fields_are_rejected
 - Tests\Feature\MasterCatalogTest::test_subject_must_be_inactive_before_deletion
 - Tests\Feature\MasterCatalogTest::test_subject_search_filter_and_pagination_are_scoped
 - Tests\Feature\MasterCatalogTest::test_admin_can_create_and_update_class
 - Tests\Feature\MasterCatalogTest::test_duplicate_class_is_scoped_by_grade_year_and_school
 - Tests\Feature\MasterCatalogTest::test_invalid_class_grade_and_foreign_year_are_rejected
 - Tests\Feature\MasterCatalogTest::test_class_cannot_be_moved_to_another_year
 - Tests\Feature\MasterCatalogTest::test_class_must_be_inactive_before_deletion
 - Tests\Feature\MasterCatalogTest::test_year_with_existing_class_cannot_be_deleted
 - Tests\Feature\MasterCatalogTest::test_class_search_and_year_filter_work
 - Tests\Feature\MasterCatalogTest::test_cross_school_master_resources_are_not_accessible
 - Tests\Feature\MasterCatalogTest::test_teacher_and_student_cannot_manage_master_data
 - Tests\Feature\MasterCatalogTest::test_database_rejects_cross_school_class_relation
 - Tests\Feature\MasterCatalogTest::test_dashboard_counts_only_active_scoped_master_data
 - Tests\Feature\MasterCatalogTest::test_class_creation_page_handles_missing_academic_years
 - Tests\Feature\MasterDataIntegrationTest::test_complete_master_data_workflow_across_three_roles
 - Tests\Feature\MasterDataIntegrationTest::test_student_transfer_updates_teacher_roster_immediately
 - Tests\Feature\MasterDataIntegrationTest::test_semester_switch_changes_teacher_access_without_changing_student_class
 - Tests\Feature\MasterDataIntegrationTest::test_academic_year_switch_preserves_student_and_teacher_history
 - Tests\Feature\MasterDataIntegrationTest::test_expired_license_blocks_new_accounts_but_preserves_existing_management
 - Tests\Feature\MasterDataIntegrationTest::test_same_admin_cannot_commit_preview_from_different_session
 - Tests\Feature\MasterDataIntegrationTest::test_preview_expires_after_fifteen_minutes
 - Tests\Feature\MasterDataIntegrationTest::test_database_import_token_prevents_replay_even_if_cached_preview_remains
 - Tests\Feature\MasterDataIntegrationTest::test_commit_rejects_class_changed_after_preview
 - Tests\Feature\MasterDataIntegrationTest::test_license_expiration_after_preview_blocks_commit
 - Tests\Feature\MasterDataIntegrationTest::test_invalid_excel_headers_and_multiple_sheets_are_rejected
 - Tests\Feature\MasterDataIntegrationTest::test_invalid_nisn_and_oversized_cells_have_clear_preview_errors
 - Tests\Feature\MasterDataIntegrationTest::test_database_rejects_enrollment_using_foreign_school_class
 - Tests\Feature\MasterDataIntegrationTest::test_database_rejects_enrollment_using_class_from_wrong_year
 - Tests\Feature\MasterDataIntegrationTest::test_authenticated_portals_send_private_no_store_headers
 - Tests\Feature\MasterDataIntegrationTest::test_commit_rechecks_admin_status_inside_transaction
 - Tests\Feature\MonitoringScoringContractTest::test_monitoring_scoring_contracts_are_registered
 - Tests\Feature\MonitoringScoringContractTest::test_monitoring_scoring_diagnostic_is_available_in_testing
 - Tests\Feature\ObjectiveQuestionEditorTest::test_single_choice_save_and_editor_reload
 - Tests\Feature\ObjectiveQuestionEditorTest::test_multiple_choice_proportional_credit
 - Tests\Feature\ObjectiveQuestionEditorTest::test_categorical_save_and_credit
 - Tests\Feature\ObjectiveQuestionEditorTest::test_matching_save_and_credit_with_distractor
 - Tests\Feature\ObjectiveQuestionEditorTest::test_all_or_nothing_and_half_credit
 - Tests\Feature\ObjectiveQuestionEditorTest::test_resaving_replaces_options_and_keeps_version
 - Tests\Feature\ObjectiveQuestionEditorTest::test_single_choice_requires_exactly_one_correct_answer
 - Tests\Feature\ObjectiveQuestionEditorTest::test_multiple_choice_rejects_all_correct_and_all_wrong
 - Tests\Feature\ObjectiveQuestionEditorTest::test_duplicate_and_blank_item_content_are_rejected
 - Tests\Feature\ObjectiveQuestionEditorTest::test_invalid_method_and_non_list_items_are_rejected
 - Tests\Feature\ObjectiveQuestionEditorTest::test_categorical_rejects_invalid_target_and_duplicate_categories
 - Tests\Feature\ObjectiveQuestionEditorTest::test_matching_rejects_duplicate_pairs
 - Tests\Feature\ObjectiveQuestionEditorTest::test_protected_fields_cannot_be_submitted
 - Tests\Feature\ObjectiveQuestionEditorTest::test_invalid_update_preserves_existing_content
 - Tests\Feature\ObjectiveQuestionEditorTest::test_published_version_cannot_be_edited
 - Tests\Feature\ObjectiveQuestionEditorTest::test_stale_version_id_cannot_overwrite_new_draft
 - Tests\Feature\ObjectiveQuestionEditorTest::test_teacher_can_save_own_assigned_question
 - Tests\Feature\ObjectiveQuestionEditorTest::test_teacher_cannot_edit_admin_question
 - Tests\Feature\ObjectiveQuestionEditorTest::test_revoked_teacher_assignment_blocks_editor
 - Tests\Feature\ObjectiveQuestionEditorTest::test_admin_cannot_edit_foreign_school_question
 - Tests\Feature\ObjectiveQuestionEditorTest::test_student_cannot_access_objective_routes
 - Tests\Feature\ObjectiveQuestionEditorTest::test_nonobjective_types_are_rejected
 - Tests\Feature\ObjectiveQuestionEditorTest::test_credit_service_rejects_invalid_answer_structures
 - Tests\Feature\ObjectiveQuestionEditorTest::test_credit_service_rejects_inconsistent_configuration
 - Tests\Feature\ObjectiveQuestionEditorTest::test_draft_transaction_rolls_back_after_mutation_failure
 - Tests\Feature\PracticeEngineTest::test_prepared_page_does_not_start_or_show_questions
 - Tests\Feature\PracticeEngineTest::test_start_uses_server_utc_and_separate_duration
 - Tests\Feature\PracticeEngineTest::test_refresh_and_retry_do_not_reset_timer
 - Tests\Feature\PracticeEngineTest::test_start_requires_grant_and_preparation
 - Tests\Feature\PracticeEngineTest::test_start_rejects_client_timer_and_wrong_attempt
 - Tests\Feature\PracticeEngineTest::test_start_rechecks_time_budget
 - Tests\Feature\PracticeEngineTest::test_active_projection_has_no_key_or_main_question
 - Tests\Feature\PracticeEngineTest::test_single_choice_saved_and_restored_without_score
 - Tests\Feature\PracticeEngineTest::test_invalid_option_main_version_and_protected_payload_rejected
 - Tests\Feature\PracticeEngineTest::test_stale_answer_cannot_overwrite_new_answer
 - Tests\Feature\PracticeEngineTest::test_exact_deadline_blocks_new_answers_and_hides_content
 - Tests\Feature\PracticeEngineTest::test_manual_finish_is_idempotent_and_not_main_submit
 - Tests\Feature\PracticeEngineTest::test_timeout_completion_records_deadline_not_late_request_time
 - Tests\Feature\PracticeEngineTest::test_finish_before_start_and_stale_manual_finish_rejected
 - Tests\Feature\PracticeEngineTest::test_completed_practice_cannot_restart_or_change_answers
 - Tests\Feature\PracticeEngineTest::test_multiple_choice_normalizes_and_rejects_duplicates
 - Tests\Feature\PracticeEngineTest::test_categorical_allows_same_target_and_blank_item
 - Tests\Feature\PracticeEngineTest::test_matching_rejects_duplicate_target
 - Tests\Feature\PracticeEngineTest::test_short_answer_is_text_and_length_bounded
 - Tests\Feature\PracticeEngineTest::test_essay_is_escaped_and_not_manually_graded
 - Tests\Feature\PracticeEngineTest::test_other_browser_cannot_read_write_or_finish
 - Tests\Feature\PracticeEngineTest::test_active_recovery_preserves_deadline_and_answers_even_when_expired
 - Tests\Feature\PracticeEngineTest::test_media_is_scoped_to_active_practice_and_referenced_files
 - Tests\Feature\PracticeEngineTest::test_answer_and_revision_rollback_together
 - Tests\Feature\PracticeEngineTest::test_practice_completion_does_not_unlock_next_exam_or_other_account
 - Tests\Feature\QuestionBankFoundationTest::test_admin_and_teacher_can_open_question_bank_pages
 - Tests\Feature\QuestionBankFoundationTest::test_admin_can_create_drafts_for_all_six_question_types
 - Tests\Feature\QuestionBankFoundationTest::test_admin_can_update_draft_metadata_without_creating_new_version
 - Tests\Feature\QuestionBankFoundationTest::test_invalid_and_protected_question_fields_are_rejected
 - Tests\Feature\QuestionBankFoundationTest::test_inactive_and_foreign_subjects_cannot_be_used_for_new_drafts
 - Tests\Feature\QuestionBankFoundationTest::test_teacher_can_create_questions_only_for_effective_assigned_subjects
 - Tests\Feature\QuestionBankFoundationTest::test_teacher_without_assignments_cannot_create_questions
 - Tests\Feature\QuestionBankFoundationTest::test_teacher_can_only_view_and_edit_own_questions
 - Tests\Feature\QuestionBankFoundationTest::test_revoking_assignment_removes_teacher_access_but_preserves_questions
 - Tests\Feature\QuestionBankFoundationTest::test_semester_switch_restricts_question_access_without_deleting_history
 - Tests\Feature\QuestionBankFoundationTest::test_admin_cannot_access_questions_from_another_school
 - Tests\Feature\QuestionBankFoundationTest::test_students_cannot_access_question_bank_routes
 - Tests\Feature\QuestionBankFoundationTest::test_question_search_filters_and_pagination_work
 - Tests\Feature\QuestionBankFoundationTest::test_published_version_metadata_cannot_be_updated
 - Tests\Feature\QuestionBankFoundationTest::test_latest_version_metadata_update_preserves_older_published_version
 - Tests\Feature\QuestionBankFoundationTest::test_database_rejects_question_with_foreign_school_creator
 - Tests\Feature\QuestionBankFoundationTest::test_database_rejects_version_with_mismatched_question_subject
 - Tests\Feature\QuestionBankFoundationTest::test_database_rejects_stimulus_from_a_different_subject
 - Tests\Feature\QuestionBankFoundationTest::test_database_rejects_option_from_a_different_school
 - Tests\Feature\QuestionBankFoundationTest::test_database_rejects_duplicate_version_numbers
 - Tests\Feature\QuestionBankFoundationTest::test_subject_with_existing_questions_cannot_be_deleted
 - Tests\Feature\QuestionBankFoundationTest::test_database_rejects_duplicate_option_keys_within_version
 - Tests\Feature\QuestionBankFoundationTest::test_shared_stimulus_and_private_scoring_configuration_are_supported
 - Tests\Feature\QuestionBankIntegrationTest::test_both_portals_have_lifecycle_routes_and_token_forms
 - Tests\Feature\QuestionBankIntegrationTest::test_all_six_types_can_be_published_without_changing_scoring
 - Tests\Feature\QuestionBankIntegrationTest::test_incomplete_draft_cannot_be_published
 - Tests\Feature\QuestionBankIntegrationTest::test_corrupted_scoring_configuration_cannot_be_published
 - Tests\Feature\QuestionBankIntegrationTest::test_corrupted_option_group_cannot_be_published
 - Tests\Feature\QuestionBankIntegrationTest::test_publication_rejects_inconsistent_rich_content
 - Tests\Feature\QuestionBankIntegrationTest::test_missing_referenced_image_blocks_publication
 - Tests\Feature\QuestionBankIntegrationTest::test_published_versions_are_read_only_for_all_existing_editor_actions
 - Tests\Feature\QuestionBankIntegrationTest::test_repeated_publication_does_not_mutate_original_snapshot
 - Tests\Feature\QuestionBankIntegrationTest::test_revision_copies_options_scoring_rich_and_stimulus_without_copying_files
 - Tests\Feature\QuestionBankIntegrationTest::test_new_draft_does_not_replace_published_version_and_second_publication_is_preserved
 - Tests\Feature\QuestionBankIntegrationTest::test_cannot_create_revision_when_latest_is_draft
 - Tests\Feature\QuestionBankIntegrationTest::test_stale_revision_creation_token_cannot_create_duplicate_draft
 - Tests\Feature\QuestionBankIntegrationTest::test_missing_token_is_rejected_on_all_existing_mutation_routes
 - Tests\Feature\QuestionBankIntegrationTest::test_same_version_metadata_and_content_conflict_is_rejected
 - Tests\Feature\QuestionBankIntegrationTest::test_same_version_written_update_conflict_is_rejected
 - Tests\Feature\QuestionBankIntegrationTest::test_stale_rich_and_stimulus_forms_are_rejected_after_other_changes
 - Tests\Feature\QuestionBankIntegrationTest::test_stale_media_upload_rolls_back_metadata_and_cleans_file
 - Tests\Feature\QuestionBankIntegrationTest::test_validation_failure_does_not_advance_revision_and_stale_publish_is_rejected
 - Tests\Feature\QuestionBankIntegrationTest::test_teacher_can_publish_and_revise_own_questions_but_not_other_questions
 - Tests\Feature\QuestionBankIntegrationTest::test_cross_school_publication_and_history_are_blocked
 - Tests\Feature\QuestionBankIntegrationTest::test_students_cannot_access_lifecycle_or_historical_media_routes
 - Tests\Feature\QuestionBankIntegrationTest::test_historical_shared_stimulus_media_remains_available_but_unreferenced_media_is_denied
 - Tests\Feature\QuestionBankIntegrationTest::test_excel_and_word_imported_drafts_can_be_published_and_scored
 - Tests\Feature\QuestionBankIntegrationTest::test_revision_token_is_version_specific_and_old_version_is_immutable
 - Tests\Feature\QuestionImportTest::test_both_portals_and_templates_are_available
 - Tests\Feature\QuestionImportTest::test_excel_preview_all_six_types_without_writing_database
 - Tests\Feature\QuestionImportTest::test_excel_commit_preserves_all_six_scoring_contracts
 - Tests\Feature\QuestionImportTest::test_word_template_roundtrip_all_six_types
 - Tests\Feature\QuestionImportTest::test_invalid_header_and_non_office_file_are_rejected
 - Tests\Feature\QuestionImportTest::test_formula_and_numeric_excel_cells_are_rejected
 - Tests\Feature\QuestionImportTest::test_external_relationship_and_xml_doctype_are_rejected
 - Tests\Feature\QuestionImportTest::test_archive_entry_size_and_unsafe_paths_are_rejected
 - Tests\Feature\QuestionImportTest::test_invalid_question_prevents_token_for_entire_file
 - Tests\Feature\QuestionImportTest::test_wrong_question_type_protected_fields_and_duplicate_metadata_are_rejected
 - Tests\Feature\QuestionImportTest::test_invalid_choice_count_and_duplicate_answers_use_existing_validation
 - Tests\Feature\QuestionImportTest::test_invalid_mapped_target_and_short_answer_without_full_credit_are_rejected
 - Tests\Feature\QuestionImportTest::test_import_question_limit_and_noncontiguous_blocks_are_rejected
 - Tests\Feature\QuestionImportTest::test_rich_text_and_shared_stimulus_import_preserve_markup
 - Tests\Feature\QuestionImportTest::test_undefined_stimulus_and_direct_image_ids_are_rejected
 - Tests\Feature\QuestionImportTest::test_word_embedded_image_is_validated_and_committed_privately
 - Tests\Feature\QuestionImportTest::test_excel_anchored_image_is_imported_and_invalid_image_is_rejected
 - Tests\Feature\QuestionImportTest::test_token_expiration_blocks_commit
 - Tests\Feature\QuestionImportTest::test_token_replay_is_rejected_even_with_stale_cache
 - Tests\Feature\QuestionImportTest::test_token_is_bound_to_actor_and_browser_session
 - Tests\Feature\QuestionImportTest::test_teacher_can_import_only_assigned_subject_and_own_history
 - Tests\Feature\QuestionImportTest::test_teacher_assignment_revocation_and_inactive_subject_block_commit
 - Tests\Feature\QuestionImportTest::test_cross_school_subject_and_student_routes_are_blocked
 - Tests\Feature\QuestionImportTest::test_commit_failure_rolls_back_rows_and_uploaded_media
 - Tests\Feature\QuestionImportTest::test_commit_rejects_client_rows_and_preview_does_not_render_html
 - Tests\Feature\RichQuestionMediaTest::test_rich_page_requires_saved_basic_content
 - Tests\Feature\RichQuestionMediaTest::test_markup_renders_format_lists_tables_and_formula_without_html_input
 - Tests\Feature\RichQuestionMediaTest::test_raw_html_and_external_urls_are_literal_not_executable
 - Tests\Feature\RichQuestionMediaTest::test_rich_prompt_persists_and_does_not_change_scoring
 - Tests\Feature\RichQuestionMediaTest::test_option_rich_content_preserves_option_keys_and_correct_answer
 - Tests\Feature\RichQuestionMediaTest::test_duplicate_option_projection_is_rejected
 - Tests\Feature\RichQuestionMediaTest::test_stale_rich_fingerprint_cannot_overwrite_new_content
 - Tests\Feature\RichQuestionMediaTest::test_basic_editor_preserves_unchanged_formats_and_removes_changed_fields
 - Tests\Feature\RichQuestionMediaTest::test_written_basic_editor_clears_changed_prompt_format_but_preserves_answers
 - Tests\Feature\RichQuestionMediaTest::test_all_six_types_support_rich_prompts_without_scoring_configuration_changes
 - Tests\Feature\RichQuestionMediaTest::test_invalid_document_structure_limits_and_fields_are_rejected
 - Tests\Feature\RichQuestionMediaTest::test_protected_fields_cannot_modify_scoring_or_publication
 - Tests\Feature\RichQuestionMediaTest::test_valid_image_is_reencoded_stored_privately_and_served_with_headers
 - Tests\Feature\RichQuestionMediaTest::test_svg_disguised_as_png_and_oversized_files_are_rejected
 - Tests\Feature\RichQuestionMediaTest::test_images_with_excessive_dimensions_are_rejected
 - Tests\Feature\RichQuestionMediaTest::test_media_can_be_used_in_prompt_and_option_and_escaped_alt_text
 - Tests\Feature\RichQuestionMediaTest::test_foreign_origin_media_cannot_be_referenced_or_read_even_in_same_subject
 - Tests\Feature\RichQuestionMediaTest::test_stimulus_is_shared_with_media_and_replacement_preserves_old_snapshot
 - Tests\Feature\RichQuestionMediaTest::test_stimulus_from_another_subject_and_another_school_is_rejected
 - Tests\Feature\RichQuestionMediaTest::test_published_versions_and_stale_version_ids_are_protected
 - Tests\Feature\RichQuestionMediaTest::test_teacher_can_manage_own_question_and_reuse_own_stimulus
 - Tests\Feature\RichQuestionMediaTest::test_teacher_cannot_access_other_questions_or_media_and_revocation_blocks_access
 - Tests\Feature\RichQuestionMediaTest::test_student_cannot_access_any_rich_editor_or_media_route
 - Tests\Feature\RichQuestionMediaTest::test_foreign_school_question_and_media_are_inaccessible
 - Tests\Feature\RichQuestionMediaTest::test_database_rejects_media_with_mismatched_school_and_origin_question
 - Tests\Feature\SchoolSettingsTest::test_admin_can_open_school_settings
 - Tests\Feature\SchoolSettingsTest::test_admin_can_update_school_branding
 - Tests\Feature\SchoolSettingsTest::test_admin_can_upload_school_logo
 - Tests\Feature\SchoolSettingsTest::test_replacing_logo_removes_old_file
 - Tests\Feature\SchoolSettingsTest::test_admin_can_remove_school_logo
 - Tests\Feature\SchoolSettingsTest::test_invalid_logo_file_is_rejected
 - Tests\Feature\SchoolSettingsTest::test_admin_cannot_modify_protected_settings
 - Tests\Feature\SchoolSettingsTest::test_teacher_and_student_cannot_manage_settings
 - Tests\Feature\SchoolSettingsTest::test_operator_can_create_and_update_license
 - Tests\Feature\SchoolSettingsTest::test_license_expiry_respects_school_timezone
 - Tests\Feature\SchoolSettingsTest::test_unconfigured_license_is_not_active
 - Tests\Feature\SchoolSettingsTest::test_student_quota_is_school_scoped
 - Tests\Feature\SchoolSettingsTest::test_public_logo_is_school_scoped
 - Tests\Feature\StudentImportTest::test_admin_can_download_excel_template
 - Tests\Feature\StudentImportTest::test_valid_preview_and_commit_create_students_and_credentials_once
 - Tests\Feature\StudentImportTest::test_preview_rejects_duplicate_nisn_and_unknown_classes
 - Tests\Feature\StudentImportTest::test_numeric_nisn_and_formula_cells_are_rejected
 - Tests\Feature\StudentImportTest::test_preview_rejects_import_exceeding_license_quota
 - Tests\Feature\StudentImportTest::test_commit_rechecks_quota_after_preview
 - Tests\Feature\StudentImportTest::test_commit_rolls_back_all_rows_when_a_duplicate_appears
 - Tests\Feature\StudentImportTest::test_another_admin_cannot_commit_someone_elses_preview
 - Tests\Feature\StudentImportTest::test_commit_rejects_changed_academic_year
 - Tests\Feature\StudentManagementTest::test_admin_can_open_student_pages
 - Tests\Feature\StudentManagementTest::test_student_creation_preserves_nisn_and_allows_login
 - Tests\Feature\StudentManagementTest::test_nisn_uniqueness_is_scoped_to_school
 - Tests\Feature\StudentManagementTest::test_invalid_and_protected_student_fields_are_rejected
 - Tests\Feature\StudentManagementTest::test_student_update_and_deactivation_preserve_password_hash
 - Tests\Feature\StudentManagementTest::test_password_reset_revokes_student_sessions
 - Tests\Feature\StudentManagementTest::test_unconfigured_and_expired_licenses_reject_new_students
 - Tests\Feature\StudentManagementTest::test_inactive_students_still_consume_license_quota
 - Tests\Feature\StudentManagementTest::test_class_transfer_preserves_enrollment_history
 - Tests\Feature\StudentManagementTest::test_new_academic_year_preserves_previous_enrollment
 - Tests\Feature\StudentManagementTest::test_inactive_or_foreign_classes_are_rejected
 - Tests\Feature\StudentManagementTest::test_student_management_is_school_and_role_scoped
 - Tests\Feature\StudentManagementTest::test_teacher_sees_only_students_in_effective_assigned_classes
 - Tests\Feature\StudentManagementTest::test_class_with_enrollment_history_cannot_be_deleted
 - Tests\Feature\StudentManagementTest::test_database_rejects_multiple_current_enrollments
 - Tests\Feature\StudentManagementTest::test_dashboard_displays_student_statistics_and_current_class
 - Tests\Feature\TeacherManagementTest::test_admin_can_open_teacher_pages
 - Tests\Feature\TeacherManagementTest::test_admin_can_create_teacher_with_hashed_password
 - Tests\Feature\TeacherManagementTest::test_admin_can_update_teacher_without_changing_password
 - Tests\Feature\TeacherManagementTest::test_teacher_email_is_globally_unique
 - Tests\Feature\TeacherManagementTest::test_invalid_credentials_and_protected_fields_are_rejected
 - Tests\Feature\TeacherManagementTest::test_password_reset_revokes_stored_sessions_and_remember_token
 - Tests\Feature\TeacherManagementTest::test_deactivated_teacher_cannot_login
 - Tests\Feature\TeacherManagementTest::test_teacher_management_rejects_other_schools_and_roles
 - Tests\Feature\TeacherManagementTest::test_teacher_list_search_filter_and_pagination_are_scoped
 - Tests\Feature\TeacherManagementTest::test_admin_can_create_teacher_assignment
 - Tests\Feature\TeacherManagementTest::test_duplicate_assignments_are_rejected_but_team_teaching_is_allowed
 - Tests\Feature\TeacherManagementTest::test_assignment_rejects_cross_school_resources
 - Tests\Feature\TeacherManagementTest::test_assignment_rejects_class_from_different_academic_year
 - Tests\Feature\TeacherManagementTest::test_assignment_rejects_inactive_teachers_subjects_and_classes
 - Tests\Feature\TeacherManagementTest::test_assignment_status_changes_are_scoped_and_validated
 - Tests\Feature\TeacherManagementTest::test_teacher_portal_only_displays_own_effective_assignments
 - Tests\Feature\TeacherManagementTest::test_assignment_access_requires_exact_active_resource_combination
 - Tests\Feature\TeacherManagementTest::test_semester_switch_changes_effective_assignments_without_deleting_history
 - Tests\Feature\TeacherManagementTest::test_referenced_subject_class_and_semester_cannot_be_deleted
 - Tests\Feature\TeacherManagementTest::test_database_rejects_assignment_with_mismatched_year
 - Tests\Feature\TeacherManagementTest::test_non_admin_users_cannot_manage_teacher_accounts
 - Tests\Feature\TeacherManagementTest::test_admin_and_teacher_dashboards_show_scoped_statistics
 - Tests\Feature\TeacherManagementTest::test_database_rejects_assignment_with_foreign_school_teacher
 - Tests\Feature\WrittenQuestionEditorTest::test_short_answer_can_be_saved_and_reloaded
 - Tests\Feature\WrittenQuestionEditorTest::test_short_answer_credit_handles_normalization_and_partial_credit
 - Tests\Feature\WrittenQuestionEditorTest::test_case_sensitive_matching_preserves_letter_case
 - Tests\Feature\WrittenQuestionEditorTest::test_short_answer_requires_at_least_one_full_credit_answer
 - Tests\Feature\WrittenQuestionEditorTest::test_duplicate_normalized_alternatives_are_rejected
 - Tests\Feature\WrittenQuestionEditorTest::test_invalid_alternative_credit_percentages_are_rejected
 - Tests\Feature\WrittenQuestionEditorTest::test_invalid_alternative_lists_and_lengths_are_rejected
 - Tests\Feature\WrittenQuestionEditorTest::test_essay_guidance_and_rubric_can_be_saved_and_reloaded
 - Tests\Feature\WrittenQuestionEditorTest::test_ungraded_essay_returns_null_instead_of_zero
 - Tests\Feature\WrittenQuestionEditorTest::test_essay_credit_uses_total_rubric_points
 - Tests\Feature\WrittenQuestionEditorTest::test_essay_grading_requires_exactly_the_configured_criteria
 - Tests\Feature\WrittenQuestionEditorTest::test_essay_grading_rejects_invalid_awarded_points
 - Tests\Feature\WrittenQuestionEditorTest::test_duplicate_and_blank_rubric_criteria_are_rejected
 - Tests\Feature\WrittenQuestionEditorTest::test_invalid_rubric_points_and_criterion_counts_are_rejected
 - Tests\Feature\WrittenQuestionEditorTest::test_protected_and_cross_type_fields_are_rejected
 - Tests\Feature\WrittenQuestionEditorTest::test_objective_question_types_cannot_use_written_editor
 - Tests\Feature\WrittenQuestionEditorTest::test_invalid_update_preserves_saved_content_and_valid_resave_keeps_version
 - Tests\Feature\WrittenQuestionEditorTest::test_published_written_versions_cannot_be_edited
 - Tests\Feature\WrittenQuestionEditorTest::test_stale_version_id_cannot_overwrite_a_newer_draft
 - Tests\Feature\WrittenQuestionEditorTest::test_teacher_can_edit_own_assigned_written_questions
 - Tests\Feature\WrittenQuestionEditorTest::test_teacher_cannot_edit_other_questions_or_edit_after_assignment_revocation
 - Tests\Feature\WrittenQuestionEditorTest::test_admin_cannot_edit_written_question_from_another_school
 - Tests\Feature\WrittenQuestionEditorTest::test_students_cannot_access_written_editor_routes
 - Tests\Feature\WrittenQuestionEditorTest::test_unified_credit_service_delegates_all_four_objective_types
 - Tests\Feature\WrittenQuestionEditorTest::test_credit_service_rejects_invalid_answers_and_inconsistent_configuration
EXIT_CODE=0
```
