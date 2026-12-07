# Backlog QA CBT System

Seluruh kasus di bawah berstatus **PENDING** dan belum dijalankan. ID
`QA-<batch>-<nomor>` adalah ID backlog baru. Cakupan diekstrak dari
[Testing Checklist](TESTING_CHECKLIST.md), [Development Progress](DEVELOPMENT_PROGRESS.md)
dan dokumen batch yang disebut di setiap bagian. Langkah, fixture, tool dan bukti
adalah rancangan eksekusi berdasarkan kontrak yang terdokumentasi. ID historis
yang belum ditemukan dicatat sebagai **DOCUMENTATION GAP** tanpa asumsi pemetaan.

Baris dengan beberapa variasi memerlukan bukti untuk tiap variasi sebelum PASS.
Gunakan data sintetis dan preflight pada [QA Automation](QA_AUTOMATION.md).
Build, push, target jumlah suite dan pemeriksaan regresi yang sudah dicatat
di checklist tidak dihitung sebagai kasus manual.

## Inventaris

| Batch | Kasus PENDING |
| --- | ---: |
| 2.6 | 2 |
| 3.2 | 2 |
| 3.3 | 1 |
| 3.4 | 2 |
| 3.5 | 3 |
| 3.6 | 7 |
| 4.1 | 6 |
| 4.2 | 5 |
| 4.3 | 6 |
| 4.4 | 5 |
| 4.5 | 6 |
| 4.6 | 4 |
| 5.1 | 4 |
| 5.2 | 3 |
| 5.3 | 7 |
| 5.4 | 8 |
| 5.5 | 12 |
| 5.6 | 9 |
| 5.7 | 8 |
| 5.8 | 8 |
| 6.1 | 7 |
| 6.2 | 7 |
| **Total** | **122** |

## Pemeriksaan manual pendukung sebelum Batch 3.6

Bagian ini mencatat pemeriksaan pendukung yang disebut eksplisit di checklist.
Status PENDING berlaku untuk putaran QA ini. Tanda checklist lama, termasuk
catatan regresi manual Batch 3.4 di Development Progress, tetap merupakan
catatan historis. **DOCUMENTATION GAP.** Pemeriksaan pendukung ini tidak
memiliki naskah manual per ID di dokumen yang diperiksa.

### Batch 2.6 — Integrasi master data

Sumber cakupan batch. [TESTING_CHECKLIST.md](TESTING_CHECKLIST.md), bagian Phase 2 Final Acceptance dan MySQL Concurrency Smoke Test.

| ID | Batch | Fitur | Peran | Prasyarat | Langkah | Hasil yang diharapkan | Tool | Kelayakan automasi | Bukti | Status |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| QA-2.6-01 | 2.6 | Integrasi browser | Admin/Guru | Fixture master data dan penugasan | Buka kalender, katalog, guru dan roster dalam sekolah uji | Relasi dan akses lintas modul mengikuti aturan sekolah dan penugasan | Playwright MCP / Playwright Test | Tinggi | Snapshot alur dan hasil penolakan akses | PENDING |
| QA-2.6-02 | 2.6 | Kuota concurrency MySQL | Operator QA | Database uji terisolasi dan satu slot tersisa | Jalankan skenario dua worker pada script smoke terdokumentasi, lima kali dengan fixture independen | Tiap putaran menghasilkan satu pembuatan, satu penolakan, satu enrollment dan tanpa overflow | Terminal, tests/Manual/mysql-quota-concurrency.php | Tinggi | Ringkasan lima putaran dan konfirmasi cleanup fixture | PENDING |

### Batch 3.2 — Editor objektif

Sumber cakupan batch. [TESTING_CHECKLIST.md](TESTING_CHECKLIST.md), bagian Batch 3.2.

| ID | Batch | Fitur | Peran | Prasyarat | Langkah | Hasil yang diharapkan | Tool | Kelayakan automasi | Bukti | Status |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| QA-3.2-01 | 3.2 | Regresi browser editor | Admin/Guru | Draf sintetis pilihan tunggal, ganda, kategori dan menjodohkan | Edit, simpan dan muat ulang tiap tipe, termasuk satu penolakan input invalid | Data valid tetap tampil dan input invalid tidak menimpa draf | Playwright MCP / Playwright Test | Tinggi | Snapshot per variasi | PENDING |
| QA-3.2-02 | 3.2 | Review UI pengguna | Admin/Guru | Editor dan preview objektif | Tinjau label dan preview untuk peran pengguna | Istilah internal dan kunci privat tidak terekspos ke UI yang tidak berhak | Browser / review manual | Parsial | Screenshot UI sintetis | PENDING |

### Batch 3.3 — Editor tertulis

Sumber cakupan batch. [TESTING_CHECKLIST.md](TESTING_CHECKLIST.md), bagian Batch 3.3.

| ID | Batch | Fitur | Peran | Prasyarat | Langkah | Hasil yang diharapkan | Tool | Kelayakan automasi | Bukti | Status |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| QA-3.3-01 | 3.3 | Regresi browser jawaban tertulis | Admin/Guru | Draf jawaban pendek dan esai | Simpan alternatif jawaban pendek dan rubrik esai, muat ulang serta coba data invalid | Data valid dapat dimuat ulang dan perubahan invalid menjaga draf lama | Playwright MCP / Playwright Test | Tinggi | Snapshot kedua editor dan validasi | PENDING |

### Batch 3.4 — Konten kaya

Sumber cakupan batch. [QUESTION_BANK_ARCHITECTURE.md](QUESTION_BANK_ARCHITECTURE.md), bagian Rich Question Media Testing.

| ID | Batch | Fitur | Peran | Prasyarat | Langkah | Hasil yang diharapkan | Tool | Kelayakan automasi | Bukti | Status |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| QA-3.4-01 | 3.4 | Rich text dan stimulus | Admin/Guru | Draf sintetis dengan rich text, gambar, tabel, formula dan stimulus | Edit, simpan dan pratinjau setiap bentuk konten | Konten yang didukung dirender dan referensi media/stimulus tetap sesuai izin | Playwright MCP / Playwright Test | Parsial | Screenshot per bentuk konten | PENDING |
| QA-3.4-02 | 3.4 | Dark mode dan konsol | Admin/Guru | Editor rich text dan tema gelap | Buka editor, ganti tema dan periksa konsol saat preview | Editor tetap terbaca dan konsol tidak menunjukkan kegagalan fitur | Playwright MCP dan review visual | Parsial | Screenshot tema serta ringkasan konsol | PENDING |

### Batch 3.5 — Impor dokumen

Sumber cakupan batch. [TESTING_CHECKLIST.md](TESTING_CHECKLIST.md), bagian Batch 3.5.

