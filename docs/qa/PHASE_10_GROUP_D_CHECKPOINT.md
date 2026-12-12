# Phase 10 Group D — Monitoring Ujian dan Portal Siswa

## Baseline dan scope

Branch main mulai bersih pada ad4ba21a933bf58da8c3e69cc92f33875cf067de. Baseline deployment tetap c2dbdaa9ef7549d96d5a4c61e1ef13b8e3f8dc6e. R01 mempertahankan /login untuk Siswa, /staff/login untuk Admin/Guru, dan GET /siswa/login sebagai redirect. Group C dan Phase 10.9 tercatat di [checkpoint sebelumnya](PHASE_10_GROUP_C_RELEASE_READINESS.md).

Sebelumnya, navigasi dan dashboard staf menautkan tiga halaman yang terpisah. Snapshot menghimpun seluruh roster sebelum memotong hasil menjadi halaman 50 dan polling berlangsung tiap 15 detik. Detail membuka halaman penuh. Portal siswa menautkan kartu dan daftar hasil terpisah, dan modal token baru dapat dibuka sesudah masuk halaman detail sesi.

## Traceability

| ID | Implementasi dan verifikasi |
| --- | --- |
| R18 | Satu menu dan shortcut Monitoring Ujian untuk Admin dan Guru. URL pengawasan, pemulihan, dan detail lama tetap memiliki guard yang sama dan masih bisa dipakai langsung. |
| R19 | Polling 5 detik, berhenti saat dokumen tersembunyi, resume saat terlihat, backoff hingga 60 detik, timeout 12 detik, abort dan penolakan respons lama berdasarkan generasi pemilihan. Filter/pagination tetap aktif. Tes JS untuk overlap, backoff, akses ditolak, abort dan pergantian sesi. |
| R20 | Pilihan sekolah dan penugasan pengawas yang sama dengan monitoring lama. Sesi terbuka serta sesi fleksibel dengan attempt yang masih aktif setelah cutoff diprioritaskan. Regresi menguji deadline dan monitoring setelah cutoff. |
| R21 | Tabel 50 peserta per halaman, pencarian nama/NISN/nomor peserta, filter pelanggaran, progres, koneksi, ringkasan pelanggaran terakhir, dan penanda permintaan pemulihan yang masih aktif. Status tetap berasal dari proyeksi domain. |
| R22 | Buka Blokir dari tabel dengan alasan dan konfirmasi. Pengalihan browser melalui persetujuan atau penolakan di Detail. POST lama tetap memakai service, CSRF, tenant/supervisor scope, lock dan audit. Double click dicegah pada klien dan pengulangan ditolak oleh epoch/status server. |
| R23 | Detail read-only dimuat saat diperlukan. Riwayat pelanggaran, tindakan, tambahan waktu, dan pemulihan yang relevan ada di modal dengan loading/error dan X/Escape. Polling tetap berjalan dengan modal terbuka. |
| R24 | Inventaris interaksi di bawah. Modal native dipakai kembali dalam komponen Blade. Versi paket/soal dibuka lewat fragmen terotorisasi, dengan fallback link lama. |
| R25 | Kartu identitas dan kartu sesi. Branding sekolah dan tombol Keluar terlihat. NISN dan nomor peserta memakai login yang sama dengan Phase 10.9. |
| R26 | Shortcut cetak kartu dan hasil terpisah hilang dari dashboard siswa. Endpoint lama kompatibel, cetak kartu Admin tetap tersedia. |
| R27 | Kartu memakai status sesi, attempt, waktu server dan binding. Ketersediaan nilai dicek dari sumber resmi termasuk validitas snapshot dan show_result. Modal memakai endpoint resmi yang sama. Hasil tertunda pada halaman terbuka diperiksa tiap 30 detik saat terlihat. |
| R28 | Token dari dashboard, error di modal dan X untuk menutup. POST admission existing memakai CSRF, throttle dan pemeriksaan sekolah/binding. Perpindahan ke persiapan hanya setelah server menerima token. |

## Inventaris Detail

| Lokasi | Sebelumnya | Keputusan |
| --- | --- | --- |
| Monitoring Admin/Guru → peserta | Halaman detail baru | Modal fragment on-demand; riwayat lengkap dan tindakan lanjutan seperti tambahan waktu tetap punya halaman pengawas. |
| Riwayat versi bank soal Admin/Guru | Tautan Lihat ke versi soal | Modal read-only, link lama sebagai fallback. Kunci dan media tetap hanya untuk role dan penugasan yang diizinkan. |
| Riwayat paket Admin | Tautan Lihat ke versi paket | Modal read-only; halaman penuh tetap tersedia untuk membuka referensi silang langsung. |
| Pemilihan soal/latihan dalam paket | Tautan Lihat, sebagian membuka tab baru | Preview versi soal dalam modal; modifier klik tetap mengikuti navigasi browser. |
| Dashboard Siswa → nilai | Daftar nilai lalu navigasi ke detail | Modal ringkas pada kartu sesi, endpoint hasil langsung dipertahankan. |
| Dashboard Siswa → token | Navigasi sesi lalu modal | Modal langsung pada kartu. Halaman detail sesi lama tetap dapat membuka modal token. |
| Editor soal, koreksi uraian, pengawasan dengan banyak tindakan, detail paket lengkap, laporan, persiapan dan pemain ujian | Workspace penuh | Dipertahankan karena operasi tulis, perbandingan, pagination/workspace, atau kelanjutan ujian. |

## Query dan keamanan

