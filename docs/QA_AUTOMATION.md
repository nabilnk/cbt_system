# QA Automation CBT System

## Arsitektur dan tanggung jawab

| Lapisan | Tanggung jawab | Bukti |
| --- | --- | --- |
| Codex dan terminal | Baca arsitektur, tentukan kasus, periksa Git dan isolasi, jalankan suite, rekonsiliasi hasil dengan baseline, lalu laporkan hasil aktual | Perintah, exit code, ringkasan suite, Git status |
| Playwright MCP | Pemeriksaan browser interaktif dengan akun sintetis, snapshot aksesibilitas, reproduksi alur UI dan screenshot | URL lingkungan QA, tool, snapshot dan screenshot yang sudah ditinjau |
| Laravel Boost MCP | Inspeksi metadata skema dan koneksi serta informasi aplikasi atau route jika tool tersedia | Nama tool, driver dan ringkasan metadata tanpa kredensial |
| PHPUnit | Unit dan feature Laravel pada SQLite dan MySQL, termasuk aturan bisnis, otorisasi, transaksi, batas waktu server dan finalizer | Jumlah tes, assertion, hasil per suite |
| Node test runner | Uji logika klien secara deterministik melalui mock, termasuk autosave, keamanan, heartbeat, monitoring dan submission | Ringkasan dari `tests/JavaScript` |
| Playwright Test | Rencana final QA untuk regresi browser berulang, fixture lintas peran, matrix browser dan bukti per kasus | Laporan runner, trace dan screenshot sesuai kebutuhan |
| Manual | Verifikasi yang membutuhkan penilaian manusia, perangkat fisik atau perilaku browser/OS yang tidak dapat direproduksi secara andal | Catatan observasi dan bukti per kasus |

Periksa tool MCP yang benar-benar tersedia pada awal pekerjaan. Catat tool yang
dipanggil dan batasnya. Koneksi MCP atau demo TodoMVC hanya membuktikan
konektivitas. Baseline Batch 6.2 berasal dari regresi terminal yang telah
dijalankan sebelumnya. Cakupan browser CBT dilacak di [QA Backlog](QA_BACKLOG.md).

### Batas Laravel Boost pada uji koneksi

Koneksi Laravel Boost berhasil untuk `database_connections` dan
`database_schema`. Tiga pemeriksaan berikut berstatus BLOCKED melalui MCP
saat uji koneksi. Alternatif terminal ini dijalankan dari root proyek.

| Pemeriksaan | Batas pada sesi uji koneksi | Alternatif terminal |
| --- | --- | --- |
| Informasi aplikasi | Tool `application_info` tidak tersedia | `php artisan about --only=environment --json` |
| Versi PHP dan Laravel | Pemeriksaan versi melalui `application_info` tidak tersedia | `php -v` dan `php artisan --version` |
| Daftar route | Tool `list_routes` tidak tersedia | `php artisan route:list --json` |

## Preflight isolasi database

