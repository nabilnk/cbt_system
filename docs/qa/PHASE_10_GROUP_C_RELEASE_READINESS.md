# Phase 10 Group C — Release readiness

**GO untuk review kandidat teknis. Deployment HOLD.** Tidak ada akses production, commit, push, packaging, atau deployment. UAT sekolah dan kapasitas ujian riil merupakan gate terpisah.

## 1. Kandidat dan inventaris

Repository `C:/laragon/www/cbt-system`, branch `main`, remote bernama `origin`, HEAD `b1b1c4e5626a7616d55cb2d2d023deaf1e2240a2`. Production baseline yang diberikan `c2dbdaa9ef7549d96d5a4c61e1ef13b8e3f8dc6e` ditemukan lokal. Satu commit di antaranya, `b1b1c4e`, berisi dokumentasi deployment dan handoff hosting. Inventaris awal cocok dengan checkpoint Group B, 78 file modified dan 18 file baru.

| Kelompok | Ruang lingkup |
| --- | --- |
| Application source | Autentikasi, kalender, peserta, assignment, sesi/admission, token, attempt, penilaian/publikasi, impor, kartu dan pelaporan. |
| Migration | Enam file Phase 10, `170000`, `170100`, `170110`, `170200`, `170300`, dan `170310`. Tidak ditemukan migrasi lain terhadap baseline. |
| Frontend | Blade, CSS, JS player/dashboard, form Admin/Guru, impor dan UX-001. |
| Dependency | Tidak ada diff `composer.json`, `composer.lock`, `package.json` atau `package-lock.json` terhadap baseline. |
| Tests / developer docs | Tes fitur dan Node, checkpoint Phase 10 dan handoff Batch 9, dokumentasi hosting commit antara. |
| QA-only | `storage/logs/` berisi database sintetis, dump, log, salinan Office, dan screenshot. Seluruhnya diabaikan Git dan dikecualikan dari rilis. |
| Sensitif | `.env`, APP_KEY, kredensial, log, database, backup, media privat, file sesi/cache dan fixture. Simpan konfigurasi dan data operasional pada host. Jangan menyalin dari workspace QA. |

Baseline bukti [rencana R01–R17](PHASE_10_CLIENT_REVISION_PLAN.md), [Group A](PHASE_10_GROUP_A_CHECKPOINT.md), [Group B](PHASE_10_GROUP_B_CHECKPOINT.md), dan [handoff impor](BATCH_9_2_9_3_IMPORT_REDESIGN.md). Artefak Group C di `storage/logs/phase-10-c-*`.

## 2. Defect register dan tahap berjalan

- **C-01, perbaikan tes.** Dua assertion lama mengharapkan metadata akademik tampil di dashboard siswa. Kontrak Group B memakai daftar sesi. Assertion dashboard diselaraskan dengan requirement dan assertion penempatan peserta diterapkan langsung ke basis data. Validasi kalender di dashboard Admin tetap diuji.
- **C-02, isolasi runner.** SQLite awal gagal pada fixture media ketika dijalankan bersama MySQL dengan storage fake yang sama. Uji ulang menggunakan direktori storage terpisah per suite.
- Tambahan coverage memeriksa penolakan ciphertext generasi token terdahulu, akses fragmen peserta lain, dan kontrak respons fragmen untuk data penilaian privat.

Putaran awal SQLite **FAIL**, 871 lulus, 3 gagal, 7.618 assertion, 165,72 detik, exit 2. MySQL **FAIL**, 872 lulus, 2 gagal, 7.625 assertion, 309,49 detik, exit 1. Retest final lulus, termasuk tes media. Putaran browser akademik pertama ditolak saat memakai roster yang mencakup siswa yang sudah terdaftar pada versi sama. Dengan memilih peserta yang sah melalui UX-001, pembuatan dan penetapan sesi berhasil. COM Word juga mengembalikan error setelah menyimpan saat menutup aplikasi. File hasil simpan terpisah berhasil diverifikasi di portal Guru.

## 3. Regresi kandidat final