Endpoint monitoring tetap GET dan memakai guard existing. Permintaan UI membawa parameter roster dan mengambil roster dari basis data dengan count serta limit 50, lalu melakukan agregasi SQL terkelompok untuk baris halaman itu, tanpa N+1. Ringkasan lama tetap tersedia untuk pemanggil endpoint yang tidak meminta proyeksi halaman. Polling tidak mengirim daftar event, isi jawaban, token, hash, atau kunci. Detail peserta mengagregasi hanya peserta terkait dan membatasi panjang riwayat. Semua akses detail menegakkan sekolah dan penugasan serta no-store.

Dashboard mengecek ID snapshot publikasi milik siswa melalui query batch lebih dulu. Snapshot yang ditemukan diperiksa dengan layanan nilai resmi sebelum tombol Lihat Hasil muncul. Modal memeriksa kembali hak saat dibuka dan hanya menerima nilai/waktu publikasi resmi. Akses hasil lintas siswa tetap ditolak. Tidak ada migrasi, dependency, perubahan pipeline skor, atau perubahan pengaturan scheduler Group D.

## File

Controller siklus versi Admin/Bank Soal serta controller publikasi, admission, monitoring, pengawasan, dan pemulihan. Service ExamAdmissionService, ExamMonitoringService, dan ResultPublicationService. Navigasi config/navigation.php dan dashboard/topbar. Blade versi soal/paket, pemilihan soal/latihan, monitoring, portal peserta dan hasil. Komponen UI overlay-dialog/read-only-detail, JavaScript exam-monitor, student-exam-portal dan read-only-detail, registrasi Vite serta layout.css. Test ExamAdmissionTest, ExamMonitoringTest, MainExamEngineTest, RegularScoringCases, ResultPublicationCases, exam-monitor.test.mjs. Daftar file rinci mengikuti diff Git commit Group D.

## Evidence browser

Folder ignored storage/logs/phase-10-d-browser/screens, data sintetis pada salinan SQLite Group C yang ditargetkan ke 127.0.0.1:8024. Hanya akun dan waktu fixture QA yang disiapkan ulang.

- 01-monitoring.png dan 02-detail.png — status berubah dari polling tanpa reload; detail dan riwayat tindakan; Escape dan X mengembalikan konteks.
- 03-dashboard.png, 04-token.png — identitas peserta dan kartu sesi; input token kosong saat screenshot. Token salah/benar dan batal diverifikasi.
- 05-recovery.png — konfirmasi Buka Blokir; double click menghasilkan satu POST, status dan audit berubah.
- 06-hasil-menunggu.png dan 07-hasil-tersedia.png — ujian dikumpulkan, hasil ditahan hingga koreksi Guru, proses skor dijalankan pada QA dan card terbuka sebagai modal setelah polling.
- 08-latihan.png — konfirmasi latihan internal dan batal.

Playwright memverifikasi Admin dan Guru yang ditugaskan dapat melihat sesi, Guru yang sama ditolak pada sesi lain, pergantian sesi dan filter bertahan antar-poll, modal versi paket dan soal, login Siswa akademik, login nomor peserta, serta endpoint cetak kartu Admin. Fullscreen/main attempt dan submission dipakai melalui flow existing. Kapasitas polling concurrent produksi dan UAT klien belum dijalankan.

Ringkasan browser yang disanitasi ada di storage/logs/phase-10-d-browser/evidence.txt.

## Regression dan gate

| Pemeriksaan | Hasil | Bukti lokal dalam storage/logs |
| --- | --- | --- |
| PHP full SQLite :memory: | PASS 879 tes, 7.730 assertion, 199,17 detik, exit 0. Preflight memeriksa APP_ENV, config cache dan PRAGMA tanpa file. | phase-10-d-full-sqlite-isolated.log |
| PHP MySQL QA terarah | PASS 360 tes, 3.172 assertion, 167,95 detik, exit 0. Cakupan monitoring, pengawasan, pemulihan, admission, user portal, auth, latihan, media, bank soal dan paket. | phase-10-d-mysql-isolated.log |
| PHP MySQL submission/publikasi | PASS 130 tes, 1.724 assertion, 103,25 detik, exit 0. Filter ExamSubmissionTest mencakup evaluasi, koreksi, publikasi, histori, hasil resmi dan laporan/Excel. | phase-10-d-mysql-publication.log |
| JavaScript semua file tests/JavaScript | PASS 35 tes, exit 0. | phase-10-d-js.log |
| Vite dan pemeriksaan whitespace kandidat | PASS npm.cmd run build dan git diff --check, exit 0. | phase-10-d-vite.log |

PHP dijalankan dengan php artisan test --compact untuk SQLite dan php vendor/bin/phpunit -c phpunit.mysql.xml --do-not-cache-result dengan filter cakupan di atas untuk MySQL. Instance MySQL lokal 127.0.0.1:33398 memakai datadir QA baru, akun cbt_test dengan grant terbatas pada db_cbt_system_testing, dan storage terpisah dari suite SQLite dan browser. Bukti riwayat Group C tetap berlaku untuk migration upgrade dan drill restore karena Group D tidak menambah migrasi. Tidak ada dependency, file deletion, atau konfigurasi host baru.

Percobaan awal menemukan ekspektasi tautan shortcut lama yang perlu mengikuti navigasi baru dan konflik file media saat dua suite memakai storage yang sama. Akses endpoint pemulihan lama tetap diuji. Suite final memakai penyimpanan terpisah. Browser melakukan smoke ulang pada build final untuk monitoring, dashboard, hasil, dan logout Siswa.

Backlog mencakup UAT/capacity test produksi, Operator Sistem dan fleksibel multi-paket. Gate packaging **GO** berdasarkan suite final dan smoke browser QA. Deployment tetap **HOLD** sampai preflight, backup, staging smoke, dan persetujuan operasional.
