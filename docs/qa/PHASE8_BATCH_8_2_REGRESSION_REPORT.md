# Laporan regresi otomatis Phase 8 Batch 8.2

**Gate Batch 8.2: FAIL.** Dua suite penuh memiliki daftar 23 kegagalan yang identik. Satu defect aplikasi memblokir dashboard ketiga peran dan satu defect fixture memblokir pembuktian kartu peserta oleh dua tes. Pemeriksaan isolasi database lulus. Perbaikan memerlukan persetujuan operator.

- Run ID `batch-8.2-2026-12-07T14-19-24-319Z`
- Checkout QA `C:/laragon/www/cbt-system-qa`, `main` pada `e0e0e5be5a4a7345b1bfbda8018b83e1ba64aff0`
- HEAD utama `724c79814203edfb4e1f2076a54ef5c164cf9bea`. Selisih commit hanya tiga dokumen Batch 8.1 dan salinan QA cocok dengan blob utama sebelum pembaruan matriks.
- Jendela eksekusi sampai diagnostik terakhir 21:19:24–21:39:39 WIB, sekitar 20 menit 15 detik.
- Windows PowerShell, PHP 8.2.12, Laravel 12.74.0, PHPUnit 11.5.58, Composer 2.8.3, Node v24.0.2, npm 11.4.0.
- Bukti tersaring berada di `C:/laragon/qa-evidence/cbt/batch-8.2/batch-8.2-2026-12-07T14-19-24-319Z`. Exit code native dicatat segera setelah proses. Durasi adalah waktu dinding per command.

## Stage A dan isolasi

Profil SQLite `phpunit.xml` memakai `testing` dan `:memory:`. Probe tanpa trait reset memverifikasi file kosong untuk skema `main` melalui `PRAGMA database_list`. Profil MySQL lokal `phpunit.mysql.qa.xml` memakai `testing`, loopback port 3306, skema `db_cbt_system_testing` dan akun `cbt_phpunit`. Probe memverifikasi `SELECT DATABASE()`, `CURRENT_USER()`, grant skema uji dan USAGE global, serta ketiadaan hak pemberian grant. Probe MySQL dijalankan ulang sebelum suite dan diagnostik. Percobaan probe SQLite pertama keluar 1 sebelum tes karena nama file tak selaras dengan nama class. Eksekusi ulang dengan nama yang sesuai lulus. Semua file probe sementara dihapus.

Konfigurasi cache Laravel tidak ditemukan. Session, cache, dan mail memakai array, queue sync dan disk default local. Penulisan media sintetis memakai disk palsu dalam tes terkait. Profil terpilih mencakup Unit dan Feature. Reset terjadi melalui trait `RefreshDatabase` pada jalur test lifecycle setelah identitas diverifikasi. Tidak ditemukan koneksi alternatif yang dipanggil dari suite, schema dump atau subprocess pada Unit dan Feature. Skrip `tests/Manual/mysql-quota-concurrency.php` berada di luar discovery dan mensyaratkan `cbt_test`. Skenario multi-process dicatat BLOCKED untuk E23. Profil MySQL lama tidak dijalankan. Katalog Boost QA diperiksa. Diagnostik menggunakan CLI proyek. Database utama dan E2E tidak diakses.

## Hasil

| Stage | Tes | Assertion | Lulus | Gagal | Error | Skip | Durasi | Exit | Status |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | --- |
| B PHPUnit SQLite | 853 | 7.266 | 830 | 23 | 0 | 0 | 442,292 dtk | 1 | FAIL |
| C PHPUnit MySQL | 853 | 7.266 | 830 | 23 | 0 | 0 | 500,231 dtk | 1 | FAIL |
| D Reproduksi SQLite | 3 | 3 | 0 | 3 | 0 | 0 | 4,758 dtk | 1 | FAIL |
| D Oracle kalkulator | — | — | 11 cek | 0 | 0 | — | 1,682 dtk | 0 | PASS |
| E JavaScript | 28 | — | 28 | 0 | 0 | 0 | 0,584 dtk | 0 | PASS |
| F Build | — | — | — | 0 | 0 | — | 9,079 dtk | 0 | PASS |
| G Monitoring dan scoring | — | — | 28 cek | 0 | 0 | — | 1,574 dtk | 0 | PASS |
| G Pelaporan | — | — | 28 cek | 0 | 0 | — | 1,454 dtk | 0 | PASS |