| ID | Batch | Fitur | Peran | Prasyarat | Langkah | Hasil yang diharapkan | Tool | Kelayakan automasi | Bukti | Status |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| QA-3.5-01 | 3.5 | Excel dan Word | Admin/Guru | File Excel dan Word sintetis sesuai template | Pratinjau dan commit masing-masing file melalui UI | Pratinjau tidak menulis data, commit valid membuat draf dan receipt | Playwright MCP / Playwright Test | Tinggi | Snapshot preview dan receipt sintetis | PENDING |
| QA-3.5-02 | 3.5 | Media dan stimulus bersama | Admin/Guru | File impor sintetis berisi gambar dan stimulus bersama | Impor lalu buka draf dan gambar dari konteks yang sah | Referensi stimulus dan media terhubung serta akses sesuai cakupan | Playwright MCP / Playwright Test | Tinggi | Screenshot draf dan media | PENDING |
| QA-3.5-03 | 3.5 | Otorisasi, riwayat dan UI | Admin/Guru/Siswa | Riwayat impor sintetis dan dua sekolah | Buka preview dan riwayat dengan akun berhak dan tidak berhak | Riwayat hanya terlihat sesuai peran/penugasan dan tenant | Playwright MCP / Playwright Test | Tinggi | Snapshot riwayat dan penolakan | PENDING |

## Batch 3.6 — Bank soal

Sumber cakupan batch. [TESTING_CHECKLIST.md](TESTING_CHECKLIST.md) dan [QUESTION_BANK_ARCHITECTURE.md](QUESTION_BANK_ARCHITECTURE.md).

**DOCUMENTATION GAP.** Checklist menyebut kelompok manual, tanpa ID historis atau prosedur rinci.

| ID | Batch | Fitur | Peran | Prasyarat | Langkah | Hasil yang diharapkan | Tool | Kelayakan automasi | Bukti | Status |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| QA-3.6-01 | 3.6 | Publikasi enam tipe | Admin/Guru berwenang | Draf valid tiap tipe | Publikasikan setiap tipe dan buka riwayatnya | Versi terbit menyimpan kontrak tipe dan draf yang belum lengkap ditolak | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-3.6-02 | 3.6 | Revisi enam tipe | Admin/Guru berwenang | Enam versi terbit | Buat revisi tiap tipe dan bandingkan versi | Draf baru tersedia, versi terbit tetap imutabel | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-3.6-03 | 3.6 | Konflik dua tab | Admin/Guru berwenang | Draf yang sama dibuka di dua tab | Simpan perubahan di tab pertama, lalu simpan dari tab kedua | Revisi usang ditolak tanpa menimpa perubahan yang sudah tersimpan | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-3.6-04 | 3.6 | Media dan rollback | Admin/Guru berwenang | Draf dan media sintetis | Uji perubahan gagal dan buka media yang direferensikan versi terbit | Penulisan gagal menjaga kondisi lama dan media historis tetap sesuai izin | Playwright MCP + PHPUnit/Node atau audit read-only sesuai lapisan | Parsial | Snapshot UI atau keluaran/assertion yang membuktikan efek server | PENDING |
| QA-3.6-05 | 3.6 | Integrasi Excel | Admin/Guru berwenang | Workbook sesuai template | Pratinjau, impor, lalu terbitkan draf valid | Impor membuat draf V1 yang dapat diterbitkan | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-3.6-06 | 3.6 | Integrasi Word | Admin/Guru berwenang | Dokumen Word terstruktur | Pratinjau, impor, lalu terbitkan draf valid | Impor membuat draf V1 yang dapat diterbitkan | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-3.6-07 | 3.6 | Rute dan keamanan UI | Admin/Guru/Siswa | Dua sekolah dan peran yang berbeda | Buka editor, riwayat dan media dari peran yang berhak dan tidak berhak | Akses mengikuti sekolah, penugasan dan peran | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |

## Batch 4.1 — Fondasi ujian

Sumber cakupan batch. [TESTING_CHECKLIST.md](TESTING_CHECKLIST.md) dan [EXAM_MANAGEMENT_ARCHITECTURE.md](EXAM_MANAGEMENT_ARCHITECTURE.md).

**DOCUMENTATION GAP.** Checklist manual bersifat umum.

| ID | Batch | Fitur | Peran | Prasyarat | Langkah | Hasil yang diharapkan | Tool | Kelayakan automasi | Bukti | Status |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| QA-4.1-01 | 4.1 | Rute dan kondisi kosong | Admin/Guru/Siswa | Sekolah tanpa periode | Buka navigasi dan halaman periode dari ketiga peran | Admin melihat kondisi kosong, peran lain ditolak | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-4.1-02 | 4.1 | Validasi periode | Admin | Semester aktif dan periode yang sudah ada | Uji tanggal, kode duplikat dan periode tumpang-tindih dengan kode berbeda | Tanggal invalid dan kode duplikat ditolak, overlap yang sah diterima | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-4.1-03 | 4.1 | Arsip dan identitas periode | Admin | Periode kosong dan periode dengan paket | Coba arsipkan keduanya dan ubah identitas atau tanggal terkunci | Hanya periode kosong dapat diarsipkan dan batas mutasi berlaku | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-4.1-04 | 4.1 | Paket dan V1 | Admin | Periode dan mapel yang sah | Buat paket, lalu edit metadata draf | Tepat satu V1 terbentuk dan edit mempertahankan identitas versi | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-4.1-05 | 4.1 | Revisi dan isolasi | Admin sekolah A/B | Bentuk draf usang serta paket tenant lain | Simpan revisi usang dan buka paket tenant lain | Revisi usang dan akses lintas sekolah ditolak | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-4.1-06 | 4.1 | Referensi dan rollback | Admin | Fixture periode/semester/kelas serta kondisi transaksi gagal | Periksa schema dan jalankan kasus kegagalan pada suite terisolasi | FK menjaga sekolah dan kegagalan tidak menyisakan paket parsial | Playwright MCP + PHPUnit/Node atau audit read-only sesuai lapisan | Parsial | Snapshot UI atau keluaran/assertion yang membuktikan efek server | PENDING |

## Batch 4.2 — Konfigurasi paket

Sumber cakupan batch. [DEVELOPMENT_PROGRESS.md](DEVELOPMENT_PROGRESS.md) dan [EXAM_MANAGEMENT_ARCHITECTURE.md](EXAM_MANAGEMENT_ARCHITECTURE.md).

**DOCUMENTATION GAP.** Checklist menyebut manual QA dan SQL lintas sekolah/tahun, tanpa rincian kasus manual.

| ID | Batch | Fitur | Peran | Prasyarat | Langkah | Hasil yang diharapkan | Tool | Kelayakan automasi | Bukti | Status |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| QA-4.2-01 | 4.2 | Target kelas | Admin | Kelas aktif/nonaktif, tahun dan sekolah berbeda | Simpan target valid dan coba target yang tidak memenuhi syarat | Hanya kelas aktif pada sekolah dan tahun periode diterima | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-4.2-02 | 4.2 | Mode submit dan navigasi | Admin | Draf paket dengan durasi | Simpan flexible, minimum dan blocking dengan navigasi bebas/sekuensial, lalu coba minimum yang mencapai durasi | Mode yang valid tersimpan, minimum yang tidak valid ditolak | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-4.2-03 | 4.2 | Pembobotan konfigurasi | Admin | Draf dengan opsi bobot | Simpan equal, by_type, per_question dan response-based sesuai konfigurasi | Persentase per tipe divalidasi dan mode response-based tidak memakai bobot manual | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-4.2-04 | 4.2 | Kebijakan dan opsi | Admin | Draf yang dapat diedit | Periksa opsi pengacakan, hasil dan toleransi 0–20 | Konfigurasi mengikuti batas dan kebijakan tetap | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-4.2-05 | 4.2 | Penggantian atomik | Admin | Dua tab dan target awal tersimpan | Simpan konfigurasi lalu coba perubahan usang atau target invalid | Revisi valid naik sekali dan target lama bertahan pada kegagalan | Playwright MCP + PHPUnit/Node atau audit read-only sesuai lapisan | Parsial | Snapshot UI atau keluaran/assertion yang membuktikan efek server | PENDING |