| Pemeriksaan | Hasil | Bukti lokal |
| --- | --- | --- |
| `php artisan test --compact` | **PASS**, SQLite `:memory:`, 875 tes, 7.640 assertion, 208,02 detik, exit 0 | `phase-10-c-sqlite-final.log` |
| `php artisan test -c phpunit.mysql.xml --compact` | **PASS**, MySQL 8.0.30, 875 tes, 7.640 assertion, 440,63 detik, exit 0 | `phase-10-c-mysql-final.log` |
| `node --test`, seluruh `tests/JavaScript` | **PASS**, 34 tes, 0 fail, cancelled, skipped atau todo, exit 0 | `phase-10-c-js.log` |
| `npm.cmd run build` | **PASS**, Vite production build, exit 0 | `phase-10-c-build.log` |
| `git diff --check` | **PASS**, exit 0 | Git lokal |

PHP final tidak melaporkan kegagalan, error, skipped, atau incomplete. Kedua suite memakai `APP_ENV=testing`, proses dan direktori storage berbeda. SQLite dibuktikan melalui PRAGMA tanpa path file. MySQL menggunakan `127.0.0.1:33397`, datadir QA yang diverifikasi, koneksi efektif `db_cbt_system_testing`, akun `cbt_test@127.0.0.1`, dan grant hanya untuk skema testing. Browser memakai salinan SQLite QA khusus port 8022. Skema upgrade/restore/concurrency memiliki preflight terpisah dan akun QA yang dibatasi per skema.

## 4. Traceability dan browser acceptance

| Requirement | Verifikasi |
| --- | --- |
| R01 | **PASS** root login siswa dan akses staf, browser dan autentikasi PHP. |
| R02 | **PASS** buat peserta tanpa kelas/NISN dan login nomor peserta pada flow final. Login NISN/tenant dicakup regresi dan browser Group B. |
| R03 | **PASS** periode kalender independen lintas semester lewat form Admin dan upgrade default akademik. |
| R04 | **PASS** penugasan Guru independen, browser guru mengimpor dan mengoreksi, serta tes revokasi/role/scope. |
| R05 | **PASS** sesi terjadwal akademik dan independen serta fleksibel satu paket di browser. Multi-paket terjadwal teruji melalui suite. Fleksibel multi-paket ditolak backend. |
| R06 | **PASS** pembuatan akun dan enrollment fleksibel di browser, cutoff, overlap, rollback dan kuota pada suite dan harness MySQL. |
| R07 | **PASS** impor modern/legacy, roster tanpa kelas, dan UX-001 akademik. |
| R08 | **PASS** deadline 23.30–01.00, rollback akses browser lama, heartbeat, autosave, finalizer dan ledger tambahan waktu melalui suite. Browser Group B membuktikan recovery dan timeout; browser C mengulangi main flow. |
| R09 | **PASS** pengungkapan token yang sama setelah enrollment, ciphertext generasi salah ditolak, expiry, CSRF HTTP 419, rate limit HTTP 429, dan cache no-store. |
| R10 | **PASS** evaluasi menunggu uraian, Guru mengoreksi, worker menerbitkan, retry idempoten, serta nilai siswa/Admin/Excel sama. Enrollment susulan tidak mengubah nilai resmi. Regresi juga mencakup manual, penutupan kelompok, revision dan histori. |
| R11 | **PASS** dashboard siswa independen final dan akademik Group B. |
| R12 | **PASS** modal token, layout player, enam tipe dan perpindahan soal di browser. Rich content dan media privat dicakup suite; inspeksi visual kombinasi matematika, tabel dan media dalam satu attempt **NOT RUN**. |
| R13 | **PASS** zoom dan font masing-masing bekerja di Chrome desktop QA. |
| R14 | **PASS** sentinel dokumen dan fullscreen tetap aktif saat perpindahan setelah ACK. |
| R15 | **PASS** ragu tersimpan, ditandai kuning dan simbol. |
| R16 | **PASS** aksi navigasi dan pengumpulan terlihat di area atas player. |
| R17 | **PASS** modal batal dan konfirmasi di browser, single-flight dan timeout saat modal terbuka di tes JS. |

