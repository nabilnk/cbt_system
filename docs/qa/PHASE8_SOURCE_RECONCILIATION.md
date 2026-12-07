# Rekonsiliasi sumber QA Phase 8.1

Baseline checkout QA `main` pada `e0e0e5b`. Working tree awal memuat perubahan lokal di `tests/TestCase.php` dan konfigurasi MySQL QA lokal yang diabaikan Git. Status rilis **HOLD**. [Matriks kasus](PHASE8_CASE_MATRIX.csv) · [Kesiapan lingkungan](PHASE8_ENVIRONMENT_READINESS.md)

## Cakupan dan identitas

| Sumber | Cakupan | Baris CSV |
| --- | --- | ---: |
| Matriks final F.5 | A01–A37, G01–G19, S01–S17, X01–X14 | 87 |
| Tabel tambahan F.5 | Dua occurrence tabel per kelompok | 174 |
| Heading bukti F.5 | Seluruh heading, termasuk A01 pada baris 359 yang melekat pada paragraf dengan escape Markdown | 87 |
| Crosswalk F.8 | 86 occurrence. A01 dipetakan ke E18 untuk agregat dasbor, dengan pemeriksaan scope di E21 | 86 |
| F.6 final dan indeks F.8 | R01–R32, dua occurrence per ID. Pemetaan rentang F.5 diperluas saat menentukan perjalanan | 64 |
| Rencana perjalanan F.8 | E01–E25 | 25 |
| Inventaris F.8 | Seluruh 496 occurrence dengan path, baris dan konteks sumber yang cocok | 496 |
| Backlog F.5 dalam rencana F.8 | F5-01–F5-08 | 8 |
| Rujukan silang | E01–E20 historis di backlog dan checklist, serta dua sumber oracle untuk E16 dan F75-02 | 44 |
| **Total** | **595 ID kasus, 1.071 occurrence** | **1.071** |

Satu baris tetap merekam satu occurrence. Audit sebelumnya menggunakan ID kasus logis yang sama di beberapa lokasi. ID tersebut menjadi `canonical_case_id` dan `variant` tetap menyimpan kunci lokasi unik. `source_id` memuat ID utama dan seluruh rujukan sumber eksplisit dalam urutan asal, dengan duplikasi dalam sel dihapus. `source_context` menyimpan utuh isi kolom `expected` lama untuk pelacakan. `acceptance_basis` menunjuk dasar `expected_result`, termasuk matriks final F.5, acceptance handoff, backlog terstruktur, dan rencana perjalanan F.8. `journey_ids` mempertahankan pemetaan satu-ke-banyak. Bukti eksekusi harus mengidentifikasi setiap varian dan pemeriksaan perjalanan yang dicakup.

Kasus dari tabel backlog membawa peran, fixture, langkah dan expected yang tertulis. Rencana E01 sampai E25 menyediakan ringkasan aksi, expected, dan sebagian prasyarat. Ringkasan yang ada masih memerlukan langkah rinci saat sumber hanya memberikan skenario. Judul F.6 membawa requirement bisnis. Status dan gap implementasi historis F.6 tetap menjadi konteks sumber.


