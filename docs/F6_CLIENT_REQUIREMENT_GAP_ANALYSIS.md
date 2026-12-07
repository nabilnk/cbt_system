# F.6 — Client Requirement Gap Analysis — FINAL REVISION

**Tanggal:** 7 Desember 2026. **Baseline aplikasi:** ce93b33 (F.5); commit dokumentasi F.5 berikutnya dikonfirmasi pengguna, hash belum diperiksa. **Status:** finalisasi requirement; runtime QA PENDING; Phase 8 HOLD.

Dokumen ini menggantikan seluruh dokumen F.6 sebelumnya. Jawaban terbaru klien mengungguli asumsi lama, termasuk blocker referensi VN/IRT. F.5 tetap evidence historis, bukan ditulis ulang. Tidak ada perubahan kode pada F.6.

## 1. Sumber dan otoritas

- S1: jawaban klien yang diteruskan pengguna pada 7 Desember 2026, dicatat di bagian 2.
- S2: screenshot yang menyertai jawaban, menjelaskan skor sekitar 200–800 per tujuh subtes UTBK, koreksi tanpa minus, analisis respons setelah seluruh sesi, konversi skor. Ini ilustrasi dari sumber sekunder, bukan spesifikasi resmi UTBK; tujuh subtes bukan jumlah mapel wajib CBT.
- S3: dokumen F.6 sebelumnya, matriks R01–R32, dibuka kembali; requirement historis yang tidak bertentangan tetap dipertahankan. Asal blueprint/keputusan proyek dibedakan dari klien.
- S4: `docs/F5_FEATURE_AUDIT_REPORT.md`, laporan final 87 kelompok, bagian 2–3; dibuka kembali. Status runtime tidak berubah.
- S5: ZIP F5 ce93b33, `ExamConfigurationService.php`, `ScoringCohortService.php`, `docs/SCORING_METHOD_RESEARCH.md` dibuka kembali untuk kontrak scoring. Catatan approval formula lama disupersede oleh keputusan terbaru, tetapi guard teknis tetap berlaku.

Tidak ada transkrip primer lengkap selain jawaban terbaru yang diteruskan. Tidak ada verifikasi eksternal terhadap klaim screenshot. Tidak ada audit ulang seluruh repository atau test runtime.

## 2. Jawaban terbaru klien (verbatim dari pesan pengguna)

> IRT ndak ada referensi aplikasinya, soale kan cuma bisa diakses buat Try Out tok, gak bisa disewa apa dilihat SC ne
>
> IRT itu liquid banget sesuai pengerjaan. Model e yang menentukan sulit atau mudah by sistem bukan operator
>
> Yang penggabungan sesi intine terserah operator mau buat dalam satu sesi ada berapa ujian mapel yang berbeda
>
> Latihan wajib, kalau ada opsi non aktifkan ya monggo
>
> Emang selain pemeriksaan selain browser ada apa? Yang penting anak e gak bisa keluar full screen dan pelanggaran umum kalau cbt aja
>
> Laporan nilai boleh dilihat admin atau operator atau lainnya yang penting memang diberi akses dashboard admin
>
> Ndak ada format kartu ujian
>
> Biasane import soal pakai word, kalau mau dibuat pdf ya boleh misal memang dimungkinkan
>
> Mekanisme IRT: 1. Siswa mengerjakkan 2. Seluruh siswa selesai mengerjakkan 3. Koreksi benar dan salah by sistem 4. Sistem membobotkan soal berdasarkan jawaban benar dan salah. Jika satu soal banyak dijawab salah, maka bobot soal tinggi, jika banyak dijawab benar maka bobot soal rendah 5. Sistem melakukan skoring
>
> Hasil jawabane nanti kayak nilai UTBK

Interpretasi: kebutuhan bisnis sudah cukup untuk memulai desain. Jangan meminta referensi aplikasi, source code, formula, atau mengulang pertanyaan yang telah dijawab. Istilah IRT pada pesan klien menggambarkan perilaku yang diminta; bukan bukti spesifikasi model psikometrik tertentu.

## 3. Matriks traceability final

FULFILLED = implementasi tersedia secara statis, bukan PASS; PARTIAL = gap; NOT FULFILLED = belum operasional; NEEDS CONFIRMATION = keputusan bisnis belum tersedia; DEFERRED = scope lanjutan/opsional. Pertahankan ID R01–R32 dan mapping F.5. F.5 tetap 87 kelompok.

