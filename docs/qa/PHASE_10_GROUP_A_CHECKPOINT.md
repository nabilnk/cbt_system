# Phase 10 Group A — Checkpoint implementasi

HEAD `b1b1c4e`. Baseline [audit Phase 10](PHASE_10_CLIENT_REVISION_PLAN.md) dan [handoff impor](BATCH_9_2_9_3_IMPORT_REDESIGN.md). Working tree awal berisi perubahan impor Excel/Word, UX-001, dan dokumen audit. Deployment dan Group B berstatus **HOLD**.

| Batch | Status | Bukti |
| --- | --- | --- |
| 10.2 Kalender independen | Lulus terarah | SQLite 104 tes, 771 assertion. MySQL 8.0.30 51 tes, 448 assertion. Upgrade old schema dengan periode/paket/versi sintetis lulus pada keduanya. |
| 10.3 Identitas dan penugasan | Lulus terarah | SQLite 114 tes, 906 assertion pada regresi akun/import, lalu tes fitur independen pada kelompok acceptance. MySQL 45 tes, 284 assertion. |
| 10.4 Mode sesi dan enrollment | Implementasi lokal terverifikasi untuk sesi terjadwal dan sesi fleksibel satu paket | Acceptance SQLite dan MySQL 33 tes, 233 assertion. Upgrade MySQL, konkurensi kuota, withdrawal prepared dengan histori, dan smoke browser lulus pada pengujian terpisah. |
| 10.5 Token, timer, publikasi | Implementasi lokal terverifikasi dengan pengecualian fleksibel multi-paket | Suite runtime SQLite 283 tes, 2.927 assertion. Acceptance akhir SQLite dan MySQL masing-masing 13 tes, 140 assertion. |

## Batch 10.2

Migrasi `2026_12_11_170000_add_calendar_mode_to_exam_periods.php` menambah `calendar_mode` default akademik, menjadikan referensi tahun/semester nullable dan menambah unique index untuk kode independen melalui kolom virtual. Foreign key akademik dan unique per semester tetap dipakai. Mode dikunci sejak periode dibuat, mengikuti aturan bahwa identitas kalender sebelumnya juga tidak dapat diedit. Penurunan migrasi menolak penghapusan skema jika sudah ada periode independen.

File perubahan mencakup `ExamPeriod`, layanan `ExamFoundationService`, `ExamConfigurationService`, `ExamReadinessService`, pemeriksaan periode pada `ExamSessionService`, Blade form/list periode dan konfigurasi paket, serta `ExamFoundationTest`. Paket independen memakai roster sesi tanpa target kelas. Enrollment independen dan akses attempt merupakan scope batch lanjutan.

Preflight SQLite memverifikasi environment testing, koneksi `:memory:`, tidak ada config cache, dan PRAGMA tanpa file. Preflight MySQL memverifikasi instance loopback port 33397, direktori QA, skema testing, akun `cbt_test` dan grant hanya pada skema testing. Upgrade menggunakan skema sebelum migrasi dan memeriksa identitas/relasi periode-paket-versi, FK SQLite, serta penolakan duplicate insert melalui unique index. Bukti terminal tersimpan di `storage/logs/phase-10-2-*.log`.

## Batch 10.3–10.4

Migrasi menambah nomor peserta unik per sekolah, tabel penugasan independen dengan FK tenant, mode waktu default terjadwal, peserta sesi dengan kelas nullable, dan audit enrollment. Pembatalan roster memakai timestamp sehingga FK admission dan histori tetap tersimpan. Scope assignment independen memberikan akses bank soal yang sudah memakai pembatasan pemilik soal, dan koreksi memakai periode/mapel. Route paket dan daftar hasil Admin, serta hak pengawas per sesi, dipertahankan.

Login meminta pemilihan identitas sehingga nomor peserta yang kebetulan sama dengan NISN tidak ambigu. Nomor dikanonisasi ke huruf besar dan menjaga nol awal. Pembuatan akun baru memakai sandi acak dan respons satu kali berheader no-store. Tes menemukan guard kelas yang masih ada pada pemilihan soal dan latihan independen serta nama variabel paket yang keliru pada pembentukan roster. Keduanya diperbaiki.