1. Baca `phpunit.xml`, `phpunit.mysql.xml`, `tests/TestCase.php` dan
   [ADR testing](DECISIONS.md#adr-020---database-testing-strategy). Periksa
   konfigurasi runtime efektif, environment override, URL database dan cache
   konfigurasi. Ringkas hasil tanpa menyalin isi file environment.
2. Untuk SQLite, pastikan `APP_ENV=testing`, driver `sqlite` dan
   `:memory:`. Periksa bahwa database utama yang terpasang tidak mengarah
   ke file. Untuk MySQL, pastikan `APP_ENV=testing`, driver `mysql`,
   host loopback dan skema `db_cbt_system_testing`. Cocokkan konfigurasi
   dengan hasil `SELECT DATABASE()` dan periksa hak akun pengujian.
3. Pastikan akun MySQL tidak punya hak operasi di luar skema pengujian.
   Pastikan storage fixture dan output runner terisolasi dari data yang sudah
   ada. Jalankan pengujian yang berbagi skema secara bergantian.
4. Jika target atau isolasi belum terbukti, catat BLOCKED. Refresh, migration,
   seeder dan reset hanya berlaku pada target QA yang sudah diverifikasi.

## Lingkungan browser E2E khusus

Pada final QA, siapkan instance aplikasi dengan URL testing, database E2E
khusus yang terpisah dari operasional dan skema PHPUnit, akun database terbatas,
serta storage, cache/session, antrean dan scheduler khusus. Gunakan layanan
email dan integrasi eksternal dalam mode testing. Verifikasi identitas proses
web dan worker, target database dan namespace storage sebelum membuat fixture.
Jangan jalankan worker QA terhadap antrean operasional.

Pada tahap implementasi final QA, tambahkan Playwright Test sebagai dependency
pengembangan setelah scope disetujui. Rencanakan spec di `tests/E2E`,
konfigurasi runner di root dan fixture di dalam suite. Gunakan URL QA dari
environment, panggil preflight sebelum suite, dan mulai dengan satu worker
untuk skema bersama. Paralelisme memerlukan namespace fixture terpisah atau
database per worker. Playwright Test dan database E2E belum disiapkan di tahap ini.

## Fixture, akun dan skenario reusable

- Gunakan dua sekolah sintetis, periode, kelas, peserta dengan identitas palsu,
  supervisor terjadwal, supervisor tanpa penugasan, paket pinned dan sesi
  berurutan. Pakai factory atau seeder QA yang deterministik dengan ID run.
  Simpan rahasia di environment lokal, di luar konfigurasi dan bukti Git.
- Siapkan fixture untuk Admin, Guru/Pengawas dan Siswa sesuai matriks akses
  [arsitektur](ARCHITECTURE.md). Buat konteks independen per peran dan sekolah.
  Gunakan konteks siswa kedua untuk pemulihan browser serta tab kedua dalam
  konteks yang sama untuk konflik revisi. Bedakan kedua model tersebut.
- Buat spec berdasarkan alur dan ID backlog. Gunakan locator semantik,
  snapshot hanya bila perlu, serta assertion UI dan efek server yang dapat
  diamati. Seed kondisi awal secara eksplisit dan gunakan akun/rute normal
  aplikasi. Jangan mengandalkan urutan spec atau fixed sleep untuk sinkronisasi.
- Tandai spec smoke, lifecycle, multi-role, jaringan dan aksesibilitas.
  Sisakan fullscreen nyata, kompatibilitas perangkat dan penilaian visual
  pada jalur manual bila automasi tidak cukup.

## Alur yang perlu dicakup di final QA

- **Heartbeat dan pemulihan.** Uji refresh heartbeat aktif, batas stale,
  offline/reconnect, stale binding setelah recovery dan pemisahan status
  koneksi dari pelanggaran. Uji retry setelah ACK hilang, status terakhir
  yang dikonfirmasi, serta revokasi browser lama. Simulasikan gangguan hanya
  dalam konteks browser QA. Gunakan PHPUnit dan mock untuk ambang waktu yang
  presisi serta browser untuk validasi UI dan jaringan.
- **Timer dan auto-submit.** Uji deadline eksklusif dari server, mode flexible,
  minimum dan blocking, perpanjangan yang sah, perubahan penghitung,
  finalisasi worker saat klien offline dan progres ke ujian berikutnya.
  Verifikasi worker QA berjalan, jawaban terkonfirmasi tetap tersimpan,
  finalisasi berulang tidak menggandakan efek dan ujian yang belum dimulai
  tidak dibuat selesai. Clock browser dipakai untuk uji tampilan.
- **Keamanan dan otorisasi.** Verifikasi akses own-school, supervisor yang
  ditugaskan, penolakan peran/tenant/browser lama dan privasi metadata
  monitoring. Gunakan akun sintetis dan assertion pada kontrol aplikasi
  normal serta respons yang diharapkan. Pisahkan pengujian fungsional ini dari
  penilaian keamanan, concurrency dan kapasitas yang menjadi gate final.

## Bukti dan laporan bug

Simpan screenshot, snapshot, trace dan log per run di penyimpanan QA lokal
yang aksesnya terbatas. Gunakan nama run, batch, ID kasus, role dan waktu.
Saring token, cookie, storage state, header, kredensial dan data siswa sebelum
berbagi. Trace Playwright Test dapat diaktifkan saat retry atau kegagalan.
Jika MCP tidak menyediakan trace, gunakan snapshot/screenshot dan catat
jenis bukti yang tersedia. Tentukan retensi dan akses bersama tim final QA.

Laporan bug memuat ID kasus, commit/build, URL QA, runtime, role dan fixture
sintetis, prasyarat, langkah reproduksi, expected dan actual, frekuensi,
dampak, serta tautan bukti yang sudah disaring. Sertakan exit code untuk CLI
dan status respons yang relevan untuk browser. Bedakan re-run, isu runner,
kegagalan assertion dan dugaan akar masalah.

## Alur regresi

1. Catat Git status awal, runtime, versi tool dan scope. Baca
   [Development Progress](DEVELOPMENT_PROGRESS.md) serta checklist batch.
2. Jalankan preflight dan suite PHP/JS. Tambahkan pemeriksaan browser dan
   manual hanya jika masuk scope dan lingkungan siap. Simpan hasil per jenis.
3. Bandingkan jumlah tes, assertion dan exit code terhadap baseline aktual
   Batch 6.2, yaitu SQLite 705/5.834, MySQL 705/5.834 dan JavaScript 28.
   Catat skip, warning dan alasan perubahan cakupan.
4. Ulangi Git status dan `git diff --check`. Laporkan perubahan dan artefak
   lokal, temuan terbuka, hasil yang belum diverifikasi serta keputusan gate.

```powershell
php artisan test --do-not-cache-result
php vendor/bin/phpunit --configuration=phpunit.mysql.xml --do-not-cache-result
node --test "tests/JavaScript/*.test.mjs"
```

Collision menambahkan konfigurasi default pada `artisan test`. Pada regresi
pasca-MCP, pemberian konfigurasi MySQL lewat wrapper tersebut menghasilkan
peringatan opsi ganda dan exit code 1 walaupun 705 tes lulus. Pemanggilan
PHPUnit langsung memilih satu XML dan selesai dengan exit code 0.

## Status dan kriteria penerimaan

| Status | Definisi |
| --- | --- |
| PASS | Kasus benar-benar dijalankan dan hasil memenuhi expected. Suite CLI memenuhi kriteria runner dan keluar dengan kode sukses. |
| FAIL | Kasus dijalankan dan ada deviasi terhadap expected, termasuk exit code gagal pada perintah yang dinilai. |
| BLOCKED | Prasyarat, izin, isolasi atau tool mencegah eksekusi atau verifikasi yang dapat dipercaya. Sebutkan penyebabnya. |
| NOT RUN | Belum dijalankan. PENDING adalah status perencanaan backlog untuk kasus yang masih menunggu eksekusi. |

Rilis final memerlukan baseline otomatis yang terpenuhi, pengujian E2E dan
manual prioritas yang telah dieksekusi dengan bukti, serta tidak ada kegagalan
atau blocker kritis yang belum diselesaikan. Verifikasi kompatibilitas browser
dan perangkat, isolasi tenant, privasi, continuity ujian, finalizer/scheduler,
uji beban dan concurrency sesuai target proyek, serta backup/restore dan
retensi bukti. Dokumentasikan persetujuan atas risiko tersisa. Hasil PASS pada
regresi otomatis atau konfigurasi QA belum merupakan persetujuan rilis.

Batch 6.5 regular scoring QA: verify all three weight modes, complete manual grading prerequisite, same-second regrade and freshness, scheduler ordering/retry, idempotency, school isolation and private result handling. PHPUnit covers deterministic fixtures; real browser, multi-process concurrency and load remain PENDING. Do not expose ledger contents in QA evidence containing real participant data.