| ID  | Asal                       | Requirement                                                             | Status        | F5 mapping              | Evidence / gap                                                                                                                             |
|-----|----------------------------|-------------------------------------------------------------------------|---------------|-------------------------|--------------------------------------------------------------------------------------------------------------------------------------------|
| R01 | Klien                      | Satu sekolah awal                                                       | FULFILLED     | X03/A02                 | Scope sekolah tersedia; acceptance satu sekolah pending.                                                                                   |
| R02 | Klien                      | Multi-sekolah tahap berikut                                             | DEFERRED      | X03/X06                 | Arsitektur tenant tersedia; isolasi wajib diuji sekarang, rollout multi-sekolah kemudian.                                                  |
| R03 | Klien                      | Admin, Guru/pengawas, Siswa                                             | FULFILLED     | A08/G16/S01             | Portal dan role tersedia; parity middleware F5-03 tetap gap.                                                                               |
| R04 | Klien terbaru              | Kesulitan otomatis dari respons                                         | PARTIAL       | A28/A34                 | Statistik dan ERBS-v1 tersedia; belum terintegrasi resmi. F.7.5.                                                                           |
| R05 | Klien terbaru              | Bobot lebih tinggi untuk soal banyak salah                              | NOT FULFILLED | A28/F5-02               | Belum operasional resmi; developer merancang dan memvalidasi metode. F.7.5.                                                                |
| R06 | Klien + desain teknis      | Gabungan sesi relevan dalam periode sama                                | PARTIAL       | A29                     | Scope existing school/period/package/version; pertahankan untuk form identik. Lintas form perlu desain penyetaraan, bukan mencampur mapel. |
| R07 | Klien terbaru              | Koreksi dan skoring setelah seluruh peserta selesai                     | PARTIAL       | A26/A29/A30             | READY existing untuk reguler; alternatif perlu integrasi, termasuk koreksi manual.                                                         |
| R08 | Klien terbaru + screenshot | Skor menyerupai UTBK                                                    | PARTIAL       | A28/F5-02               | Skala sekitar 200–800 kandidat desain; transformasi dan validasi F.7.5. Tidak identik UTBK; tidak memaksa mean 50.                         |
| R09 | Klien                      | PG kategori                                                             | FULFILLED     | G04                     | Editor objektif tersedia menurut F5; render dan evaluasi wajib diuji.                                                                      |
| R10 | Klien                      | Partial credit fleksibel                                                | FULFILLED     | G05/G18                 | Kredit existing tersedia; mapping alternatif wajib diuji F.7.5.                                                                            |
| R11 | Blueprint                  | PG, multiple response, menjodohkan, short answer, essay selain kategori | FULFILLED     | G04/G06/G07/S08         | Enam tipe tercatat dalam inventaris; acceptance pending.                                                                                   |
| R12 | Klien                      | Aturan waktu per ujian                                                  | FULFILLED     | A16/S09/S15             | ExamConfigurationService duration, flexible/minimum/blocking; uji server.                                                                  |
| R13 | Klien                      | Aturan perpindahan per ujian                                            | FULFILLED     | A16/S10                 | free/sequential pada konfigurasi; uji enforcement.                                                                                         |
| R14 | Klien                      | Toleransi pelanggaran dapat diatur                                      | FULFILLED     | A17/S13                 | Konfigurasi 0–20; uji batas dan dedup.                                                                                                     |
| R15 | Klien terbaru              | Fullscreen dan pelanggaran umum CBT                                     | FULFILLED     | S13                     | Konfigurasi fullscreen tersedia; deteksi dan tindakan perlu browser QA. Browser tidak bisa menjamin pencegahan keluar.                     |
| R16 | Klien terbaru              | Komputer/laptop dengan pemeriksaan browser                              | FULFILLED     | S04/F5-05               | Pemeriksaan browser tersedia dan diterima sebagai pendekatan; efektivitas dan kompatibilitas pending, bukan jaminan perangkat fisik.       |
| R17 | Klien terbaru              | Operator bebas mengatur jumlah ujian/mapel dalam sesi                   | FULFILLED     | A18/S06                 | Session exams berurutan; uji variasi jumlah dan mapel.                                                                                     |
| R18 | Klien                      | Ujian berurutan tanpa kembali                                           | FULFILLED     | S06/S16                 | Alur sesi tersedia menurut F5; uji direct URL dan replay.                                                                                  |
| R19 | Klien terbaru              | Latihan aktif default, opsi nonaktif boleh                              | PARTIAL       | S07                     | Periksa default, konfigurasi dan enforcement tiap ujian pada F.7.4.                                                                        |
| R20 | Klien                      | Import soal Excel                                                       | FULFILLED     | G13                     | Implementasi import terinventarisasi; preview/commit/rollback pending.                                                                     |
| R21 | Klien terbaru              | Import Word diprioritaskan                                              | FULFILLED     | G14                     | DOCX dan media tersedia secara statis; uji format, preview, commit, rollback.                                                              |
| R22 | Klien terbaru              | Import PDF opsional bila memungkinkan                                   | DEFERRED      | X14/F5-07               | Bukan blocker rilis awal; evaluasi feasibility tanpa mengorbankan Word.                                                                    |
| R23 | Blueprint                  | Import siswa Excel dan master data                                      | FULFILLED     | A04–A11                 | Modul tersedia; uji enrollment, kuota, rollback.                                                                                           |
| R24 | Blueprint                  | Autosave, recovery, timer, submit                                       | FULFILLED     | S09–S16                 | F5 membaca assertion terpilih; concurrency/browser pending.                                                                                |
| R25 | Blueprint                  | Monitoring, koreksi, laporan, Excel                                     | FULFILLED     | A23–A26/A33–A36/G16–G18 | Modul tersedia; middleware dan acceptance tetap pending.                                                                                   |
| R26 | Keputusan proyek           | Dua pilihan penilaian                                                   | PARTIAL       | A27/A28                 | Reguler tersedia; alternatif belum resmi. Guard dipertahankan sampai validasi teknis.                                                      |
| R27 | Keputusan proyek           | Hasil resmi siswa melalui portal                                        | PARTIAL       | S17/F5-01               | Service tersedia, discovery belum terhubung.                                                                                               |
| R28 | Keputusan proyek           | Kartu per periode, siswa cetak sendiri, admin bulk/kelas                | PARTIAL       | A22/S03/F5-04           | Kartu periode ada; filter kelas dan kapasitas daftar belum selesai.                                                                        |
| R29 | Klien terbaru              | Laporan untuk pengguna yang diberi akses dashboard Admin                | PARTIAL       | G19                     | Admin-only existing; verifikasi operator yang diberi hak Admin. Tidak memberi semua Guru akses, tidak menambah role tanpa kebutuhan nyata. |
| R30 | Klien terbaru + desain     | Format kartu bebas dirancang                                            | FULFILLED     | A22                     | Kartu periode tersedia; tidak ada format wajib. Gap fungsional tetap R28; jangan mengarang nomor atau jam mapel.                           |
| R31 | Keputusan proyek           | UI profesional tanpa istilah internal                                   | FULFILLED     | X09                     | F3/F4 refinement dilaporkan selesai; audit browser semua halaman pending.                                                                  |
| R32 | Blueprint                  | Isolasi, role, privasi                                                  | PARTIAL       | X02/X03/X11/F5-03       | Service guard ada; middleware parity dan fresh actor perlu perbaikan.                                                                      |