Suite PHPUnit dijalankan sequential dengan `--do-not-cache-result --testdox --colors=never`. MySQL dan SQLite memiliki 853 tes unik yang sama, dan tiga eksekusi terarah mengulang tes yang gagal. Hasil TestDox mencakup seluruh kasus per runner. Tidak ada skip, incomplete, atau warning PHPUnit yang dilaporkan. Tidak ada perbedaan hasil yang terdeteksi untuk skenario DB yang dijalankan. Bukti locking multi-process dan deadlock tetap terbuka.

Perintah JavaScript `node --test "tests/JavaScript/*.test.mjs"` menemukan lima berkas dan melaporkan 0 cancelled serta 0 todo. `npm.cmd run build` menghasilkan 64 berkas termasuk manifest, CSS, JS dan font pada `public/build` yang di-ignore Git. Vite mentransformasi 73 modul dalam 4,64 detik. Tidak teramati warning build atau dependency yang hilang. Dua diagnostik memakai `php artisan cbt:inspect-monitoring-scoring --no-ansi` dan `php artisan cbt:inspect-reporting-finishing --no-ansi`. Keduanya memeriksa kontrak metadata. Reporting memeriksa keberadaan view dan karenanya dapat lulus saat render dashboard masih gagal.

## Cakupan dan golden matrix

Bukti per tes tersedia di log TestDox. Regresi login negatif, status aktif akun/sekolah, konteks sekolah, role, pemeriksaan fresh actor dan batas tenant mencakup `AuthenticationTest`, `ExamFoundationTest` dan kasus publikasi dalam `ExamSubmissionTest`. Login positif mencapai dashboard yang gagal render. Bank soal, kredit parsial objektif, Short Answer, Essay, impor Word/Excel dan ekspor master data tercakup oleh tes bank soal, impor, evaluasi jawaban, essay dan master data. Paket, sesi, admission, recovery, autosave, timer, pengiriman, monitoring dan pelanggaran tercakup oleh tes Feature masing-masing dan regresi Node. Sebagian jalur navigasi dan kartu peserta gagal sebagaimana tercatat di register.

Tes `ExamSubmissionTest` memverifikasi penilaian reguler, kohort lintas sesi, penolakan stale actor, snapshot publikasi, hitung ulang, histori, dan visibilitas hasil siswa sesuai pengaturan. Pelaporan tercakup pada pemeriksaan role/rute dan layanan analisis item. Kesetaraan skor resmi berbasis respons di ekspor, report, portal, histori, dan skenario stale setelah koreksi uraian atau perubahan kohort masih memerlukan fixture lifecycle terpadu. Jadwalkan pembuktiannya pada 8.5.

Oracle dihitung dengan aritmetika rasional dari kredit ternormalisasi. Untuk setiap item, bobot sama dengan dua dikurangi rata-rata kredit. Skor dihitung dari total kredit berbobot dibagi jumlah bobot, diskalakan ke 200–800 dan dibulatkan half-up di akhir. Ketiga kohort 10×5 dari rekonsiliasi menghasilkan bobot 11/10, 13/10, 15/10, 17/10 dan 19/10, dengan penyebut 15/2. Profil yang dirujuk menghasilkan 512,00, 560,00 dan 608,00. Fixture 4×2 menghasilkan 800,00, 472,73, 527,27 dan 472,73 dengan penyebut 11/4 dan satu anggota absen di luar respons. Nilai ini diperiksa pada kalkulator, dengan penggabungan dua sesi diperiksa secara terpisah di PHPUnit. Batas 200.000 sel, penolakan 2.001 respons, kredit parsial dan kosong, skor 200/800, invariansi urutan, N=1 dan half-up juga diperiksa. `ResponseWeightedV1Test` memverifikasi ties dan penolakan kredit tidak valid. Kedua metode resmi tetap memakai implementasi yang ada. Metode berbasis respons memakai pembobotan empiris.

## Defect dan pekerjaan tersisa

