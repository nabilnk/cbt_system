# Kesiapan lingkungan QA Phase 8.1

**Batch 8.2 siap dijadwalkan dengan preflight wajib per runner.** Ketiga blocker tercatat berlaku untuk 8.7, 8.8 dan subcakupan terkait E25. Operator melaporkan preflight MySQL telah diverifikasi. Bukti runtime sesi ini belum mencakup konfigurasi efektif SQLite atau artefak preflight MySQL yang dapat diperiksa langsung. Jalur database yang belum memiliki bukti efektif tetap BLOCKED saat eksekusi. Status rilis tetap **HOLD**. Checkout QA berada pada `e0e0e5b`. [Matriks kasus](PHASE8_CASE_MATRIX.csv) · [Rekonsiliasi sumber](PHASE8_SOURCE_RECONCILIATION.md)

## Dasar verifikasi

| Pemeriksaan | Laporan operator | Bukti yang diperiksa dalam recovery ini |
| --- | --- | --- |
| Koneksi MySQL E2E dan PHPUnit, hak akses QA dan penolakan database utama | Terverifikasi | Konfigurasi PHPUnit dapat dibaca secara statis. Artefak yang mencatat target efektif E2E/PHPUnit dan hasil pemeriksaan grant atau penolakan akses belum diperiksa langsung |
| Identitas PHPUnit MySQL dan database safety guard | PASS | Profil XML dan pemeriksaan guard lokal dapat dibaca. Hasil run, exit code dan identitas koneksi efektif belum diperiksa langsung |
| Laravel Boost MCP dan Playwright MCP | PASS | Katalog namespace QA tersedia di sesi ini. Entri snapshot lokal kosong. Bukti operasi MCP atau acceptance CBT belum diperiksa langsung |
| Multi-process, load, rehearsal recovery/restore dan UAT | Runner belum diuji. Load, rehearsal dan UAT belum dilakukan | Tidak ada hasil eksekusi yang diperiksa untuk skenario ini |
| PHPUnit SQLite | Belum dilaporkan dalam konfirmasi operator | `phpunit.xml` mendeklarasikan `testing`, `sqlite` dan `:memory:` dengan environment yang dapat dioverride. Konfigurasi runtime efektif belum terbukti |

Pemeriksaan dalam sesi ini memakai pembacaan file PowerShell, katalog tool MCP, dan validasi CSV dengan Python 3.12.1 dari checkout QA. Konfirmasi operator berlaku untuk pemeriksaan yang disebutkan dan status matriks tetap mengikuti bukti per variant.

## Inventaris dan preflight per runner

| Runner | Temuan statis | Bukti wajib sebelum eksekusi |
| --- | --- | --- |
| PHPUnit SQLite | `phpunit.xml` mendeklarasikan testing, sqlite dan `:memory:`. Variabel ini tidak di-force | Verifikasi konfigurasi efektif dengan bootstrap dan environment yang sama dengan runner. Pastikan testing, koneksi sqlite dan target utama in-memory melalui metadata koneksi. Tinjau override dan URL database |
| PHPUnit MySQL | `phpunit.mysql.xml` memaksa driver dan nama database, tetapi pengaturan environment dan URL tidak dipaksa. `phpunit.mysql.qa.xml` lokal dan diabaikan Git, memaksa setting target utama termasuk host loopback dan URL kosong | Pilih satu file konfigurasi secara eksplisit. Verifikasi testing, MySQL loopback, skema `db_cbt_system_testing`, `SELECT DATABASE()` pada koneksi efektif dan hak akun terbatas pada skema uji |
| PHPUnit guard | `tests/TestCase.php` pada working tree memeriksa environment, SQLite in-memory atau MySQL loopback dengan daftar akun uji dan `SELECT DATABASE()` | Perlakukan guard sebagai lapisan tambahan. Verifikasi juga hak akun, URL/override, koneksi tambahan, cache dan setiap proses anak. Catat revisi dan status working tree yang benar-benar digunakan |
| Web dan worker E2E | Operator melaporkan koneksi MySQL E2E terverifikasi. Bukti identitas proses web dan worker perlu diperiksa sebelum skenario terkait. Target yang direncanakan `db_cbt_system_e2e` | Buktikan target efektif web dan worker secara terpisah melalui bootstrap masing-masing. Cocokkan identitas skema aktual, loopback, hak akun, storage, cache/session, queue/scheduler, namespace, fake mail dan isolasi integrasi |
| Node dan Vite | Perintah regresi tersedia di handoff | Verifikasi direktori, versi dan output lokal. Pisahkan hasil JS dan build dari acceptance runtime |
| Boost QA MCP | Operator melaporkan PASS. Katalog sesi menampilkan `database_connections` dan `database_schema`. `application_info` dan `list_routes` tidak terdaftar pada namespace QA | Setelah identitas aplikasi terverifikasi, pakai metadata yang disaring. Untuk informasi aplikasi dan route gunakan alternatif CLI |
| Playwright QA MCP | Operator melaporkan PASS. Katalog sesi menampilkan navigasi, snapshot dan screenshot. Acceptance CBT masih PENDING | Pastikan URL QA dan isolasi, mulai satu worker dan siapkan konteks bersih per peran/sekolah. Runner Playwright Test memerlukan setup terpisah jika dipilih |