Flow A–N terbukti melalui kombinasi browser final dan regresi, dengan pemisahan A/N. Browser C membuat dan menetapkan sesi akademik baru. Pelaksanaan attempt akademik terjadwal existing memakai bukti suite dan smoke login/dashboard Group B. Browser C menjalankan alur penuh peserta independen, termasuk enam jawaban, pengumpulan, koreksi guru, publikasi, peserta susulan, dan unduhan Excel. Nilai sintetis 62,50 cocok antara siswa, Admin, dan pembacaan file Excel. Bukti Playwright di `phase-10-c-browser/evidence.json`.

Screenshot aktual ada di `phase-10-c-browser/screens/`: `01-login-siswa.png`, `02-dashboard-siswa.png`, `03-periode-independen.png`, `04-penugasan-guru.png`, `05-sesi-fleksibel.png`, `06-enrollment-independen.png`, `07-token-disamarkan.png`, `08-exam-player.png`, `09-zoom-font-ragu.png`, `10-modal-kumpulkan.png`, `11-hasil-siswa.png`, `12-laporan-admin.png`. Contact sheet `phase-10-c-browser/contact-sheet.png`. Hanya data sintetis, login belum diisi saat ditangkap, token ditutupi, dan respons kredensial sekali tampil tidak ditangkap.

## 5. Security dan concurrency

- **PASS** login dua identitas, uniqueness nomor per sekolah, tenant scope dan pencabutan Guru melalui suite. Akses bank soal, impor, koreksi, paket, monitoring, laporan dan media mengikuti kebijakan existing teruji. Tes peserta asing menolak fragmen, tes binding menolak browser berbeda, dan respons fragmen tidak menampilkan data jawaban benar atau data penilaian privat. Posisi, revisi, dan receipt autosave tetap divalidasi oleh suite.
- **PASS** disclosure Admin scoped, hash-only lama, expiry, ciphertext generasi lama, throttle/CSRF/no-store. Pindai token aktif sintetis sesi browser di audit dan log yang dipilih tanpa mencetak nilainya. Token tidak ditemukan di log atau evidence JSON yang dipindai. Ini verifikasi sampel alur, bukan audit log production. Endpoint yang memang berwenang menampilkan token merupakan pengecualian yang sengaja dilindungi.
- **PASS** harness dua proses MySQL dalam skema restore terisolasi. Start overlap menerima satu dan menolak satu. Autosave dan submit dari satu revisi hanya menulis sekali. Finalizer dan timeout submit menghasilkan satu revisi terminal. Penerbitan ulang worker simultan menghasilkan satu snapshot resmi. `phase-10-c-concurrency.log`.
- **PASS** batas enrollment pada dua proses MySQL dengan clock fixture, satu detik sebelum diterima dan tepat cutoff ditolak. `phase-10-c-cutoff.log`. Bukti kuota terakhir digunakan ulang dari Group A `phase-10-group-a-mysql-upgrade.log` karena mekanisme lock, constraint, dan jalur pembuatan akun tidak diubah Group B/C. Cakupannya dua proses dan satu slot, bukan beban massal.

## 6. Upgrade, pemulihan dan impor

- **PASS** SQLite dan MySQL upgrade dari migrasi yang sama dengan baseline, lalu enam migrasi Phase 10. Dua puluh tabel historis sintetis dibandingkan kolom per kolom termasuk sekolah/lisensi, akun, kalender, penugasan, bank soal, paket, sesi, peserta/admission/attempt, jawaban, nilai, dan publikasi. Default akademik/terjadwal tetap dan FK SQLite tidak bermasalah. Bukti `phase-10-c-old-upgrade.log`. Artefak ini adalah fixture struktur dan invariant, bukan salinan production.
- **PASS** backup dan restore SQLite ke file baru, 56 tabel, 316 baris, dua attempt dan tujuh jawaban. Integrity check dan foreign key check lulus. MySQL menggunakan dump konsisten lalu restore ke skema QA terpisah, dengan 56 checksum tabel sama. Bukti `phase-10-c-recovery/`. Pemulihan media production **NOT RUN**.
- **PASS** impor Excel modern dan legacy melalui browser dan regresi. DOCX diedit di Word Desktop 16.0 pada salinan writable, disimpan ulang, diunggah oleh Guru independen, memperlihatkan perubahan teks di pratinjau dan menyimpan enam draft. File QA `storage/logs/cbt-import-qa/group-c-word-desktop.docx`. Uji legacy Word dan keamanan media turut tercakup suite. Tidak ada perubahan algoritma penilaian.