## Batch 4.3 — Penugasan soal

Sumber cakupan batch. [TESTING_CHECKLIST.md](TESTING_CHECKLIST.md) dan [EXAM_MANAGEMENT_ARCHITECTURE.md](EXAM_MANAGEMENT_ARCHITECTURE.md).

**DOCUMENTATION GAP.** Checklist manual bersifat umum.

| ID | Batch | Fitur | Peran | Prasyarat | Langkah | Hasil yang diharapkan | Tool | Kelayakan automasi | Bukti | Status |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| QA-4.3-01 | 4.3 | Katalog | Admin | Soal dari beberapa mapel, tipe dan sekolah | Cari, filter, paginasi dan buka versi historis yang berhak | Katalog terbatas pada mapel/sekolah dan menampilkan versi terbit terbaru | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-4.3-02 | 4.3 | Pemilihan halaman dan acak | Admin | Katalog terbit dengan enam tipe | Tambahkan halaman dan pilih acak dari hasil filter | Pilihan berasal dari pool filter dan semua tipe yang didukung dapat dipilih | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-4.3-03 | 4.3 | Urutan, clear dan batas | Admin | Daftar assignment terisi | Susun ulang, kosongkan dan coba data duplikat atau melebihi batas | Urutan kontigu, pengosongan valid, identitas duplikat dan batas invalid ditolak | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-4.3-04 | 4.3 | Bobot dan peringatan | Admin | Draf dengan beberapa tipe | Ubah bobot, ganti mode dan cek peringatan komposisi | Bobot individual dipertahankan dan hanya berlaku pada mode yang sesuai | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-4.3-05 | 4.3 | Pinning historis | Admin | Soal terbit yang sudah dipilih | Terbitkan versi soal baru lalu buka assignment sebelumnya | Assignment tetap menunjuk versi terbit yang dipilih semula | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-4.3-06 | 4.3 | Validasi dan transaksi | Admin/Guru | Versi terbit, input invalid dan revisi usang | Coba akses peran lain, tulis daftar tidak sah dan ubah versi terbit | Akses/tulisan ditolak dan daftar lama dipertahankan | Playwright MCP + PHPUnit/Node atau audit read-only sesuai lapisan | Parsial | Snapshot UI atau keluaran/assertion yang membuktikan efek server | PENDING |

## Batch 4.4 — Konfigurasi latihan

Sumber cakupan batch. [TESTING_CHECKLIST.md](TESTING_CHECKLIST.md) dan [EXAM_MANAGEMENT_ARCHITECTURE.md](EXAM_MANAGEMENT_ARCHITECTURE.md).

**DOCUMENTATION GAP.** Checklist manual bersifat umum.

| ID | Batch | Fitur | Peran | Prasyarat | Langkah | Hasil yang diharapkan | Tool | Kelayakan automasi | Bukti | Status |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| QA-4.4-01 | 4.4 | Durasi dan instruksi | Admin | Versi draf dengan konfigurasi kosong | Simpan durasi dan instruksi sah lalu uji batas konfigurasi | Latihan wajib, durasi 1–60 menit dan instruksi wajib | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-4.4-02 | 4.4 | Katalog enam tipe | Admin | Soal published latihan dan utama | Cari/filter, pilih acak dan susun soal keenam tipe | Daftar latihan valid berisi 1–20 soal dan tidak berbobot | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-4.4-03 | 4.4 | Overlap dua arah | Admin | Soal sudah dipakai pada salah satu daftar | Coba tambah identitas sama dari versi berbeda ke daftar lain | Kedua jalur menolak overlap berdasarkan identitas soal | Playwright MCP + PHPUnit/Node atau audit read-only sesuai lapisan | Parsial | Snapshot UI atau keluaran/assertion yang membuktikan efek server | PENDING |
| QA-4.4-04 | 4.4 | Pinning dan revisi | Admin | Dua tab draf dan versi historis | Simpan satu tab dan coba simpan perubahan lama, cek referensi | Revisi usang ditolak dan referensi pinned tetap sama | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-4.4-05 | 4.4 | Isolasi dan rollback | Admin/Guru/Siswa | Versi terbit dan fixture beda sekolah | Coba penggantian invalid dan akses di luar peran | Versi terbit tetap read-only dan konfigurasi lama bertahan | Playwright MCP + PHPUnit/Node atau audit read-only sesuai lapisan | Parsial | Snapshot UI atau keluaran/assertion yang membuktikan efek server | PENDING |

## Batch 4.5 — Sesi ujian

Sumber cakupan batch. [TESTING_CHECKLIST.md](TESTING_CHECKLIST.md) dan [EXAM_MANAGEMENT_ARCHITECTURE.md](EXAM_MANAGEMENT_ARCHITECTURE.md).

**DOCUMENTATION GAP.** Checklist manual bersifat umum.

| ID | Batch | Fitur | Peran | Prasyarat | Langkah | Hasil yang diharapkan | Tool | Kelayakan automasi | Bukti | Status |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| QA-4.5-01 | 4.5 | Rencana multi-ujian dan UTC | Admin | Periode dan beberapa versi paket | Susun urutan dan simpan jadwal lokal valid serta jadwal terlalu pendek | Urutan pinned dan UTC benar, jendela wajib mencakup latihan dan utama | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-4.5-02 | 4.5 | Roster dan supervisor | Admin | Kelas target, peserta dan guru aktif/nonaktif | Coba mode semua/pilihan, pembagian kelas dan refresh roster | Roster sesuai pilihan, guru dan kelas harus eligible | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-4.5-03 | 4.5 | Konflik dan pendaftaran ganda | Admin | Sesi yang sudah memakai peserta/pengawas | Buat sesi overlap dan pendaftaran ulang paket | Konflik dan duplikasi ditolak sesuai cakupan periode | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-4.5-04 | 4.5 | Revisi usang dan rollback | Admin | Dua tab dan versi paket yang berubah | Coba simpan rencana usang dan penggantian roster tidak sah | Rencana/revisi usang ditolak tanpa data parsial | Playwright MCP + PHPUnit/Node atau audit read-only sesuai lapisan | Parsial | Snapshot UI atau keluaran/assertion yang membuktikan efek server | PENDING |
| QA-4.5-05 | 4.5 | Penerbitan dan rotasi token | Admin | Rencana sesi yang valid | Terbitkan token, rotasi dan coba perubahan yang membatalkannya | TTL mengikuti jendela, token lama invalid dan penyimpanan terdiri dari hash | Playwright MCP + PHPUnit/Node atau audit read-only sesuai lapisan | Parsial | Snapshot UI atau keluaran/assertion yang membuktikan efek server | PENDING |
| QA-4.5-06 | 4.5 | Pembatalan dan akses | Admin/Guru/Siswa | Draf sesi dan akun beda sekolah | Batalkan draf dan cek rute dengan peran lain | Histori ada, konflik dilepas dan akses tanpa hak ditolak | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |

## Batch 4.6 — Publikasi dan penjadwalan

Sumber cakupan batch. [TESTING_CHECKLIST.md](TESTING_CHECKLIST.md) dan [EXAM_MANAGEMENT_ARCHITECTURE.md](EXAM_MANAGEMENT_ARCHITECTURE.md).

**DOCUMENTATION GAP.** Checklist menyebut manual QA lintas batch, tanpa naskah kasus 4.6.

| ID | Batch | Fitur | Peran | Prasyarat | Langkah | Hasil yang diharapkan | Tool | Kelayakan automasi | Bukti | Status |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| QA-4.6-01 | 4.6 | Kesiapan publikasi | Admin | Draf valid dan draf dengan komposisi/media invalid | Coba terbitkan keduanya | Hanya konfigurasi, target, referensi, komposisi dan media valid yang diterbitkan | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-4.6-02 | 4.6 | Revisi dan riwayat | Admin | Versi terbit lengkap | Buat revisi dan lihat versi historis | Draf menyalin konfigurasi dan referensi, riwayat tetap imutabel | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-4.6-03 | 4.6 | Gate penjadwalan | Admin | Rencana draf dan variasi roster, waktu, lisensi dan versi | Jadwalkan rencana valid dan rencana dengan perubahan/prasyarat gagal | Hanya rencana exact dan siap yang dijadwalkan, tanpa penggantian roster diam-diam | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-4.6-04 | 4.6 | Imutabilitas sesi dan token | Admin | Sesi terjadwal sebelum mulai dan token rencana | Coba edit, rotasi, batalkan dan cek token lama | Edit ditolak, rotasi/pembatalan sesuai batas waktu dan histori tersimpan | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |

## Batch 5.1 — Admission peserta

Sumber cakupan batch. [TESTING_CHECKLIST.md](TESTING_CHECKLIST.md) dan [EXAM_ENGINE_ARCHITECTURE.md](EXAM_ENGINE_ARCHITECTURE.md).

**DOCUMENTATION GAP.** Step 12 dirujuk tanpa naskah kasus.

| ID | Batch | Fitur | Peran | Prasyarat | Langkah | Hasil yang diharapkan | Tool | Kelayakan automasi | Bukti | Status |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| QA-5.1-01 | 5.1 | Daftar dan persiapan | Siswa | Sesi terjadwal dan roster subset | Buka daftar/detail sebagai peserta dan siswa di luar roster | Hanya sesi eligible terlihat, tanpa materi ujian sebelum waktunya | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-5.1-02 | 5.1 | Token dan jendela UTC | Siswa | Token sintetis valid, invalid, expired dan sesi di batas waktu | Ajukan admission di kondisi tersebut dan ulangi input invalid | Validasi server, batas eksklusif dan throttle berlaku | Playwright MCP + PHPUnit/Node atau audit read-only sesuai lapisan | Parsial | Snapshot UI atau keluaran/assertion yang membuktikan efek server | PENDING |
| QA-5.1-03 | 5.1 | Binding browser | Siswa | Satu sesi eligible, dua konteks browser | Masuk, ulang dari konteks awal, lalu coba konteks kedua | Retry konteks awal idempoten dan konteks kedua tidak mengganti grant | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-5.1-04 | 5.1 | Kelayakan dan privasi | Siswa | Fixture beda sekolah dan akun tidak aktif | Coba akses silang dan admission saat kelayakan berubah | Akses ditolak dan token tidak terekspos | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |

## Batch 5.2 — Fondasi attempt dan recovery

Sumber cakupan batch. [TESTING_CHECKLIST.md](TESTING_CHECKLIST.md) dan [EXAM_ENGINE_ARCHITECTURE.md](EXAM_ENGINE_ARCHITECTURE.md).

**DOCUMENTATION GAP.** Step 12 recovery dirujuk tanpa naskah kasus.

| ID | Batch | Fitur | Peran | Prasyarat | Langkah | Hasil yang diharapkan | Tool | Kelayakan automasi | Bukti | Status |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| QA-5.2-01 | 5.2 | Persiapan urutan attempt | Siswa | Admission valid pada sesi multi-ujian | Siapkan attempt, ulangi dan coba melompati ujian | Attempt sama dipakai ulang, versi pinned dan urutan dipatuhi | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-5.2-02 | 5.2 | Permintaan recovery | Siswa/Admin/Pengawas | Attempt belum dimulai, dua konteks dan staf berwenang | Ajukan dari browser tujuan dan setujui dengan alasan | Binding dipindah, tiket dicatat dan browser lama ditolak | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-5.2-03 | 5.2 | Penolakan dan izin recovery | Siswa/Admin/Pengawas | Tiket pending dan staf beda cakupan | Coba akses silang, tolak tiket atau putuskan tiket bersaing | Aksi terbatas staf berwenang dan keputusan menjaga attempt asli | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |

## Batch 5.3 — Practice engine

Sumber cakupan batch. [DECISIONS.md](DECISIONS.md) dan [EXAM_ENGINE_ARCHITECTURE.md](EXAM_ENGINE_ARCHITECTURE.md).

**DOCUMENTATION GAP.** Checklist practice tercantum dua kali di DECISIONS.md dan dideduplikasi.

| ID | Batch | Fitur | Peran | Prasyarat | Langkah | Hasil yang diharapkan | Tool | Kelayakan automasi | Bukti | Status |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| QA-5.3-01 | 5.3 | Enam tipe dan simpan | Siswa | Latihan pinned berisi enam tipe | Mulai dan simpan jawaban untuk tiap tipe | Proyeksi soal aman dan jawaban latihan tersimpan terpisah | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-5.3-02 | 5.3 | Rich media | Siswa | Latihan dengan media privat | Buka media selama latihan dari konteks sah dan konteks lain | Media hanya tersedia untuk attempt dan konteks yang berwenang | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-5.3-03 | 5.3 | Deadline server | Siswa | Latihan aktif mendekati deadline | Reload lalu coba simpan di batas akhir | Clock tidak reset dan penulisan saat deadline ditolak | Playwright MCP + PHPUnit/Node atau audit read-only sesuai lapisan | Parsial | Snapshot UI atau keluaran/assertion yang membuktikan efek server | PENDING |
| QA-5.3-04 | 5.3 | Stale tab | Siswa | Dua tab latihan yang sama | Simpan dari satu tab dan ulangi dengan revisi lama dari tab lain | Revisi lama ditolak tanpa menimpa jawaban | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-5.3-05 | 5.3 | Offline | Siswa | Latihan aktif dan browser QA dapat disimulasikan offline | Putus koneksi hingga deadline lalu sambungkan | Batas logis tetap berlaku dan jawaban terlambat tidak diterima | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-5.3-06 | 5.3 | Transfer browser | Siswa/Admin/Pengawas | Latihan aktif dengan jawaban terkonfirmasi | Pindahkan binding melalui recovery resmi | Clock dan jawaban bertahan, akses konteks lama berhenti | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-5.3-07 | 5.3 | Selesai manual atau timeout | Siswa | Fixture latihan aktif untuk dua jalur | Selesaikan manual, ulangi pada fixture lain setelah deadline | Alasan/timestamp sesuai kondisi dan ujian utama belum tersubmit | Playwright MCP + PHPUnit/Node atau audit read-only sesuai lapisan | Parsial | Snapshot UI atau keluaran/assertion yang membuktikan efek server | PENDING |