- **B82-001 · P1 · Defect aplikasi.** Dashboard HTTP 500. Lint pada hasil kompilasi Blade dan tes `test_admin_dashboard_uses_staff_layout` mengonfirmasi `unexpected end of file`. Rapikan penutupan kondisi admin serta cabang siswa/staf di `resources/views/dashboard/index.blade.php`. Retest alur dashboard tiga peran dan seluruh regresi setelah persetujuan.
- **B82-002 · P2 · Defect tes.** Dua tes kartu peserta menerima HTTP 404 ketika mengharapkan 200. Setup menyimpan sesi draf, sedangkan roster kartu hanya menerima sesi terjadwal. Publikasikan paket dan jadwalkan sesi melalui lifecycle resmi pada fixture. Pertahankan pengecekan kartu, pengalihan lama dan penolakan akses siswa. Retest pada kedua database.
- **B82-003 · P2 · Gap cakupan.** Uji terpadu skor berbasis respons sampai publikasi, revisi, hasil terbaru dan perlindungan hasil stale belum tersedia di suite. Tambahkan fixture sintetis lintas sesi dengan nilai oracle, audit histori dan bandingkan hasil report/Excel/portal pada 8.5.
- P0 dan P3 tidak ditemukan. E23, E24 dan E25 mempertahankan status serta jadwalnya. Browser 8.3–8.4, penerimaan scoring 8.5, pemeriksaan manual, performa, pemulihan dan UAT belum dieksekusi. Impor PDF opsional serta perluasan rollout multi-sekolah mempertahankan status deferred. Isolasi tenant tetap bagian dari pemeriksaan otomatis.

## Pembaruan matriks dan bukti

Lima varian Batch 8.2 diperbarui. F75-01 dan dua varian F75-02 yang mewakili golden 10×5 lulus. P6-24 handoff lulus untuk kontrak struktural. P6-23 handoff gagal pada kedua runner PHPUnit walaupun Node dan build lulus. Varian F75-02 F8 tetap PENDING karena oracle dan penggabungan lintas sesi diverifikasi secara terpisah. Pertahankan seluruh status historis, E23–E25 dan varian browser/manual.

- Preflight dan identitas `stage-a-identitas.log`, `stage-c-identitas.log`, `stage-d-identitas.log`, `stage-g-identitas.log`
- Hasil per tes `stage-b-sqlite.log`, `stage-c-mysql.log`, `stage-d-targeted.log`
- Oracle `stage-d-oracle.log` dan sumber fixture `stage-d-oracle.php`
- Tooling `stage-e-javascript.log`, `stage-f-build.log`
- Metadata `stage-g-monitoring-scoring.log`, `stage-g-reporting-finishing.log`
- Rekonsiliasi run `stage-h-i-verifikasi.log`

## Status Git

Checkout QA tertinggal satu commit dokumentasi. Perubahan terlacak hanya guard lokal yang sudah ada di `tests/TestCase.php`. Matriks dan dua dokumen Batch 8.1 sudah berupa salinan lokal untracked saat run dimulai. Laporan dan register ditambahkan di checkout QA. Bukti run berada di luar repositori. Tidak ada commit atau push. Status rilis Batch 8.2 tetap FAIL sampai perbaikan yang disetujui selesai dan retest lulus.



## Recovery recovery-8.2-2026-12-07T14-46-10-907Z

**Gate recovery BLOCKED.** Riwayat initial run tetap FAIL. Setelah perbaikan kompilasi, satu assertion sidebar memperlihatkan B82-004, di luar scope perubahan yang disetujui. Patch fixture kartu dan retest selanjutnya menunggu perluasan scope.

HEAD QA `e0e0e5be5a4a7345b1bfbda8018b83e1ba64aff0`. Bukti recovery di `C:/laragon/qa-evidence/cbt/batch-8.2/recovery-8.2-2026-12-07T14-46-10-907Z`.

| Pemeriksaan dieksekusi ulang | Tes | Assertion | Lulus | Gagal | Error | Skip | Incomplete | Durasi | Exit |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| Reproduksi awal SQLite | 23 | 64 | 0 | 23 | 0 | 0 | 0 | 9,792 dtk | 1 |
| Dashboard SQLite sesudah patch | 21 | 143 | 20 | 1 | 0 | 0 | 0 | 10,267 dtk | 1 |

Probe runtime SQLite memakai `testing`, `:memory:`, cache/session/mail array, queue sync dan disk local. PHP lint hasil kompilasi dashboard berubah dari exit 255 (`unexpected end of file`) menjadi exit 0. Patch pada `resources/views/dashboard/index.blade.php` membuang cabang guru yang kosong sehingga dua penutup kondisi yang sudah ada kembali menutup blok admin dan blok siswa/staf. Pemetaan berikut menggunakan log awal kedua runner, reproduksi 23 kasus, dan hasil sesudah patch.