Mode fleksibel sementara menerima satu paket sesuai pengecualian D03. Paket lanjutan menunggu aturan batas rangkaian. Periode independen dapat menjadwalkan roster kosong dan mengisi roster ketika jendela tersedia. Penguncian memakai sekolah lalu sesi. Bukti `storage/logs/phase-10-3-*.log` dan `storage/logs/phase-10-4-*.log`.

## Batch 10.5 dan kompatibilitas

- R08 dan D03. Admission baru, latihan, dan mulai ujian utama memeriksa jendela sesi. Ujian utama fleksibel yang sudah dimulai memakai deadline individual. Jalur recovery, heartbeat, clock, finalizer, security, dan tambahan waktu menggunakan status attempt yang tervalidasi. Start ujian utama mengambil lock sekolah dan memeriksa attempt aktif lain pada siswa yang sama. Tambahan waktu tetap memakai ledger dan batas total existing. Suite membuktikan contoh 23.30–01.00 WIB, recovery setelah jendela tutup, finalizer idempoten dan penolakan prepared pada cutoff.
- R09 dan D05. Kolom `token_ciphertext` menggunakan enkripsi Laravel, dengan plaintext terikat pada sekolah, sesi, dan hash saat diterbitkan. Hash existing tetap menjadi verifikator. Aksi pengungkapan khusus Admin menggunakan POST dengan CSRF, throttle, school scope, dan no-store. Jejak hanya memuat ID aktor/sesi, aksi dan waktu. Scheduler menghapus ciphertext kedaluwarsa tiap jam. Kunci aplikasi dan backup yang memuat ciphertext harus tetap terlindungi. Setelah perubahan kunci tanpa dukungan kunci terdahulu, token lama masih dapat diverifikasi melalui hash dan perlu diganti secara eksplisit bila ingin diungkap kembali.
- R10 dan D06. `publication_mode` tersimpan dalam konfigurasi versi. Nilai default versi lama tetap manual. Pipeline reguler existing menambah snapshot resmi per attempt/revisi untuk kebijakan otomatis. Siswa dengan izin tampil, laporan Admin, dan Excel mengambil nilai dari jalur resmi yang sama. Uji otomatis membuktikan menunggu koreksi uraian, penerbitan saat sesi masih terbuka, dan riwayat setelah koreksi ulang. Mode kelompok membekukan roster dan daftar sesi, membatasi mutasi melalui layanan, serta menjalankan penilaian existing setelah syarat kelompok terpenuhi. Versi berbobot lama yang belum punya kebijakan baru mempertahankan aturan kohort existing. Enrollment dinamis pada versi yang sudah punya hasil kelompok resmi ditolak.
- R02–R07 dan D07. Form peserta dan penugasan, kalender, konfigurasi paket, serta sesi independen tersedia. Impor Excel/Word modern dan legacy dan UX-001 akademik tetap berada dalam suite regresi. R01 dan redesign login/dashboard/player R11–R17 tetap Group B. Perubahan login saat ini hanya menambahkan opsi autentikasi nomor peserta.

### Migrasi tambahan

| Migrasi | Skema |
| --- | --- |
| `2026_12_11_170100_add_independent_participant_identity.php` | `users.participant_number` nullable dan unique per sekolah. |
| `2026_12_11_170110_create_independent_teacher_assignments.php` | Penugasan periode/mapel/guru dengan FK tenant. |
| `2026_12_11_170200_add_session_timing_and_independent_roster.php` | `timing_mode`, kelas nullable, `withdrawn_at` dan `exam_enrollment_events`. |
| `2026_12_11_170300_add_recoverable_exam_tokens.php` | Ciphertext nullable dan `exam_token_access_events`. |
| `2026_12_11_170310_add_individual_publication_and_cohort_closures.php` | Snapshot publikasi individual per revision dan closure kelompok per versi. |

Upgrade SQLite menggunakan salinan database browser dari batch sebelumnya yang telah berisi periode, paket, versi, sesi, peserta, pertanyaan, dan riwayat impor. Jumlah data, mode default, serta `PRAGMA foreign_key_check` diverifikasi. Upgrade MySQL menggunakan skema QA terpisah, tabel dan data lama sintetis, termasuk enrollment, admission dan attempt prepared. Preflight memeriksa direktori instance, port, database aktual, akun dan grant sebelum migrasi. Invariant ID dan isi baris historis diperiksa setelah upgrade. Dua proses PHP kemudian berebut satu slot tersisa pada sekolah sintetis, dengan hasil satu akun dan enrollment berhasil serta satu permintaan tertolak kuota. Bukti `storage/logs/phase-10-group-a-mysql-upgrade.log` dan `storage/logs/phase-10-browser/upgrade.log`.