Ringkasan: FULFILLED: 19, PARTIAL: 10, NOT FULFILLED: 1, NEEDS CONFIRMATION: 0, DEFERRED: 2. Tidak ada pertanyaan bisnis lama yang masih menjadi gate. Keputusan desain teknis bukan NEEDS CONFIRMATION klien.

## 4. Kontrak penilaian F.7.5

### 4.1 Requirement wajib

- Pertahankan `regular` dan `response_based`; jangan ubah skala reguler atau histori resmi.
- Respons utama dikoreksi dahulu; kredit parsial existing dipertahankan; salah/kosong nol, tanpa penalti minus untuk metode alternatif. Uraian menunggu koreksi manual.
- Setelah seluruh sesi relevan ditutup dan cohort READY, hitung tingkat kesulitan dari respons, bukan input operator. Soal lebih banyak salah mendapat bobot lebih tinggi; pola jawaban berbeda dengan jumlah benar sama dapat menghasilkan skor berbeda.
- Skor alternatif menyerupai UTBK. Rentang 200–800 adalah kandidat teknis berdasarkan screenshot, bukan angka wajib resmi. Jangan memaksa rata-rata 50, mengklaim identik UTBK atau menyebut pembobotan empiris sebagai IRT formal.
- Hasil resmi melalui publikasi, revision history, report/export dan portal siswa existing; tidak fallback diam-diam ke reguler.

### 4.2 Cohort dan sesi

