# Batch 9.29.3 — Impor Bank Soal dan UX-001

## Audit dan desain

HEAD lokal awal `b1b1c4e` berisi handoff hosting setelah baseline deployment yang diketahui, `c2dbdaa`. Working tree awal bersih. Rute Admin dan Guru di `routes/web.php` menuju `QuestionImportController`. Model dan data impor tersimpan melalui `QuestionImportService`, `QuestionBankService`, layanan soal objektif, layanan soal tertulis, dan layanan format serta media. Tipe berasal dari `QuestionType` dan metode yang sah berasal dari `QuestionCreditMethod::forType()`.

Format lama memakai satu lembar atau satu tabel dengan tiga kolom `question / field / value`. Format baru Excel dikenali dari lembar Bank Soal dan Rincian dengan header tetap. Format Word dikenali dari paragraf pembuka naskah, sedangkan format lama memakai tabel. Parser membaca OOXML dengan ZIP dan DOM secara terbatas. Formula sel pada lembar data, relasi eksternal, macro, objek dan arsip di luar batas ditolak. Lembar contoh, petunjuk dan daftar pilihan Excel tidak menjadi sumber soal. Keduanya menghasilkan baris yang masuk ke compiler dan validasi yang sama dengan format lama.

Alur pratinjau menyimpan token sementara selama 15 menit untuk pratinjau valid. Simpan mengikat token pada aktor, sesi browser dan sekolah, memeriksa lagi akses mata pelajaran, memakai transaksi dan membersihkan file media jika commit gagal. Riwayat commit melindungi terhadap replay. Pemilihan impor dilakukan per mata pelajaran. Penugasan guru menjadi dasar cakupan, sesuai form lama.

## Cara pakai Excel

1. Unduh Excel dari halaman **Import Bank Soal**. Isi **Bank Soal** dengan satu baris per soal. Isi No unik, Jenis Soal, dan Soal. Judul opsional akan tampil sebagai “Soal 1”, dan seterusnya.
2. Gunakan kolom A–J berurutan untuk pilihan. Isi satu huruf kunci untuk Pilihan Ganda dan pisahkan beberapa huruf dengan koma untuk Pilihan Ganda Kompleks. Untuk Isian Singkat, Kunci boleh diisi satu jawaban bernilai penuh.
3. Untuk jenis dengan rincian, masukkan No yang sama di lembar **Rincian**. Pertahankan No ketika menyortir Bank Soal. Urutan baris Pilihan Pasangan per soal menentukan nomor pasangannya. Jika urutan pilihan pasangan berubah, sesuaikan nomor pada Pasangan Benar.
4. Baca lembar **Contoh** dan **Contoh Rincian** untuk melihat format pengisian. Bank Soal dan Rincian di file unduhan siap diisi dari kosong.
5. Sisipkan PNG atau JPEG di atas sel dengan sudut kiri atas masuk ke kolom C pada baris soal. Setelah menggeser atau menyortir data, periksa kembali posisi jangkar. Unggah, periksa hasil dan simpan sebagai draft.

## Cara pakai Word

Pertahankan baris **Naskah Bank Soal CBT**. Ketik nomor soal dan titik di depan teksnya, lalu ketik **Jenis Soal** pada paragraf berikutnya. Gunakan nomor yang diketik manual. Matikan penomoran otomatis jika Word mengubahnya menjadi daftar. Gunakan A. hingga J. dan Kunci sesuai kebutuhan. Setiap label rincian di bawah menempati paragraf tersendiri, dengan tanda titik dua di antara label dan isi. Untuk menambah paragraf teks, gunakan **Lanjutan Soal**. Tempatkan gambar **In Line with Text** pada paragraf soal atau Lanjutan Soal. Word kosong hanya memuat pembuka. Word contoh memiliki penanda yang harus dihapus dan isinya harus diganti sebelum diunggah.

## Enam contoh

Kolom pada tabel berikut memakai label pengisian yang sama untuk dua format. Di Excel, tulis rincian sebagai baris terpisah di lembar Rincian dengan No terkait. Di Word, tulis langsung di blok soal.

| No | Jenis soal | Soal | Pilihan, kunci atau rincian |
| --- | --- | --- | --- |
| 1 | Pilihan Ganda | Jika 2x = 10, nilai x adalah… | A. 5, B. 4, C. 6 dan Kunci A |
| 2 | Pilihan Ganda Kompleks | Pilih semua bilangan prima. | A. 2, B. 3, C. 4 dan Kunci A,B dengan Penilaian Proporsional |
| 3 | Pilihan Ganda Kategori | Tentukan benar atau salah. | Pilihan Pasangan Benar dan Salah. Pasangan Benar `1 \| 2 + 2 = 4` dan `2 \| 5 + 1 = 7`. Penilaian Kredit Setengah |
| 4 | Menjodohkan | Pasangkan perangkat dengan fungsinya. | Pilihan Pasangan Input teks dan Menampilkan gambar. Pasangan Benar `1 \| Keyboard` dan `2 \| Monitor` |
| 5 | Isian Singkat | Tuliskan sinonim kata cermat. | Kunci teliti. Alternatif Jawaban `100 \| saksama` dan `50 \| hati-hati`. Bedakan Huruf Besar Kecil dapat diisi Ya atau Tidak |
| 6 | Uraian | Jelaskan perbedaan fakta dan opini. | Pedoman Koreksi memuat permintaan contoh. Rubrik `30 \| Ketepatan konsep` dan `20 \| Contoh yang sesuai` |