Jalankan preflight sebelum setiap aktivitas yang memakai database, termasuk diagnostics yang menyentuh database, browser dan pemulihan backup. Mulai dari checkout QA dan catat commit, working tree, executable serta versi alat. Periksa keberadaan config cache, prioritas environment, URL database, identitas proses, dan konfigurasi koneksi default serta koneksi tambahan. File cache konfigurasi standar tidak ditemukan saat pemeriksaan statis. Untuk MySQL, cek konfigurasi target sebelum membuka koneksi dan cocokkan skema aktual serta hak akun dengan target yang diizinkan. Untuk SQLite, periksa database utama pada koneksi yang sama dan akses ke file data. Bukti preflight cukup berupa environment, driver, host yang sudah disaring, nama skema, kecocokan target, hasil verifikasi grant dan identitas runner. Jaga kredensial, URL berisi autentikasi dan nilai environment mentah di luar bukti.

Jika satu pemeriksaan isolasi gagal atau belum memiliki bukti, tandai aktivitas terkait **BLOCKED** sebelum bootstrap atau penulisan berisiko. Pada web dan worker, ulangi setelah penggantian konfigurasi atau restart. Reset, migrasi, seeding dan restore membutuhkan target QA yang telah terbukti serta otorisasi eksekusi yang berlaku.

## Strategi eksekusi setelah gate terpenuhi

Perintah di bawah adalah rencana. Pemeriksaan dokumentasi ini tidak menjalankannya.

```powershell
php -v
php artisan --version
php artisan about --only=environment --json
php artisan route:list --json
php artisan test --do-not-cache-result
php vendor/bin/phpunit --configuration=phpunit.mysql.xml --do-not-cache-result
node --test "tests/JavaScript/*.test.mjs"
npm run build
```

Untuk MySQL lokal, ganti argumen konfigurasi dengan `phpunit.mysql.qa.xml` hanya jika profil itu yang diperiksa di preflight. Gunakan PHPUnit langsung untuk memilih satu XML MySQL. Wrapper Artisan dengan opsi konfigurasi tambahan pernah menyebabkan opsi ganda dan exit code 1. Catat perintah, exit code, jumlah tes dan assertion aktual, skip dan warning. Pembanding historis Batch 6.2 adalah SQLite 705/5.834, MySQL 705/5.834 dan JavaScript 28. [QA Automation](../QA_AUTOMATION.md) · [Testing Checklist](../TESTING_CHECKLIST.md)