| Tes | Pemetaan |
| --- | --- |
| `AcademicCalendarTest::test_dashboard_displays_current_academic_period` | B82-001 · 500 · PASS sesudah patch |
| `AuthenticationTest::test_admin_can_login` | B82-001 · 500 · PASS sesudah patch |
| `AuthenticationTest::test_teacher_can_login` | B82-001 · 500 · PASS sesudah patch |
| `AuthenticationTest::test_student_can_login_using_nisn` | B82-001 · 500 · PASS sesudah patch |
| `ExamAdmissionTest::test_student_dashboard_link_and_empty_list` | B82-001 · 500 · PASS sesudah patch |
| `ExamAttemptRecoveryTest::test_assigned_teacher_can_list_and_approve` | B82-001 · 500 · PASS sesudah patch |
| `ExamSessionTest::test_period_cards_listing_and_legacy_redirect` | B82-002 · 404 · belum dites ulang |
| `ExamSessionTest::test_period_cards_student_ownership` | B82-002 · 404 · belum dites ulang |
| `ExamSubmissionTest::test_f76_dashboard_navigation_by_role` | B82-001 · 500 · PASS sesudah patch |
| `LayoutFoundationTest::test_admin_dashboard_uses_staff_layout` | B82-001 · 500 · PASS sesudah patch |
| `LayoutFoundationTest::test_teacher_menu_is_restricted` | B82-001 · 500 · PASS sesudah patch |
| `LayoutFoundationTest::test_student_dashboard_uses_student_layout` | B82-001 · 500 · PASS sesudah patch |
| `LayoutFoundationTest::test_dashboard_menu_has_active_state` | B82-001 · 500 · PASS sesudah patch |
| `LayoutFoundationTest::test_pending_modules_are_disabled` | B82-001 · 500 awal; B82-004 · assertion sidebar sesudah patch |
| `MasterCatalogTest::test_dashboard_counts_only_active_scoped_master_data` | B82-001 · 500 · PASS sesudah patch |
| `MasterDataIntegrationTest::test_complete_master_data_workflow_across_three_roles` | B82-001 · 500 · PASS sesudah patch |
| `MasterDataIntegrationTest::test_expired_license_blocks_new_accounts_but_preserves_existing_management` | B82-001 · 500 · PASS sesudah patch |
| `MasterDataIntegrationTest::test_authenticated_portals_send_private_no_store_headers` | B82-001 · 500 · PASS sesudah patch |
| `SchoolSettingsTest::test_admin_can_open_school_settings` | B82-001 · 500 · PASS sesudah patch |
| `SchoolSettingsTest::test_admin_can_update_school_branding` | B82-001 · 500 · PASS sesudah patch |
| `SchoolSettingsTest::test_unconfigured_license_is_not_active` | B82-001 · 500 · PASS sesudah patch |
| `StudentManagementTest::test_dashboard_displays_student_statistics_and_current_class` | B82-001 · 500 · PASS sesudah patch |
| `TeacherManagementTest::test_admin_and_teacher_dashboards_show_scoped_statistics` | B82-001 · 500 · PASS sesudah patch |

B82-004 muncul setelah dashboard kembali HTTP 200. `LayoutFoundationTest::test_pending_modules_are_disabled` mengharapkan `data-testid="pending-menu"` dengan konfigurasi navigasi default, sementara sidebar menghasilkan placeholder hanya bagi item yang route-nya kosong atau belum tersedia. Konfigurasi admin saat ini berisi route modul yang sudah tersedia. Usulan setelah persetujuan adalah menguji cabang placeholder dengan item pending sintetis pada konfigurasi tes, tetap memverifikasi markup, atribut aksesibilitas dan link aktif Bank Soal. File tes tersebut di luar persetujuan recovery.

B82-001 berstatus OPEN sampai full retest. B82-002 berstatus OPEN, fixture belum diubah. B82-003 DEFERRED ke 8.5 dan B82-004 OPEN. E23 tetap BLOCKED di 8.7, E24 dan E25 mengikuti roadmap. Status matriks dipertahankan, dengan rujukan recovery ditambahkan pada P6-23.

Full suite SQLite dan MySQL, targeted MySQL, retest kartu dan build belum dijalankan pada recovery ini. Bukti Node, oracle dan kedua diagnostik tetap tercatat sebagai hasil initial run. Tidak ada klaim eksekusi ulang atau acceptance untuk pemeriksaan tersebut pada recovery ini.



## Recovery lanjutan continuation-8.2-2026-12-07T14-57-42-228Z

**Gate Batch 8.2 PASS.** Initial run tetap tercatat FAIL dan recovery sebelumnya tetap tercatat BLOCKED. Recovery lanjutan menutup B82-001, B82-002, dan B82-004. Menunggu persetujuan integrasi ke repository utama.