## Batch 5.4 — Ujian utama

Sumber cakupan batch. [TESTING_CHECKLIST.md](TESTING_CHECKLIST.md) dan [EXAM_ENGINE_ARCHITECTURE.md](EXAM_ENGINE_ARCHITECTURE.md).

**DOCUMENTATION GAP.** Kelompok manual tersedia tanpa ID historis.

| ID | Batch | Fitur | Peran | Prasyarat | Langkah | Hasil yang diharapkan | Tool | Kelayakan automasi | Bukti | Status |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| QA-5.4-01 | 5.4 | Enam tipe | Siswa | Latihan selesai dan enam tipe soal terbit | Mulai ujian dan simpan jawaban masing-masing tipe | Render aman dan respons valid tersimpan | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-5.4-02 | 5.4 | Shuffle aktif/nonaktif | Siswa | Paket pinned dengan variasi flag | Mulai attempt pada kedua konfigurasi dan buka kembali | Urutan mengikuti konfigurasi dan snapshot konsisten per attempt | Playwright MCP + PHPUnit/Node atau audit read-only sesuai lapisan | Parsial | Snapshot UI atau keluaran/assertion yang membuktikan efek server | PENDING |
| QA-5.4-03 | 5.4 | Refresh | Siswa | Attempt aktif dengan posisi tersimpan | Refresh atau buka kembali | Posisi tersimpan dan timer awal dipertahankan | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-5.4-04 | 5.4 | Navigasi bebas dan sekuensial | Siswa | Dua paket dengan mode berbeda | Pilih posisi pada mode bebas dan coba lompat pada mode sekuensial | Mode sekuensial maju melalui simpan-lanjut sesuai urutan | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-5.4-05 | 5.4 | Deadline | Siswa | Attempt aktif mendekati batas | Coba akses soal atau simpan pada deadline | Deadline server menolak operasi yang terlambat | Playwright MCP + PHPUnit/Node atau audit read-only sesuai lapisan | Parsial | Snapshot UI atau keluaran/assertion yang membuktikan efek server | PENDING |
| QA-5.4-06 | 5.4 | Media privat | Siswa | Attempt dengan media pinned | Buka media melalui konteks peserta yang sah dan konteks lain | Hanya media dalam cakupan attempt dapat diakses | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-5.4-07 | 5.4 | Stale tab | Siswa | Dua tab dengan revisi sama | Simpan keduanya bergantian | State yang sudah dikonfirmasi tetap utuh | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-5.4-08 | 5.4 | Recovery | Siswa/Admin/Pengawas | Attempt aktif dan jawaban tersimpan | Pindah binding lalu lanjutkan ujian | Snapshot, posisi dan timer tetap berlaku | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |

## Batch 5.5 — Autosave

Sumber cakupan batch. [TESTING_CHECKLIST.md](TESTING_CHECKLIST.md) dan [EXAM_ENGINE_ARCHITECTURE.md](EXAM_ENGINE_ARCHITECTURE.md).

**DOCUMENTATION GAP.** Kelompok manual tersedia tanpa ID historis.

| ID | Batch | Fitur | Peran | Prasyarat | Langkah | Hasil yang diharapkan | Tool | Kelayakan automasi | Bukti | Status |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| QA-5.5-01 | 5.5 | Debounce browser | Siswa | Ujian aktif dan input dapat diedit | Lakukan beberapa edit cepat | Autosave menggabungkan perubahan sesuai debounce dan mengirim satu payload inflight | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-5.5-02 | 5.5 | Enam tipe | Siswa | Ujian memuat enam tipe | Edit setiap tipe dan baca status konfirmasi | Respons yang sah dapat di-ACK dan dipulihkan | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-5.5-03 | 5.5 | Offline/reconnect | Siswa | Attempt aktif dan koneksi QA terkendali | Putus lalu pulihkan jaringan sebelum deadline | UI membedakan pending dan terkonfirmasi, retry mengikuti kebijakan | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-5.5-04 | 5.5 | Timeout/retry | Siswa | ACK dapat ditunda secara terkendali | Tunda ACK lalu amati retry yang sah | ID dan body tetap sama tanpa efek ganda | Playwright MCP + PHPUnit/Node atau audit read-only sesuai lapisan | Parsial | Snapshot UI atau keluaran/assertion yang membuktikan efek server | PENDING |
| QA-5.5-05 | 5.5 | Flag review | Siswa | Soal dapat disimpan | Ubah ragu-ragu dan buka kembali posisi | Flag terkonfirmasi bertahan | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-5.5-06 | 5.5 | Navigasi | Siswa | Edit belum terkonfirmasi | Pindah soal dengan save-and-navigate | Navigasi menunggu ACK dan posisi tersimpan atomik | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-5.5-07 | 5.5 | Stale tab | Siswa | Dua tab aktif | Simpan dari satu tab dan kirim revisi usang dari tab lain | Konflik tidak menimpa state baru | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-5.5-08 | 5.5 | Recovery | Siswa/Admin/Pengawas | Edit terkonfirmasi dan konteks baru | Pulihkan binding dan buka state | Hanya jawaban/posisi terkonfirmasi dipulihkan tanpa reset timer | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-5.5-09 | 5.5 | Media privat | Siswa | Soal dengan media dan konteks revoked | Buka media sebelum dan setelah transfer | Konteks lama tidak lagi berwenang | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-5.5-10 | 5.5 | BFCache | Siswa | Browser yang mendukung cache navigasi | Lakukan kembali/maju melalui riwayat | Halaman yang kembali mengikuti state aktual dan tidak menggandakan penulisan | Playwright MCP + PHPUnit/Node atau audit read-only sesuai lapisan | Parsial | Snapshot UI atau keluaran/assertion yang membuktikan efek server | PENDING |
| QA-5.5-11 | 5.5 | Aksesibilitas | Siswa | Form dengan status autosave | Gunakan keyboard dan teknologi bantu untuk edit/navigasi | Kontrol dan status dapat dipahami dan dipakai | Browser/perangkat nyata dan review manual | Parsial | Catatan observasi dan screenshot/video bila tersedia | PENDING |
| QA-5.5-12 | 5.5 | Dark mode | Siswa | Tema gelap tersedia | Edit jawaban dan periksa status/flag | Status dan kontrol tetap terbaca | Browser/perangkat nyata dan review manual | Parsial | Catatan observasi dan screenshot/video bila tersedia | PENDING |