Klien mengonfirmasi kebebasan operator menyusun jumlah ujian/mapel, bukan aturan equating lintas form. Keputusan teknis awal: gunakan scope existing school/period/package/version untuk menggabungkan semua sesi dengan form identik. Jangan gabungkan mata pelajaran berbeda. Versi/form berbeda tidak otomatis setara; desain equating dengan anchor/calibration bila diperlukan, atau laporkan terpisah tanpa klaim komparabilitas. Sesi susulan yang mengubah cohort harus menandai hasil stale dan menghasilkan revisi resmi, bukan menimpa histori. Gunakan satu manifest/fingerprint READY; jangan gabungkan snapshot independen. Absen dan latihan bukan respons nol; blank pada attempt sah nol. Pertahankan aturan eligibility existing, audit diskualifikasi/retake sebelum perubahan.

### 4.3 Kandidat desain (belum keputusan formula produksi)

Untuk kredit c_ij dalam \[0,1\], N peserta eligible, K soal, p_j = sum_i(c_ij)/N; d_j = 1-p_j; w_j = 1+alpha*d_j, alpha \> 0. Skor kandidat S_i = 200 + 600*sum_j(w_j\*c_ij)/sum_j(w_j). Alpha=1 untuk ilustrasi, bukan parameter final. Bobot otomatis dan terbatas, kredit monoton untuk bobot cohort tetap, semua nol=200 dan semua penuh=800. Perubahan respons dapat mengubah bobot seluruh cohort; jangan menjanjikan monoton lintas cohort. Ini metode empiris, bukan IRT formal. Evaluasi ERBS-v1 existing dan alternatif IRT statistik (misalnya 2PL untuk dikotomi, PCM/GPCM untuk kategori ordinal) terhadap kebutuhan bobot eksplisit, ukuran sampel, identifiability, konvergensi, fit dan dukungan kredit fleksibel. Jangan memaksakan model statistik yang tidak memenuhi kontrak bisnis atau mengklaim equivalence UTBK. Dokumentasikan keputusan teknis, versi algoritma, parameter, pembulatan dan keterbatasan. Bila memakai metode empiris, label UI profesional “Penilaian Berbasis Respons”.

Contoh golden vector kandidat: p=\[0.9,0.7,0.5,0.3,0.1\], w=\[1.1,1.3,1.5,1.7,1.9\], total=7.5. Tiga benar pada soal 1–3 menghasilkan 512; soal 2–4 menghasilkan 560; soal 3–5 menghasilkan 608. Bobot berasal dari cohort ilustratif, bukan tiga peserta ini saja. Uji end-to-end dengan matriks nyata sintetis yang menghasilkan proporsi tersebut. Jangan menganggap contoh sebagai formula final.

### 4.4 Gate teknis, bukan blocker eksternal

F.7.5 READY FOR DESIGN. Guard produksi tetap menolak hasil alternatif sampai implementasi tervalidasi. Tetapkan expected vectors independen, determinisme, presisi/overflow, batas cohort, kasus N kecil, semua benar/salah, item konstan, korelasi negatif, blank, kredit parsial, essay pending, duplikat, invalid credit, nonfinite, sesi tambahan, revisi dan kegagalan transaksi. Tetapkan kebijakan review kualitas; jangan otomatis menghapus soal atau memberi nilai nol ketika gagal. Simpan fingerprint, versi metode, parameter, hasil dan audit trail. Uji regular regression, tenant isolation, idempotency, stale, publish/recalculate/history/report/export/student. Validasi teknis developer adalah gate; tidak menunggu klien menyediakan formula. Acceptance produk tetap melalui UAT, bukan permintaan formula ulang.

## 5. Keputusan fitur lain

- Latihan: aktif default setiap ujian; admin boleh nonaktifkan eksplisit. Audit konfigurasi dan skip, jangan menambah migration tanpa source review.
- Browser: desktop/laptop check, fullscreen request melalui gesture, deteksi fullscreen exit, visibility/tab switch sesuai aturan existing, dedup event, toleransi dan tindakan server. Browser tidak dapat menjamin mencegah keluar fullscreen atau mendeteksi semua kecurangan. Tidak menambah kiosk/native agent sebagai requirement.
- Laporan: hak akses dashboard Admin adalah syarat bisnis. Pertahankan role dan middleware existing; operator yang memang memiliki hak Admin boleh mengakses. Jangan otomatis membuka Guru atau menciptakan role operator baru. Jika kebutuhan delegasi granular muncul, desain terpisah dengan least privilege.
- Kartu: satu per periode, semua jadwal relevan, siswa sendiri, admin individual/kelas/bulk; daftar paginated terpisah dari limit print. Format profesional bebas; jangan mengarang nomor, tanda tangan atau jam mapel. Satukan discovery legacy.
- Import: Word prioritas, Excel tetap; PDF opsional/deferred, bukan blocker. Uji DOCX gambar, tabel, rumus, preview, validasi dan rollback.