- HEAD QA `e0e0e5be5a4a7345b1bfbda8018b83e1ba64aff0`.
- Bukti baru `C:/laragon/qa-evidence/cbt/batch-8.2/continuation-8.2-2026-12-07T14-57-42-228Z`. Diff tiga file disetujui ada di `approved-source.diff`.
- Preflight masing-masing runner tercatat di `*-identitas.log`. SQLite memakai `:memory:`. MySQL memakai loopback port 3306, `db_cbt_system_testing` dan akun `cbt_phpunit` dengan grant terbatas. Semua proses dijalankan berurutan. Database utama dan E2E tidak diakses.

### Perbaikan dan verifikasi

- B82-001. Cabang Guru yang kosong di akhir Blade dihapus pada recovery sebelumnya, sehingga penutup kondisi admin serta kondisi siswa/staf kembali seimbang. Render dashboard tiga peran dan navigasi terarah lulus. Analitik admin dan konten per peran tetap memakai kondisi yang ada.
- B82-002. Fixture kedua tes kartu menyediakan lisensi sintetis aktif, memublikasikan paket melalui `ExamLifecycleService`, menyimpan rencana dengan revisi paket yang telah terbit, dan menjadwalkan melalui `ExamSessionService`. Assertion listing, pengalihan lama, cetak kartu milik siswa, dan penolakan parameter siswa/kelas/batch dipertahankan. Prasyarat sesi terjadwal mengikuti F.7.3 dan aturan lifecycle sesi F.7.4.
- B82-004. Default navigasi admin kini memakai rute aktif sehingga setup tes lama tidak memasuki cabang pending. Sidebar produksi masih menyediakan fallback untuk rute yang tidak tersedia. Fixture menambahkan satu grup test-only memakai struktur `navigation` aktual. Assertion `pending-menu`, `aria-disabled` dan Bank Soal tetap berjalan pada layout yang sama. Konfigurasi navigasi production dan tampilan pengguna tidak berubah karena fixture.

| Eksekusi | Tes | Assertion | Lulus | Gagal | Error | Skip | Incomplete | Durasi | Exit |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| Sidebar B82-004 SQLite | 1 | 4 | 1 | 0 | 0 | 0 | 0 | 3.915 dtk | 0 |
| Kartu peserta B82-002 SQLite | 2 | 11 | 2 | 0 | 0 | 0 | 0 | 4.893 dtk | 0 |
| 23 kegagalan awal SQLite | 23 | 156 | 23 | 0 | 0 | 0 | 0 | 12.031 dtk | 0 |
| Targeted + otorisasi SQLite | 27 | 176 | 27 | 0 | 0 | 0 | 0 | 13.174 dtk | 0 |
| Targeted + otorisasi MySQL | 27 | 176 | 27 | 0 | 0 | 0 | 0 | 24.668 dtk | 0 |
| SQLite penuh | 853 | 7358 | 853 | 0 | 0 | 0 | 0 | 429.764 dtk | 0 |
| MySQL penuh | 853 | 7358 | 853 | 0 | 0 | 0 | 0 | 493.907 dtk | 0 |

Kedua runner mempertahankan 853 tes dalam urutan TestDox yang identik dengan run awal. Assertions SQLite berubah dari 7266 menjadi 7358 dan MySQL menjadi 7358. Reproduksi terarah 23 kasus pada checkpoint mencatat 64 assertions sebelum patch dan 156 setelah seluruh patch. Assert tambahan yang dieksekusi berasal dari alur yang sebelumnya berhenti pada kegagalan, termasuk render dashboard, navigasi per peran, cetak kartu dan penolakan akses. Test fixture mempertahankan assertion awal.

`npm.cmd run build` dieksekusi ulang dan lulus dalam 7.885 detik dengan exit 0. Output berada di `public/build` dan di-ignore. Lint PHP hasil kompilasi Blade dieksekusi ulang dan lulus dengan exit 0. Bukti 28 tes JavaScript, 11 cek oracle, dan 28 cek tiap diagnostik digunakan kembali dari initial run. Patch hanya memperbaiki struktur Blade dan fixture server-side. Sumber JavaScript, algoritma, dependency, kontrak route/schema, serta keberadaan view yang diperiksa diagnostik tetap sama.

P6-23 kini PASS berdasarkan kedua suite PHPUnit, build recovery, dan JavaScript initial run. Rujukan initial FAIL dan checkpoint BLOCKED tetap ada. B82-003 tetap DEFERRED ke 8.5. Browser, manual, E23, E24, dan E25 mempertahankan status dan roadmap. Recovery berhenti pada gate PASS sambil menunggu persetujuan integrasi patch.