## Batch 5.6 — Keamanan ujian

Sumber cakupan batch. [TESTING_CHECKLIST.md](TESTING_CHECKLIST.md) dan [EXAM_ENGINE_ARCHITECTURE.md](EXAM_ENGINE_ARCHITECTURE.md).

**DOCUMENTATION GAP.** Kelompok manual tersedia tanpa ID historis.

| ID | Batch | Fitur | Peran | Prasyarat | Langkah | Hasil yang diharapkan | Tool | Kelayakan automasi | Bukti | Status |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| QA-5.6-01 | 5.6 | Fullscreen dan visibility | Siswa | Browser/perangkat yang mendukung fullscreen | Masuk fullscreen dan lakukan perpindahan visibility sah | Gate dan pelaporan mengikuti kebijakan dengan deduplikasi | Browser/perangkat nyata dan review manual | Parsial | Catatan observasi dan screenshot/video bila tersedia | PENDING |
| QA-5.6-02 | 5.6 | False positive saat navigasi | Siswa | Ujian aktif dan navigasi yang disetujui | Lanjutkan setelah ACK | Navigasi yang disetujui tidak dicatat sebagai pelanggaran | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-5.6-03 | 5.6 | Gangguan jaringan | Siswa | Attempt aktif dan kontrol jaringan QA | Putus dan pulihkan koneksi | Gangguan jaringan sendiri tidak menghasilkan pelanggaran | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-5.6-04 | 5.6 | Toleransi | Siswa | Fixture dengan batas diketahui | Lakukan kejadian sah untuk verifikasi hingga batas | Event unik dihitung dan blok berlaku sesuai batas | Playwright MCP + PHPUnit/Node atau audit read-only sesuai lapisan | Parsial | Snapshot UI atau keluaran/assertion yang membuktikan efek server | PENDING |
| QA-5.6-05 | 5.6 | Block/unblock | Siswa/Admin/Pengawas | Attempt terblokir dan staf berwenang | Periksa UI blok dan lakukan unblock resmi | Akses mengikuti status server dan audit tercatat | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-5.6-06 | 5.6 | Recovery saat diblokir | Siswa/Admin/Pengawas | Attempt terblokir dan konteks kedua | Pulihkan binding | Block tetap berlaku dan jawaban bertahan | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-5.6-07 | 5.6 | Kompatibilitas browser | Siswa | Matriks browser/perangkat target | Jalankan gate dan periksa dukungan di tiap target | Kebijakan perangkat dan pesan UI konsisten | Browser/perangkat nyata dan review manual | Parsial | Catatan observasi dan screenshot/video bila tersedia | PENDING |
| QA-5.6-08 | 5.6 | Deadline | Siswa | Ujian aktif mendekati deadline dan gate keamanan | Capai batas waktu lalu cek status | Aturan deadline server tetap berlaku | Playwright MCP + PHPUnit/Node atau audit read-only sesuai lapisan | Parsial | Snapshot UI atau keluaran/assertion yang membuktikan efek server | PENDING |
| QA-5.6-09 | 5.6 | Aksesibilitas | Siswa | Gate dan indikator peringatan tersedia | Gunakan keyboard serta teknologi bantu | Peringatan dan aksi yang sah dapat dikenali | Browser/perangkat nyata dan review manual | Parsial | Catatan observasi dan screenshot/video bila tersedia | PENDING |

## Batch 5.7 — Submission

Sumber cakupan batch. [TESTING_CHECKLIST.md](TESTING_CHECKLIST.md) dan [EXAM_ENGINE_ARCHITECTURE.md](EXAM_ENGINE_ARCHITECTURE.md).

**DOCUMENTATION GAP.** Checklist menggabungkan cakupan otomatis dan skenario manual worker, jaringan, recovery dan fullscreen.

| ID | Batch | Fitur | Peran | Prasyarat | Langkah | Hasil yang diharapkan | Tool | Kelayakan automasi | Bukti | Status |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| QA-5.7-01 | 5.7 | Mode pengumpulan dan batas | Siswa | Fixture flexible, minimum dan blocking | Uji submit sebelum/sesudah minimum dan tepat deadline | Server menerapkan mode dan prioritas deadline | Playwright MCP + PHPUnit/Node atau audit read-only sesuai lapisan | Parsial | Snapshot UI atau keluaran/assertion yang membuktikan efek server | PENDING |
| QA-5.7-02 | 5.7 | Konfirmasi manual | Siswa | Jawaban pending dan submit diizinkan | Buka konfirmasi, batalkan lalu konfirmasi setelah ACK | Tidak ada submit sebelum persetujuan dan jawaban terkonfirmasi | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-5.7-03 | 5.7 | Revisi, duplikasi dan browser lama | Siswa | Revisi usang dan grant dipindah | Kirim ulang melalui jalur UI yang sah dan periksa status konteks lama | Submit terminal idempoten, revisi usang dan grant lama ditolak | Playwright MCP + PHPUnit/Node atau audit read-only sesuai lapisan | Parsial | Snapshot UI atau keluaran/assertion yang membuktikan efek server | PENDING |
| QA-5.7-04 | 5.7 | Worker main/practice | Siswa/Worker QA | Attempt main dan practice due, termasuk offline/blocked | Jalankan worker QA dan periksa state | Attempt due difinalisasi, jawaban terkonfirmasi dan audit tetap ada | Playwright MCP + PHPUnit/Node atau audit read-only sesuai lapisan | Parsial | Snapshot UI atau keluaran/assertion yang membuktikan efek server | PENDING |
| QA-5.7-05 | 5.7 | Rollback dan worker berulang | Worker QA | Fixture gagal transaksi dan fixture due valid | Jalankan kasus transaksi dan eksekusi worker dua kali | Kegagalan atomik dan re-run tidak memberi efek ganda | Playwright MCP + PHPUnit/Node atau audit read-only sesuai lapisan | Parsial | Snapshot UI atau keluaran/assertion yang membuktikan efek server | PENDING |
| QA-5.7-06 | 5.7 | Urutan multi-ujian | Siswa | Sesi dengan beberapa ujian termasuk belum dimulai | Selesaikan pertama dan buka ujian berikutnya | Urutan dipatuhi dan tidak ada completion palsu | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-5.7-07 | 5.7 | ACK hilang dan recovery | Siswa/Admin/Pengawas | Submit dengan respons tertunda dan konteks baru | Ganggu jaringan lalu pulihkan dan cek status server | UI tidak mengklaim selesai sebelum konfirmasi dan tidak membuka ulang edit | Playwright MCP + PHPUnit/Node atau audit read-only sesuai lapisan | Parsial | Snapshot UI atau keluaran/assertion yang membuktikan efek server | PENDING |
| QA-5.7-08 | 5.7 | Fullscreen nyata | Siswa | Perangkat browser target | Jalankan alur submit dengan fullscreen aktif | Konfirmasi dan pengumpulan mengikuti kebijakan browser | Browser/perangkat nyata dan review manual | Parsial | Catatan observasi dan screenshot/video bila tersedia | PENDING |