Untuk bacaan bersama, tulis Kode Bacaan seperti `BACAAN1`, Judul Bacaan dan Bacaan pada soal pertama yang menggunakan bacaan. Soal berikutnya cukup merujuk Kode Bacaan yang sama. Gunakan Kompetensi bila perlu. Metode bawaan untuk soal objektif adalah Benar Penuh. Pilihan Ganda Kompleks, Pilihan Ganda Kategori dan Menjodohkan juga mendukung Proporsional dan Kredit Setengah.

## Kompatibilitas dan batas

- Unggah maksimal 5 MB, 25 soal, 40 entri compiler per soal dan paling banyak 10 gambar dengan total 2 MB. Pembatasan arsip dan dimensi gambar mengikuti parser serta layanan media yang ada.
- Template guru mendukung gambar di teks soal. Untuk gambar pada pilihan, pasangan dan stimulus, gunakan template lanjutan yang mengikuti penempatan XLSX (sel C pada baris bidang terkait) dan DOCX (In Line with Text pada kolom value). Pratinjau memberi jumlah gambar. Gambar bisa diperiksa pada Format & Media setelah menyimpan draft.
- Word memakai paragraf dengan label tetap. Konversi otomatis naskah bebas, penomoran otomatis di template baru, tabel campuran, perubahan terlacak, dan rumus native Word berada di luar format yang diterima. Format lanjutan tetap menerima tabel lama.
- Format teks kaya tetap memakai kemampuan editor lama. Pemformatan visual Office biasa seperti bold run Excel/Word tidak diubah menjadi format editor.

## UX-001 — Pemilihan kelas sesi ujian

Form create/edit melalui `ExamSessionController` mengambil versi paket dari `ExamSessionService::choices()`. Relasi `ExamVersion::targetClasses()` membaca `exam_version_classes`. Daftar pilihan awal tetap terbatas pada kelas aktif tahun ajaran periode di sekolah yang sama. Alpine menghitung irisan target berdasarkan versi yang dipilih, menyisakan pilihan kelas yang masih sah setelah paket berubah, menampilkan pemberitahuan ketika kelas dilepas, dan menahan simpan jika irisan atau pilihan kelas kosong. Pilih Semua Kelas yang Sesuai perlu diklik. Referensi versi lama harus dipilih ulang sebelum simpan. Validasi penyimpanan, scope, revisi, snapshot peserta dan versi paket, serta pemeriksaan konflik jadwal tetap berada di layanan yang sama.

## File dan aset

- Impor: `app/Http/Controllers/QuestionImportController.php`, `app/Services/Questions/QuestionImport{Compiler,Document,Service,Template}.php`, `app/Services/Questions/TeacherQuestionImport.php`, dan `resources/views/question-bank/import/{index,preview}.blade.php`.
- UX-001: `app/Services/Exams/ExamSessionService.php`, `resources/views/admin/exam-sessions/form.blade.php`, `resources/js/app.js`, dan `resources/js/components/exam-session-form.js`.
- Tes: `tests/Feature/{QuestionImportTest,ExamSessionTest}.php` dan `tests/JavaScript/exam-session-form.test.js`.
- Generator memakai PhpSpreadsheet 5.12.0 yang sudah terpasang. DOCX menggunakan ZIP/XML bawaan. Tidak ada PHPWord, perubahan dependency/lockfile atau migrasi baru. Build Vite perlu diterbitkan bersama Blade dan source PHP yang sesuai.

## Hasil dan bukti QA

Lingkungan Windows, PHP 8.2.12, SQLite `:memory:`. Preflight mengecek `APP_ENV=testing`, konfigurasi tanpa cache, URL DB kosong, driver SQLite dan `PRAGMA database_list` tanpa file. Guard `Tests\TestCase` tetap aktif.