## 7. Kesiapan hosting dan rollback

Baseline lokal hosting mendokumentasikan Apache 2.4.62, PHP 8.2.31, MySQL 8.0.45 dan Laravel 12.74.0. Verifikasi kandidat lokal memakai PHP 8.2.12 dan MySQL 8.0.30. `composer check-platform-reqs --no-dev` **PASS** pada PHP lokal, exit 0. Apache, route/cache dan izin filesystem pada host production **NOT RUN**. Tidak perlu update dependency. Jika menyiapkan vendor baru, gunakan lock yang ada dan `composer install --no-dev --optimize-autoloader`. Ganti `public/build` sebagai satu set manifest/aset hasil Vite. Pertahankan ekstensi PHP yang dipakai, terutama PDO MySQL, OpenSSL, mbstring, DOM/XML, ZIP dan GD.

Sebelum rilis, jadwalkan maintenance di luar sesi/attempt aktif. Cadangkan DB, APP_KEY, konfigurasi, dan storage privat secara konsisten, pisahkan dan uji pemulihannya. Pastikan Apache tetap menunjuk ke `public/`, file privat di luar web root dan proses web/worker punya akses write pada storage dan bootstrap/cache. Terapkan enam migrasi melalui satu proses dan cek invariant sebelum membuka layanan. Regenerasi cache konfigurasi, route dan view sesuai prosedur host. Pastikan scheduler memakai binary dan rilis yang sama. Jalankan finalizer, evaluasi, skor reguler, dan pembersihan ciphertext kedaluwarsa sesuai jadwal. Hindari reset DB, seeding, rekey, atau menimpa media dan lisensi.

Sebelum data independen/fleksibel dibuat, rollback aplikasi/aset hanya setelah memastikan kode lama dapat membaca skema yang sudah diperluas. Pertahankan migrasi aditif. Setelah ada data independen/attempt fleksibel, binary lama berisiko gagal membaca referensi kelas/kalender kosong atau menghentikan attempt. Hentikan intake, selesaikan attempt yang sah dengan versi kompatibel, lalu lakukan roll-forward atau rilis rollback yang mendukung skema baru. Restore backup produksi hanya setelah rekonsiliasi transaksi sejak titik backup, termasuk media dan hasil resmi. Jangan menjalankan down migration destruktif.

## 8. Gate

**GO kandidat teknis untuk review dan persiapan rilis. HOLD deployment** sampai persetujuan operasional terpisah, backup host, dan staging smoke selesai. **NOT RUN** untuk UAT klien dan kapasitas ujian nyata. **BACKLOG** untuk fleksibel multi-paket dan Operator Sistem. Sesi fleksibel satu paket serta multi-paket terjadwal termasuk kandidat.

Git akhir tetap pada HEAD yang sama, 80 file modified dan 19 file baru. Group C menambah perubahan pada empat file tes dan dokumen ini. Perubahan source aplikasi Group A/B tidak diubah pada Group C. Status lengkap ada di `storage/logs/phase-10-c-git.log`.

## 9. Koreksi akhir R01

Kandidat di HEAD b1b1c4e dengan koreksi di working tree. GET / menuju /login. GET dan POST /login melayani Siswa dengan nama rute login dan student.login.store. GET dan POST /staff/login melayani Admin/Guru dengan nama rute staff.login dan staff.login.store. GET /siswa/login mengarahkan ke /login untuk kompatibilitas tautan lama.