## Batch 5.8 — Integrasi exam engine

Sumber cakupan batch. [TESTING_CHECKLIST.md](TESTING_CHECKLIST.md) dan [EXAM_ENGINE_ARCHITECTURE.md](EXAM_ENGINE_ARCHITECTURE.md).

**DOCUMENTATION GAP.** E01–E20 disebut, daftar yang memetakan masing-masing ID tidak ditemukan.

| ID | Batch | Fitur | Peran | Prasyarat | Langkah | Hasil yang diharapkan | Tool | Kelayakan automasi | Bukti | Status |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| QA-5.8-01 | 5.8 | Continuity attempt | Siswa | Latihan/main sudah dimulai pada attempt pinned | Ubah kelayakan fixture dan lanjutkan attempt yang sama | Attempt sah berlanjut menurut continuity, admission baru tetap divalidasi | Playwright MCP + PHPUnit/Node atau audit read-only sesuai lapisan | Parsial | Snapshot UI atau keluaran/assertion yang membuktikan efek server | PENDING |
| QA-5.8-02 | 5.8 | Riwayat dan snapshot | Siswa/Admin | Referensi soal historis yang pinned | Mulai main dari versi terbit lama setelah ada revisi baru | Snapshot memakai referensi lama yang sah | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-5.8-03 | 5.8 | Validasi finalizer | Worker QA | Fixture due valid, deadline hilang dan snapshot tidak konsisten | Jalankan finalizer QA untuk tiap fixture | Worker memfinalisasi data valid dan menolak struktur invalid | Playwright MCP + PHPUnit/Node atau audit read-only sesuai lapisan | Parsial | Snapshot UI atau keluaran/assertion yang membuktikan efek server | PENDING |
| QA-5.8-04 | 5.8 | Audit integritas read-only | Operator QA | Database uji dengan state valid, invalid dan due | Jalankan audit yang didokumentasikan dan catat ringkasan | Jumlah checked/invalid/due terlihat tanpa perubahan atau ekspor jawaban | Playwright MCP + PHPUnit/Node atau audit read-only sesuai lapisan | Parsial | Snapshot UI atau keluaran/assertion yang membuktikan efek server | PENDING |
| QA-5.8-05 | 5.8 | Browser dan jaringan | Siswa/Pengawas | Alur attempt lengkap dengan simulasi jaringan | Jalankan daftar–latihan–main–submit dan pulihkan gangguan | Urutan, jawaban terkonfirmasi dan kondisi terminal konsisten | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-5.8-06 | 5.8 | Concurrency dan beban 25–500 | Operator QA | Lingkungan beban khusus dan peserta sintetis | Jalankan skenario concurrency dan tahap 25–500 peserta | Konsistensi dinilai, ambang kapasitas disepakati sebelum eksekusi | Terminal dan tooling QA terisolasi | Parsial | Ringkasan metrik atau log QA yang sudah disaring | PENDING |
| QA-5.8-07 | 5.8 | Scheduler deployment | Operator QA | Scheduler/worker QA aktif | Amati putaran finalizer dan antrean due | Worker teramati dan backlog due dapat ditelusuri | Terminal dan tooling QA terisolasi | Parsial | Ringkasan metrik atau log QA yang sudah disaring | PENDING |
| QA-5.8-08 | 5.8 | Backup/restore dan retensi receipt | Operator QA | Snapshot dan kebijakan retensi QA | Pulihkan di lingkungan terisolasi dan verifikasi receipt | Invarian data dan kebijakan retensi terverifikasi | Terminal dan tooling QA terisolasi | Parsial | Ringkasan metrik atau log QA yang sudah disaring | PENDING |

## Batch 6.1 — Monitoring read-only

Sumber cakupan batch. [TESTING_CHECKLIST.md](TESTING_CHECKLIST.md) dan [MONITORING_SCORING_ARCHITECTURE.md](MONITORING_SCORING_ARCHITECTURE.md).

**DOCUMENTATION GAP.** M01–M25 disebut, daftar yang memetakan masing-masing ID tidak ditemukan.

| ID | Batch | Fitur | Peran | Prasyarat | Langkah | Hasil yang diharapkan | Tool | Kelayakan automasi | Bukti | Status |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| QA-6.1-01 | 6.1 | Scope akses dan rute | Admin/Pengawas/Siswa | Dua sekolah, pengawas assigned/unassigned dan roster | Buka monitoring, polling dan detail peserta sesuai peran | Hanya staf berwenang dan peserta dalam roster dapat diakses | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-6.1-02 | 6.1 | Hitungan seluruh roster | Admin/Pengawas | Roster lebih dari satu halaman | Bandingkan ringkasan dengan fixture di seluruh halaman | Ringkasan mencakup seluruh roster | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-6.1-03 | 6.1 | Status multi-ujian | Admin/Pengawas | Fixture progres campuran | Buka dashboard dan detail peserta | Status sesuai urutan, belum selesai, due dan terminal | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-6.1-04 | 6.1 | Due dan block historis | Admin/Pengawas | Attempt due dan attempt terminal pernah diblokir | Bandingkan status dan riwayat kedua fixture | Due terlihat terpisah dan block historis bukan block aktif | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-6.1-05 | 6.1 | Privasi polling | Admin/Pengawas | Roster sintetis dan polling aktif | Amati respons dan abaikan tab sementara | Metadata private/no-store, single-flight, polling berhenti saat hidden, tanpa jawaban atau token | Playwright MCP + PHPUnit/Node atau audit read-only sesuai lapisan | Parsial | Snapshot UI atau keluaran/assertion yang membuktikan efek server | PENDING |
| QA-6.1-06 | 6.1 | Read-only | Admin/Pengawas | Fixture dengan aktivitas/stempel server yang diketahui | Buka monitoring dan polling berulang | State ujian tidak berubah dari pembacaan | Playwright MCP + PHPUnit/Node atau audit read-only sesuai lapisan | Parsial | Snapshot UI atau keluaran/assertion yang membuktikan efek server | PENDING |
| QA-6.1-07 | 6.1 | Beban roster 500 | Operator QA | Lingkungan beban khusus dan 500 peserta sintetis | Uji halaman/refresh/polling sambil merekam kapasitas | Jumlah benar dan pengukuran dinilai terhadap ambang yang disepakati | Terminal dan tooling QA terisolasi | Parsial | Ringkasan metrik atau log QA yang sudah disaring | PENDING |

## Batch 6.2 — Koneksi dan tindakan pengawas

Sumber cakupan batch. [TESTING_CHECKLIST.md](TESTING_CHECKLIST.md), [MONITORING_SCORING_ARCHITECTURE.md](MONITORING_SCORING_ARCHITECTURE.md), [EXAM_ENGINE_ARCHITECTURE.md](EXAM_ENGINE_ARCHITECTURE.md) dan [DECISIONS.md](DECISIONS.md).

**DOCUMENTATION GAP.** M01–M25 disebut kembali tanpa daftar ID per kasus untuk batch ini.