1. Jalankan alur E01–E22 berdasarkan dependensi dari rencana F.8, dengan regression PHP/Node per aturan yang relevan. Periksa penolakan role/tenant, privasi dan no-write melalui jalur aplikasi normal dengan akun sintetis. Simpan bukti per variant.
2. Jalankan browser dengan satu worker. Gunakan dua sekolah sintetis, Admin, Guru/Pengawas dan Siswa. Pisahkan konteks untuk sekolah dan peran, gunakan tab kedua pada konteks sama untuk konflik revisi, serta konteks independen untuk pemulihan. Pakai dua sesi untuk kohort, paket enam tipe soal dan fixture golden yang terpisah. Buat fixture negatif secara independen.
3. Catat waktu, zona dan UTC untuk jadwal. Gunakan clock terkendali pada PHPUnit dan jendela valid pada browser. Verifikasi UI timer, heartbeat dan rekoneksi pada browser. Periksa fullscreen dan perilaku OS, perangkat, print dan aksesibilitas pada jalur manual jika perlu.
4. Untuk E23, uji MySQL multi-process pada skema terisolasi dengan proses terkontrol dan bukti transaksi, lock, retry serta finalizer/worker. Untuk E24, ukur latensi, memori dan error dengan 500 peserta, katalog di atas 2.000 dan batas kohort yang disepakati. Untuk E25, buktikan backup/restore dan integritas di 8.8, persetujuan klien di 8.10, serta deployment rehearsal, HTTPS, antrean dan scheduler di 8.11.
5. Hentikan eksekusi terkait ketika ada P0 dan pertahankan bukti yang tersaring. Perbaikan dan retest membutuhkan catatan defect, commit/build dan cakupan regresi. Simpan manifest, log, screenshot dan trace di ruang QA terbatas. Saring token, cookie, jawaban, kredensial dan data siswa.

## Status saat ini

| Jenis | Status dan prasyarat |
| --- | --- |
| Otomatis | PENDING eksekusi regresi. Konfirmasi MySQL berasal dari operator. Preflight efektif wajib sebelum setiap runner yang memakai DB |
| Browser | PENDING eksekusi CBT. Operator melaporkan Playwright MCP PASS. Verifikasi bukti target, instance dan konteks E2E sebelum aktivitas berbasis DB |
| Manual | PENDING observasi kompatibilitas, fullscreen, print, aksesibilitas, operasi dan UAT |

## Dampak blocker terhadap batch

| Kasus | Status | Batch | Syarat penyelesaian |
| --- | --- | --- | --- |
| E23 | BLOCKED | 8.7 | Buktikan runner MySQL QA multi-process, termasuk isolasi/inheritance setiap proses anak serta bukti race, retry, lock, rollback dan scheduler overlap. Koneksi MySQL, hak akses QA, penolakan akses database utama, identitas PHPUnit MySQL dan safety guard sudah dikonfirmasi operator |
| E24 | BLOCKED | 8.7 | Verifikasi lingkungan beban terisolasi, sepakati ambang latensi, memori dan error, lalu ukur beban 500 peserta, katalog >2.000 dan batas kohort |
| E25 | BLOCKED | 8.8, terkait 8.10 dan 8.11 | Siapkan backup sintetis dan target restore terisolasi, lakukan rehearsal dan periksa integritas serta kesiapan operasi, lalu rekam persetujuan UAT |

Batch 8.2 memiliki 13 mapping PENDING dan nol mapping BLOCKED. E23–E25 tidak menahan Batch 8.2. Pada tingkat runner, PHPUnit SQLite masih memerlukan bukti target efektif in-memory. Untuk PHPUnit MySQL, lampirkan bukti yang mendasari konfirmasi operator atau lakukan preflight yang setara pada konfigurasi yang dipilih sebelum suite. Jika bukti isolasi belum tersedia ketika suite akan dijalankan, status suite DB terkait adalah **BLOCKED**. Regresi Node dan build tidak bergantung pada gate database selama dijalankan tanpa akses DB.

Recovery ini memvalidasi 1.071 mapping dan 595 ID kasus secara statis. Matriks mencatat 1.068 PENDING, 3 BLOCKED dan nol PASS aktual. Eksekusi otomatis, browser dan manual tidak dilakukan dalam recovery ini. Gate rilis **HOLD** sampai bukti kasus kritis tersedia, P0/P1 ditutup dan UAT disetujui. [Rekonsiliasi sumber](PHASE8_SOURCE_RECONCILIATION.md) · [Rencana F.8](F8_E2E_PLAN.md) · [Template bukti](F8_EVIDENCE_TEMPLATE.md)