Rujukan E01–E20 pada dokumen lama tidak memuat definisi individual. Definisi perjalanan berasal dari rencana F.8, dan rujukan lama dipertahankan untuk menunjukkan gap tersebut. [Backlog](../QA_BACKLOG.md#L316) · [Checklist](../TESTING_CHECKLIST.md#L494) · [Rencana F.8](F8_E2E_PLAN.md)

## Validasi statis recovery 8.1

| Ukuran | Sebelum | Sesudah |
| --- | ---: | ---: |
| Mapping rows | 1.071 | 1.071 |
| ID kasus unik menurut skema wajib | 0 | 595 |
| Kolom wajib dalam urutan yang diminta | Skema tidak sesuai | 17 |
| Mapping tidak lengkap menurut pemeriksaan struktural | 1.071 | 0 |
| PENDING | 1.068 | 1.068 |
| BLOCKED | 3 | 3 |
| PASS aktual | 0 | 0 |

Pemeriksaan melalui Python `csv.DictReader` di checkout QA `e0e0e5b` membandingkan 1.071 baris satu per satu dengan masukan, termasuk lokasi, ID, varian, status historis dan status saat ini. Seluruh locator menunjuk baris dokumen aktual. Coverage terverifikasi untuk 87 kelompok F.5, 32 requirement F.6, E01 sampai E25, dan 496 occurrence inventaris F.8. Pemeriksaan pola kredensial, URL berautentikasi, email, pengenal numerik dan nomor telepon tidak menemukan kecocokan. Validasi ini hanya memakai file dokumentasi lokal.

Pemeriksaan ulang dalam sesi ini memakai Python 3.12.1 di checkout QA yang sama. Seluruh 1.071 locator menunjuk baris sumber berisi teks, seluruh 1.071 variant unik dan sesuai identitas kasus/path/baris, serta 496 entri inventaris cocok dengan path, baris dan konteks sumber. ID dan urutan occurrence dipertahankan. Perubahan CSV terbatas pada target batch, batch terkait, serta keterangan tiga blocker.

### Distribusi target batch

Target utama mengikuti roadmap Phase 8 yang dikonfirmasi operator dan tujuan acceptance pada sumber. Pemetaan lama memasukkan 951 occurrence ke 8.3 dengan menjadikan perjalanan fungsional E01–E22 sebagai satu kelompok. Kini E01–E07 dan pengawasan staf E12 tetap di 8.3, perjalanan siswa E08–E11 dan E13 masuk 8.4, dan siklus evaluasi sampai hasil E14–E20 masuk 8.5. Regression suite, pemeriksaan kontrak, dan unit/golden fixture F75-01/F75-02 masuk 8.2. CLI pendamping pada journey fungsional mengikuti acceptance journey tersebut. [Development Progress](../DEVELOPMENT_PROGRESS.md#L459) · [Rencana F.8](F8_E2E_PLAN.md#L45) · [Handoff Phase 6](../PHASE_6_QA_HANDOFF.md)

| Batch | Fokus resmi | Sebelum | Sesudah | PENDING | BLOCKED |
| --- | --- | ---: | ---: | ---: | ---: |
| 8.1 | QA Environment Readiness | 4 | 4 | 4 | 0 |
| 8.2 | Full Automated Regression Testing | 70 | 13 | 13 | 0 |
| 8.3 | Admin & Teacher E2E | 951 | 389 | 389 | 0 |
| 8.4 | Student Exam E2E | 21 | 188 | 188 | 0 |
| 8.5 | Scoring & Result Lifecycle | 13 | 270 | 270 | 0 |
| 8.6 | Security & Tenant Isolation | 0 | 154 | 154 | 0 |
| 8.7 | Concurrency, Load & Performance | 0 | 30 | 28 | 2 |
| 8.8 | Recovery, Backup & Restore | 0 | 2 | 1 | 1 |
| 8.9 | Bug Resolution & Final Regression | 0 | 0 | 0 | 0 |
| 8.10 | User Acceptance Testing | 0 | 0 | 0 | 0 |
| 8.11 | Production Deployment | 0 | 1 | 1 | 0 |
| 8.12 | Documentation & Handover | 0 | 8 | 8 | 0 |
| DEFERRED | Impor PDF opsional | 12 | 12 | 12 | 0 |
| **Total** | | **1.071** | **1.071** | **1.068** | **3** |

- 8.6 mencakup E21, role, privasi, kepemilikan dan tenant isolation, termasuk pemeriksaan khusus dari kartu, media, publikasi, laporan dan portal siswa. R02 mempertahankan gate isolasi sekarang dan scope rollout lanjutan `DEFERRED_ROLLOUT`. Untuk journey fungsional gabungan, pemeriksaan khusus dicatat di `related_batches`.
- E23 dan E24 masuk 8.7. Acceptance E23 mencakup race, retry, lock, rollback dan scheduler overlap. Acceptance E24 mengukur beban, termasuk volume peserta, katalog dan batas kohort. Uji FK/unique tenant X06 berfokus pada integritas isolasi di 8.6 dengan MySQL terkait di 8.7.
- E25 mempertahankan satu occurrence sumber. Backup, restore terisolasi dan verifikasi integritas menjadi target 8.8. Persetujuan klien masuk 8.10, termasuk acceptance skala F75-11. Rehearsal deployment, HTTPS dan pemeriksaan operasi antrean/scheduler masuk cakupan terkait 8.11. QA-5.8-07 memetakan pemeriksaan scheduler deployment dan QA-5.8-08 memetakan backup/restore dan retensi receipt. [Rencana F.8](F8_E2E_PLAN.md#L95) · [Backlog](../QA_BACKLOG.md#L326)
- 8.9 dicatat sebagai regresi akhir terkait R78-17. Target utamanya adalah regresi awal 8.2. 8.10 memiliki cakupan terkait E25 dan F75-11. X13 dan R78-18 mendukung dokumentasi dan handover 8.12. F5-06 menempatkan konsolidasi awal pada 8.1.

### Dua belas mapping DEFERRED

| ID | Occurrence | Alasan dan kondisi penundaan |
| --- | ---: | --- |
| X14 | 5 | Impor soal PDF adalah kebutuhan lanjutan. Aktifkan setelah scope disetujui dan feasibility terbukti. Acceptance mencakup preview, rollback dan file invalid. Empat occurrence F.5 dan satu crosswalk F.8. |
| R22 | 2 | Requirement klien menetapkan PDF opsional bila memungkinkan. Evaluasi feasibility tanpa mengorbankan prioritas Word. Satu occurrence F.6 dan satu indeks F.8. |
| F5-07 | 5 | Backlog PDF menunggu persetujuan untuk masuk scope rilis. Lima occurrence tersebar di F.5, F.6, F.7.6 dan F.8. |

Ketiga ID berada di luar gate rilis awal. Dua belas occurrence tetap PENDING, dengan label historis masing-masing dipertahankan. Cakupan impor Word dan Excel tetap dijadwalkan. [Audit F.5](../F5_FEATURE_AUDIT_REPORT.md#L194) · [Requirement F.6](../F6_CLIENT_REQUIREMENT_GAP_ANALYSIS.md#L68) · [Backlog F.8](F8_E2E_PLAN.md#L342)

Prioritas F.5 mengikuti prioritas eksplisit sumber. Untuk mapping lain, prioritas awal mengikuti dampak perjalanan terkait. P0 menandai risiko isolasi dan kebocoran pada E21/R32, P1 alur inti dan integritas, P2 degradasi fungsional atau kapasitas dan P3 PDF opsional. Prioritas mengukur risiko pengujian, sementara status defect tetap membutuhkan bukti aktual. E07 memiliki pemeriksaan kapasitas dalam acceptance perjalanan. E24 memegang pengukuran beban yang memerlukan gate sendiri.

### Distribusi sumber

Sebelumnya distribusi berdasarkan `source_path` kosong.

| Source path | Mapping |
| --- | ---: |
| `docs/DEVELOPMENT_PROGRESS.md` | 5 |
| `docs/F2_PARTICIPANT_CARD_QA.md` | 12 |
| `docs/F3_PUBLICATION_INTERFACE_QA.md` | 20 |
| `docs/F4_REPORTING_INTERFACE_QA.md` | 18 |
| `docs/F5_FEATURE_AUDIT_REPORT.md` | 361 |
| `docs/F6_CLIENT_REQUIREMENT_GAP_ANALYSIS.md` | 52 |
| `docs/F71_AUTHORIZATION_QA.md` | 17 |
| `docs/F72_STUDENT_RESULT_QA.md` | 19 |
| `docs/F73_PARTICIPANT_CARD_QA.md` | 16 |
| `docs/F74_EXAM_RULES_QA.md` | 18 |
| `docs/F75_RESPONSE_SCORING_QA.md` | 12 |
| `docs/F76_FINAL_FEATURE_UI_QA.md` | 18 |
| `docs/PHASE_6_QA_HANDOFF.md` | 178 |
| `docs/QA_BACKLOG.md` | 152 |
| `docs/TESTING_CHECKLIST.md` | 20 |
| `docs/qa/F8_E2E_PLAN.md` | 153 |

### Gap cakupan

Kolom `GAP -` menandai kebutuhan penelusuran sebelum varian dapat dieksekusi atau dinilai. Jumlah dihitung per kolom dan satu occurrence bisa memiliki beberapa gap.

| Kolom | Mapping dengan gap |
| --- | ---: |
| `requirement` | 15 |
| `role` | 891 |
| `prerequisite` | 929 |
| `steps` | 727 |
| `expected_result` | 119 |

Perjalanan terkait menyediakan rujukan perencanaan untuk gap. Sebelum menjalankan suatu varian, tetapkan assertion dan lengkapi peran, fixture serta langkah dari kontrak sumber yang relevan. Rujukan historis E01 sampai E20 tetap mempertahankan konteks gap asal. Semua `evidence_reference` mencatat belum ada bukti eksekusi. Sebanyak 197 label historis tetap kosong sesuai sumber.

## Otoritas dan status

- Pakai F.6 final untuk kebutuhan bisnis terkini dan F.7 untuk baseline implementasi. Skenario P6-14 tetap mencakup jalur reguler historis. Acceptance saat ini juga mencakup metode berbasis respons sepanjang siklus kohort, hitung, publikasi, revisi, dan hasil. Bukti riset terdahulu tidak memberi status eksekusi aplikasi. [F.6](../F6_CLIENT_REQUIREMENT_GAP_ANALYSIS.md) · [Handoff F.7.5](../F75_RESPONSE_SCORING_QA.md)
- X14, R22 dan F5-07 memiliki scope `DEFERRED` untuk PDF. R02 memiliki scope `DEFERRED_ROLLOUT` untuk perluasan multi-sekolah. Isolasi lintas sekolah tetap syarat QA saat ini, termasuk R32 dan E21.
- `historical_status` menyimpan label sumber ketika eksplisit. `current_status` berisi 1.068 PENDING dan 3 BLOCKED pada tingkat occurrence. BLOCKED ditetapkan pada baris perjalanan E23, E24 dan E25 karena prasyaratnya terbuka. Baris sumber yang terkait tetap PENDING sebagai backlog dan mewarisi gate perjalanan saat dijadwalkan.
- Historical PASS Batch 6.2 mencatat 705 tes dan 5.834 assertion masing-masing pada SQLite dan MySQL, serta 28 tes JavaScript. Baseline historis itu berlaku untuk regresi yang dicatat di sana. Current PASS otomatis, browser dan manual berjumlah nol. PASS memerlukan bukti aktual per variant dan exit code sukses bila berlaku. [Development Progress](../DEVELOPMENT_PROGRESS.md#L335) · [QA Automation](../QA_AUTOMATION.md)

## Pemeriksaan independen golden scoring

Untuk peserta eligible, hitung rata-rata kredit tiap item `p`, bobot `2 − p`, lalu skor `200 + 600 × Σ(bobot × kredit) / Σ(bobot)`. Gunakan pecahan eksak dan bulatkan half-up ke dua desimal sekali di akhir. Pemeriksaan dokumentasi memakai Python `fractions.Fraction` dan tidak memanggil kalkulator aplikasi.

### Oracle lintas dua sesi dari rencana F.8

| Sesi | Peserta sintetis | Kredit | Skor |
| --- | --- | --- | ---: |
| 1 | A1 | 1, 1 | 800.00 |
| 1 | A2 | 1, 0 | 472.73 |
| 2 | A3 | 0, 1 | 527.27 |
| 2 | A4 | 1, 0 | 472.73 |

Rata-rata kredit 3/4 dan 1/2, bobot 5/4 dan 3/2, jumlah bobot 11/4. A5 absen berada di luar matriks. Jalur reguler dengan seluruh jawaban benar memiliki expected 100.00.

### Oracle kohort 10 × 5

Setiap string adalah satu baris kredit untuk lima item. Tiap matriks memiliki jumlah kolom 9, 7, 5, 3, 1. Bobotnya 11/10, 13/10, 15/10, 17/10, 19/10 dengan jumlah 15/2. Ketiga profil F.6 memerlukan kohort terpisah karena dua profil bernilai nol pada item pertama, sementara jumlah kolom 9/10 hanya mengizinkan satu nilai nol.

| Profil | Sepuluh baris kredit, profil pada baris pertama | Skor sesuai urutan baris |
| --- | --- | --- |
| 11100 | `11100 11111 11110 11110 11100 11000 11000 10000 10000 00000` | 512.00, 800.00, 648.00, 648.00, 512.00, 392.00, 392.00, 288.00, 288.00, 200.00 |
| 01110 | `01110 11111 11110 11100 11100 11000 11000 10000 10000 10000` | 560.00, 800.00, 648.00, 512.00, 512.00, 392.00, 392.00, 288.00, 288.00, 288.00 |
| 00111 | `00111 11110 11110 11100 11100 11000 11000 11000 10000 10000` | 608.00, 648.00, 648.00, 512.00, 512.00, 392.00, 392.00, 392.00, 288.00, 288.00 |

Aritmetika independen juga memeriksa pembalikan urutan peserta dan item, semua kredit nol (200.00), semua kredit penuh (800.00), serta satu peserta dengan kredit (1/2, 0) yang menghasilkan 2300/7 atau 328.57. Eksekusi aplikasi untuk F75-01/F75-02 dan E16 tetap PENDING, termasuk metadata blank, batas pembulatan, ties, matriks rusak, dan batas ukuran. Periksa kohort satu sekolah/periode/paket/versi/revisi, pengecualian latihan dan absen, serta konsistensi publikasi dan hasil. [Rencana F.8](F8_E2E_PLAN.md) · [Handoff F.7.5](../F75_RESPONSE_SCORING_QA.md)

## Bukti dan gate

Gunakan template bukti per run dan variant. Catat revisi, alat, lingkungan, fixture sintetis, expected, actual, status, exit code bila relevan, bukti yang disaring, defect dan retest. Simpan bukti di ruang lokal terbatas. Status rilis tetap HOLD sampai kasus kritis terbukti, P0/P1 ditutup dan UAT disetujui. [Template bukti](F8_EVIDENCE_TEMPLATE.md) · [Gate lingkungan](PHASE8_ENVIRONMENT_READINESS.md)