| ID | Batch | Fitur | Peran | Prasyarat | Langkah | Hasil yang diharapkan | Tool | Kelayakan automasi | Bukti | Status |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| QA-6.2-01 | 6.2 | Heartbeat aktif dan stale | Siswa/Pengawas | Attempt aktif dan kondisi waktu terkontrol | Amati heartbeat 20 detik, hentikan koneksi dan cek stale setelah 75 detik | Status koneksi berubah tanpa penalti otomatis | Playwright MCP + PHPUnit/Node atau audit read-only sesuai lapisan | Parsial | Snapshot UI atau keluaran/assertion yang membuktikan efek server | PENDING |
| QA-6.2-02 | 6.2 | Reconnect dan binding lama | Siswa/Pengawas | Attempt pulih di browser baru | Bandingkan metadata setelah recovery dan koneksi pulih | Monitoring mengikuti binding aktif, browser lama tidak mengubah statusnya | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-6.2-03 | 6.2 | Block/unblock manual | Admin/Pengawas/Siswa | Attempt main aktif dan staf berwenang | Blok lalu buka blok melalui UI resmi | Aksi tercatat, blok manual tidak menaikkan hitungan pelanggaran dan jawaban terjaga | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-6.2-04 | 6.2 | Cakupan tindakan staf | Admin/Pengawas/Siswa | Staf assigned/unassigned dan sekolah berbeda | Buka tindakan untuk peserta di dalam dan di luar cakupan | Hanya Admin satu sekolah atau supervisor terjadwal yang dapat bertindak | Playwright MCP / Playwright Test | Tinggi | Snapshot atau screenshot status UI | PENDING |
| QA-6.2-05 | 6.2 | Perpanjangan waktu | Admin/Pengawas/Siswa | Attempt aktif eligible dan waktu sesi tersedia | Uji perpanjangan sah, batas per aksi, kumulatif dan jadwal berikutnya | Kebijakan 1–15 menit per aksi, total 30, serta alokasi ujian berikutnya dipatuhi | Playwright MCP + PHPUnit/Node atau audit read-only sesuai lapisan | Parsial | Snapshot UI atau keluaran/assertion yang membuktikan efek server | PENDING |
| QA-6.2-06 | 6.2 | Deadline dan finalizer | Admin/Pengawas/Worker QA | Fixture sebelum/sesudah deadline dan konfigurasi blocking | Perpanjang yang eligible, coba pada attempt expired, lalu jalankan finalizer QA | Deadline efektif dipakai, tidak ada resurrection, revisi jawaban dan mode submit tetap | Playwright MCP + PHPUnit/Node atau audit read-only sesuai lapisan | Parsial | Snapshot UI atau keluaran/assertion yang membuktikan efek server | PENDING |
| QA-6.2-07 | 6.2 | Metadata dan audit | Admin/Pengawas | Aksi yang sah pada peserta sintetis | Buka audit dan metadata monitoring setelah aksi | Audit mencatat tindakan berwenang, metadata bebas token dan isi jawaban | Playwright MCP + PHPUnit/Node atau audit read-only sesuai lapisan | Parsial | Snapshot UI atau keluaran/assertion yang membuktikan efek server | PENDING |

## Additional pending scenarios — Batch 6.4 and 6.5

| ID | Scenario | Status |
| --- | --- | --- |
| B64-QA-01 | Staff grading queue, filters, pagination, completion | PENDING |
| B64-QA-02 | Assignment revocation, cross-class/school, student and private media denial | PENDING |
| B64-QA-03 | Rich content, long answers, escaping, dark mode and accessibility | PENDING |
| B64-QA-04 | Multi-criterion rubric, blank answer, regrade reason and stale two-tab form | PENDING |
| B64-QA-05 | Session end policy, evaluation prerequisite, practice and historical exclusion | PENDING |
| B64-QA-06 | Actual concurrent grading, audit and client policy acceptance | PENDING |
| B65-QA-01 | Configure each regular weight mode through existing admin UI and verify synthetic calculations | PENDING |
| B65-QA-02 | Submit/auto-submit, evaluator, essay grading and score worker end-to-end | PENDING |
| B65-QA-03 | Regrade during scoring, two workers, same-second revisions and retry after failure | PENDING |
| B65-QA-04 | No score/ledger leakage to student, unauthorized staff or other school | PENDING |
| B65-QA-05 | Verify score freshness before future publication and audit history integrity | PENDING |
| B65-QA-06 | Load, scheduler throughput, recovery, retention and client scale/rounding acceptance | PENDING |

| ID | Scenario | Status |
|---|---|---|
| B66-QA-01 | Morning/afternoon/makeup exact version aggregation and new session invalidation | PENDING |
| B66-QA-02 | Absence, pending evaluation, manual grading and blocked/timeout cases | PENDING |
| B66-QA-03 | Different school/period/package/version and duplicate roster rejection | PENDING |
| B66-QA-04 | Regrade, simultaneous readers/writers, snapshot stability and no leakage | PENDING |
| B66-QA-05 | Cohort size limits, throughput, durable closure and client exclusion policy | PENDING |

| ID | Scenario | Status |
|---|---|---|
| B67-QA-01 | Compare cross-session item aggregates against independent reference calculations | PENDING |
| B67-QA-02 | Absence, blank, partial, zero, manual regrade and stale analysis | PENDING |
| B67-QA-03 | Small cohort, constant item/rest, negative correlation, no automatic item exclusion | PENDING |
| B67-QA-04 | Tenant scope, internal-only access, no sensitive output, concurrency and size limits | PENDING |

## Batch 6.11 — Score Recalculation & Result History
- Regular cohort recalculation, immutable publication revisions, latest-only student access, admin history.
- ERBS-v1 remains isolated; no production activation.
- SQLite: [actual]; MySQL: [actual]; JS: [actual]; build: [actual].
- Acceptance H01–H20: [actual evidence / pending].
- Manual browser QA, load, pagination, client policy approval: PENDING until verified.
- No production readiness claim.

## Phase 6 integration handoff

See [Phase 6 QA handoff](PHASE_6_QA_HANDOFF.md) for P6-01 through P6-24. All unexecuted cases PENDING. Preserve earlier backlog and actual results. Full QA deferred to MCP/Codex final verification.

## Batch 7.1 — Exam Result Reporting
- R71-01 through R71-18: PENDING; see REPORTING_ARCHITECTURE.md.
- Full SQLite/MySQL regression, JS, build, browser QA, concurrency and load: PENDING unless executed and recorded.

- Batch 7.4: execute R74-01–R74-18 in PHASE_6_QA_HANDOFF.md; verify print, security, concurrency and client card format. PENDING.

## Batch 7.7
- PENDING: R77-01–R77-18 in PHASE_6_QA_HANDOFF.md; consolidate and execute in Phase 8.

## Phase 7 final handoff
R78-01–R78-18 PENDING. See PHASE_6_QA_HANDOFF.md and PHASE_7_INTEGRATION.md. Phase 8 must reconcile all earlier handoffs, requirements, tests and actual evidence before execution.