| Jenis | Perintah atau lingkungan | Hasil |
| --- | --- | --- |
| Automasi PHP pertama | `php artisan test --compact --filter=QuestionImportTest` | Exit 1, 28 lulus, 1 gagal, 381 assertion. Pemeriksaan permission POSIX pada disk palsu Windows mengembalikan public. Tes diperbaiki untuk memverifikasi batas akses HTTP dan lokasi file. |
| Automasi PHP terarah | `php artisan test --compact --filter='QuestionImportTest\|ExamSessionTest'` | Exit 0, 58 tes dan 588 assertion. Putaran antara sempat gagal saat tes menggunakan kolom ID media yang keliru. Rute media diuji ulang dengan ID soal asal dan pemeriksaan lintas sekolah. |
| Verifikasi form setelah perapian pesan | `php artisan test --compact --filter='test_session_form_has_version_specific_targets_and_keeps_valid_edit_class\|test_admin_routes_empty_index_and_create_form'` | Exit 0, 2 tes dan 17 assertion. |
| Regresi PHP | `php artisan test --compact` | Exit 0, 859 tes dan 7.472 assertion, 146,09 detik. Form create/edit juga diuji secara terarah setelah perapian penanganan input lama. |
| Automasi JS | `node --test` dengan seluruh file di `tests/JavaScript` | Exit 0, 32 tes lulus. Mencakup satu paket, beberapa paket dengan target identik atau berbeda, irisan kosong, perubahan paket, Pilih Semua, edit, dan input setelah error. |
| Build | `npm.cmd run build` | Vite 7.3.8, exit 0, 73 modul. Entry JS `app-BdpoVGy-.js`. |
| Browser | Playwright MCP, `http://127.0.0.1:8018` | PASS. Server memakai working tree kandidat, SQLite khusus browser dan data sintetis. Excel, Word dan Excel lama masing-masing menambah 6 draft. Unduhan, penolakan template kosong, tampilan draft, dan UX-001 create/edit lulus. |
| MySQL | MySQL 8.0.30, loopback port 33397, direktori sementara, skema `db_cbt_system_testing` | PASS. Preflight mencocokkan direktori instance, skema, port, dan grant terbatas. `php artisan test -c phpunit.mysql.xml --compact --filter='QuestionImportTest\|ExamSessionTest'` lulus 58 tes, 588 assertion, exit 0. |
| Office desktop | Excel dan Word 16.0 melalui COM, mode baca saja | PASS untuk pembukaan empat file dan pemeriksaan struktur. Excel mengonfirmasi tipe validasi list, dan salinan yang disimpan oleh Excel lolos pratinjau enam tipe. Verifikasi tambahan simpan ulang di Word belum selesai karena otomasi Save As tidak menghasilkan file. |
| Manual | Pemeriksaan visual interaktif, mobile dan dark mode | NOT RUN pada verifikasi ini. |

Bukti terminal lokal berada di `storage/logs/batch-9-29-3-*.log`. Fixture tes sintetis.

Verifikasi lanjutan mencakup temuan pesan validasi ganda di halaman impor dan form sesi. Halaman impor memakai pesan dari layout. Form sesi mengelola pesan per bidang dan ringkasannya sendiri. Dua file pendukung adalah `resources/views/layouts/staff.blade.php` dan `resources/views/components/ui/flash.blade.php`. Unit QA juga sempat terkena batas request HTTP 429 saat menguji format lama. Ulang uji selesai dengan simpan enam draft. Peringatan KaTeX pada preview berasal dari notifikasi startup upload PHP lokal yang mendahului doctype. Setelah menetapkan direktori upload sementara QA, preview kembali ke mode standar tanpa pesan konsol atau kegagalan jaringan. Bukti verifikasi lanjutan ada di `storage/logs/cbt-import-qa/`, yang dikecualikan oleh Git.

Empat file desktop tersedia di `Desktop/CBT_IMPORT_QA`. Contoh Excel mengisi Bank Soal dan Rincian dengan enam soal sintetis melalui generator yang sama. Contoh Word adalah contoh resmi unduhan dengan penanda yang perlu dihapus sebelum mengunggah dokumen yang sudah diisi.

## Checklist deployment dan rollback

- [ ] Setelah review kode dan smoke QA, cocokkan revisi deployment aktual dengan kandidat rilis dan simpan versi aplikasi serta build aset sebelumnya.
- [ ] Buat backup database dan penyimpanan media privat yang konsisten. Catat lokasi backup dan verifikasi pemulihan di lingkungan terisolasi.
- [ ] Siapkan source PHP, Blade dan manifest/bundle Vite dari kandidat yang sama. Periksa kompatibilitas ekstensi PHP ZIP, DOM, mbstring dan GD.
- [ ] Terapkan melalui prosedur rilis yang ada tanpa refresh, seeding atau migrasi batch ini. Pertahankan konfigurasi lingkungan dan storage persisten. Segarkan cache aplikasi sesuai prosedur hosting yang berlaku.
- [ ] Verifikasi akses Guru per mata pelajaran, unduhan dan pratinjau, satu proses simpan data sintetis di QA, akses gambar, serta irisan kelas sesi sebelum membuka rilis.
- [ ] Jika rollback diperlukan, aktifkan kembali rilis dan aset sebelumnya lalu segarkan cache. Soal yang sudah disimpan memakai kontrak data yang sama. Biarkan data dan media tetap tersedia. Gunakan pemulihan backup hanya jika terjadi kerusakan data yang terkonfirmasi dan setelah menilai perubahan sejak backup.

**GO untuk deployment.** Tes terarah MySQL, smoke browser kandidat, pembukaan dokumen desktop, dan build lulus. Pelaksanaan rilis mengikuti backup dan checklist di atas.