## 6. Backlog dan urutan F.7

| Batch                                            | F5       | Scope                                                              | Gate                                                     |
|--------------------------------------------------|----------|--------------------------------------------------------------------|----------------------------------------------------------|
| F.7.1 Authorization & Middleware Hardening       | F5-03    | Middleware parity, fresh actor, tenant, no-store; hak bisnis tetap | Source checkpoint dan regression cases                   |
| F.7.2 Student Result Integration                 | F5-01    | Discovery hasil sendiri, latest, show_result, deny sebelum publish | F.7.1                                                    |
| F.7.3 Participant Card Finalization              | F5-04    | Filter kelas, pagination, bulk, format, legacy flow                | Source checkpoint                                        |
| F.7.4 Exam Rules & Device Refinement             | F5-05    | Default latihan, opsi nonaktif, fullscreen, pelanggaran browser    | Requirement terkonfirmasi                                |
| F.7.5 Response-Based Scoring Engine Finalization | F5-02    | Desain, validasi, integrasi metode resmi                           | Gate teknis bagian 4; tidak blocked oleh referensi klien |
| F.7.6 Final Feature & UI Integration             | F5-01–05 | Integrasi, Word priority, UI konsisten, tanpa istilah internal     | Sub-batch sebelumnya                                     |
| F.8 / Phase 8                                    | F5-06    | Konsolidasi QA, E2E, dokumentasi                                   | Semua 87 kelompok dipetakan                              |
| Phase 8                                          | F5-08    | Ukur skala catalog/report, locking                                 | Evidence runtime                                         |
| Deferred                                         | F5-07    | PDF opsional                                                       | Feasibility, bukan gate rilis awal                       |

## 7. Acceptance dan QA handoff

Pertahankan 87 ID F.5. Gunakan dua sekolah sintetis, tiga role, dua sesi satu periode, beberapa mapel dalam sesi, enam tipe soal. Uji admin setup, guru bank soal/import, admin paket/sesi/kartu, siswa latihan/ujian, pengawasan/recovery, koreksi, kedua metode scoring, publikasi/revisi, laporan/export, hasil siswa. Tambahkan skenario negatif role/tenant, no-write denial, browser exit, latihan default/nonaktif, cohort lintas sesi, golden vectors dan batas skala. Catat commit, fixture, expected/actual, command, exit code, log/screenshot dan issue. Tidak menjalankan destructive test pada data produksi. Semua runtime PENDING; Phase 8 HOLD sampai F.7/F.8 selesai. Tidak ada klaim PASS.

## 8. Penyimpanan dan Git

Unduh dokumen ini dan **timpa** `C:\laragon\www\cbt-system\docs\F6_CLIENT_REQUIREMENT_GAP_ANALYSIS.md` (jangan membuat duplikat FINAL di repo). Simpan F.5 sebagai evidence historis; jangan mengubah status audit lama. Jalankan PowerShell dari root repo:

``` powershell
git status
Get-Item docs/F6_CLIENT_REQUIREMENT_GAP_ANALYSIS.md
git diff -- docs/F6_CLIENT_REQUIREMENT_GAP_ANALYSIS.md
git add docs/F6_CLIENT_REQUIREMENT_GAP_ANALYSIS.md
git diff --cached --stat
git diff --cached --check
```

Pastikan hanya dokumen F.6 yang di-stage dan tidak ada error. Lanjut:

``` powershell
git commit -m "Finalize client requirements and response-based scoring design gates"
git push origin main
git status
git log -3 --oneline
```

Target working tree clean dan branch up to date. Jika berbeda, tahan checkpoint, jangan reset atau restore perubahan lain.

## 9. Acceptance checklist dan handoff

- [ ] Jawaban terbaru dan matriks disetujui sebagai baseline.
- [ ] Blocker referensi/formula eksternal dihapus; guard teknis dipertahankan.
- [ ] Urutan F.7 disetujui; PDF opsional.
- [ ] Dokumen lama ditimpa pada path yang sama.
- [ ] Diff dan staging diperiksa.
- [ ] Commit/push berhasil dan working tree clean.

Lanjut F.7.1: gunakan ZIP F.5 sebagai baseline, verifikasi source terbaru sebelum patch, selesaikan F5-03, middleware parity, fresh actor, tenant isolation, private no-cache. Jangan mengubah hak bisnis atau algoritma pada F.7.1. Buat panduan satu Markdown dengan file lengkap atau patch eksplisit dan checklist. Runtime QA tetap PENDING.