Redirect tamu mengikuti portal rute terlindungi. Rute umum memakai login Siswa, termasuk entri hasil Siswa dengan awalan /student/. Logout dan pemutusan sesi oleh middleware akun memakai portal role terkait. Login yang sah tetap membersihkan intended URL dan menuju dashboard role. Validasi identitas, pembatasan percobaan, CSRF, dan cakupan sekolah memakai mekanisme existing. Tidak ada perubahan skema atau runtime ujian.

- **PASS** route list menampilkan lima rute login dengan handler dan middleware yang sesuai. Bukti: storage/logs/final-login-routes.log.
- **PASS** regresi PHP terarah pada SQLite :memory: setelah preflight, 108 tes dan 598 assertion, exit 0. Filter AuthenticationTest, FoundationIntegrationTest, SchoolSettingsTest, ExampleTest, StudentManagementTest, TeacherManagementTest, dan ExamAdmissionTest. Bukti: storage/logs/final-login-php.log.
- **PASS** Playwright MCP pada instance lokal testing dan salinan SQLite sintetis. Admin, Guru, Siswa melalui NISN, serta Siswa melalui nomor peserta lulus login, akses dashboard terlindungi, logout, redirect dari kedua halaman login saat sudah masuk, dan akses ulang setelah cookie sesi QA dihapus. Bukti: storage/logs/final-login-browser/evidence.txt.
- **PASS** npm.cmd run build, exit 0. Bukti: storage/logs/final-login-vite.log.
- **NOT RUN** pengulangan full regression 875 tes dan MySQL untuk koreksi ini. Cakupan perubahan terbatas pada rute, redirect autentikasi, tautan Blade, dan tes terkait.

**HOLD deployment.** Pada staging, bangun ulang route cache dan verifikasi kedua URL portal setelah cutover. Gunakan /staff/login pada tautan staf.

## 10. Verifikasi akhir dan gate packaging

Popup konfirmasi latihan diganti dialog internal dengan pilihan Batal dan Ya, Selesaikan. Timer tetap menyelesaikan latihan lewat form yang sama ketika waktu habis dan menutup dialog yang masih terbuka. Konfirmasi ujian utama sudah menggunakan dialog internal. Pencarian confirm, alert, dan prompt pada view peserta dan JavaScript tidak menemukan pemanggilan dialog browser setelah koreksi.

Publikasi reguler otomatis memakai cbt:evaluate-exams lalu cbt:score-regular. Scheduler mendefinisikan keduanya setiap menit, berurutan, dengan proteksi overlap. Pengujian submission objektif membuktikan hasil belum terbit sebelum kedua command dan sudah tersedia setelah satu rangkaian command. Untuk uraian, hasil menunggu koreksi wajib; satu rangkaian pertama setelah koreksi memublikasikan revision yang siap. Dalam kondisi normal estimasinya hingga sekitar satu menit menunggu tick berikutnya, ditambah durasi proses. Koreksi yang terjadi setelah pemrosesan attempt pada tick berjalan dapat menunggu tick berikutnya. Ini estimasi dari konfigurasi, bukan pengukuran latensi production. Tick yang tertunda, proses yang overlap, atau evaluasi gagal dapat memperpanjang waktu. show_result mengatur akses Siswa; snapshot resmi tetap tersedia untuk laporan. Regresi memeriksa parity Siswa, Admin dan Excel, histori koreksi, serta hasil tersimpan yang disembunyikan dari Siswa.

PASS regresi terarah pada SQLite :memory: setelah preflight, 82 tes, 745 assertion, exit 0. Filter PracticeEngineTest, ExamPracticeTest, dan MainExamEngineTest. Bukti lokal storage/logs/phase-10-9-targeted.log. Browser latihan tambahan NOT RUN. Bukti Group C dan koreksi R01 dipakai untuk cakupan yang sama. Deployment tetap HOLD sampai persetujuan operasional, preflight, backup, dan staging smoke.

## 11. Phase 10 Group D

Revisi Monitoring Ujian dan portal siswa dipantau di [checkpoint Group D](PHASE_10_GROUP_D_CHECKPOINT.md). Deployment tetap HOLD.