### Bukti akhir

| Pemeriksaan | Hasil |
| --- | --- |
| `php artisan test --compact`, SQLite `:memory:` | 868 tes dan 7.572 assertion, exit 0. Dijalankan sebelum tes tambahan cutoff, withdrawal dan revisi otomatis, serta perbaikan tampilan kelas nullable. |
| Acceptance final SQLite | 13 tes, 140 assertion. Termasuk render roster independen setelah enrollment, cutoff prepared, histori withdrawal, dua sesi fleksibel yang overlap tetapi tidak menjalankan dua ujian utama, revisi otomatis, dan pembacaan nilai resmi dari file Excel. |
| Recovery dan monitoring SQLite | 28 tes, 237 assertion, termasuk pemulihan browser setelah tanggal tutup. |
| Acceptance akhir MySQL untuk identitas, sesi fleksibel, token, publikasi dan kohort | 13 tes, 140 assertion dan exit 0, termasuk revisi otomatis dan file Excel. Log `storage/logs/phase-10-group-a-final-mysql.log`. |
| Node dan aset | 32 tes JavaScript lulus. `npm.cmd run build` lulus. |
| Playwright MCP | Working tree kandidat pada `127.0.0.1:8020` dengan salinan SQLite terisolasi. Membuat periode independen lintas semester, menyimpan dan menetapkan sesi fleksibel tiga hari, membuat akun tanpa kelas/NISN, login nomor peserta, menambah peserta saat sesi terbuka, serta menampilkan token aktif dua kali tanpa rotasi. UX-001 akademik hanya memilih dua kelas yang sesuai. |

Smoke browser awal menemukan database sintetis tanpa lisensi dan tampilan ringkasan peserta yang memanggil nama kelas pada relasi null. Fixture lisensi ditambahkan hanya di QA. Tampilan diperbaiki agar peserta independen tampil tanpa kelas, ditambah assertion render, lalu dikonfirmasi dengan Playwright tanpa error konsol. Log akhir berada di `storage/logs/phase-10-*.log`. Artefak QA dan data sintetis diabaikan Git.

### File dan keputusan lanjut

Perubahan meliputi migrasi di atas, model `ExamPeriod`/`ExamSession`, controller Admin untuk peserta, penugasan, paket, sesi dan autentikasi, layanan peserta/guru, layanan kalender dan konfigurasi paket, admission/attempt/clock/recovery/security/monitoring, pipeline publikasi dan reporting, rute web dan scheduler, Blade terkait, serta tes fitur dan JavaScript. Inventaris Git aktual disimpan di `storage/logs/phase-10-group-a-git.txt`. Desain audit awal dan handoff Batch 9 dipertahankan.

**HOLD deployment dan Group B.** Bagian yang sengaja ditahan adalah fleksibel multi-paket. Source memiliki urutan dan alokasi durasi, tetapi belum mendefinisikan berapa lama peserta boleh menunggu di antara paket setelah intake tutup. Pilihan yang perlu disetujui adalah batas absolut rangkaian dari waktu mulai utama pertama dengan durasi yang dipatok dan aturan apakah jeda mengonsumsi alokasi, atau batas transisi terpisah dengan durasi eksplisit. Tidak ada aturan baru yang diberlakukan diam-diam.

Jika melanjutkan dari checkpoint ini, pertahankan seluruh perubahan dan uji fitur yang ditahan setelah keputusan batas rangkaian. Dua sesi yang overlap dan Excel publikasi otomatis sudah diperiksa melalui feature test, sedangkan smoke browser berfokus pada form Admin, login, enrollment dan token. Jangan melakukan rollback ke binary yang mengasumsikan kelas dan semester selalu terisi setelah fitur menerima data baru. Nonaktifkan pembuatan sesi baru, selesaikan attempt yang sah, lalu gunakan rilis kompatibel atau perbaikan maju.
