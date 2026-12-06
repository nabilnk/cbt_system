Scoring Method Research — Batch 6.8
Status: RESEARCH CANDIDATE — NOT APPROVED FOR OPERATIONAL USE
A. Requirement traceability
Sumber internal: Product Blueprint V1.0 (master prompt, bagian 6.6–6.7, 7.1–7.5, 8, 14–16) dan Rangkuman fitur CBT.docx (bagian akhir tentang penilaian). Dokumen klien menyebut penilaian otomatis setelah seluruh kelompok peserta selesai, soal yang lebih sulit memberi kontribusi lebih besar, half/full credit, kemungkinan skor berbeda untuk jumlah jawaban benar sama, dan referensi VN. Contoh klien 90 dari 100 benar pada soal mudah dan 10 dari 100 benar pada soal sulit. Dokumen juga menyebut nilai mengerucut ke 50 (Avg), tetapi tidak memberikan transformasi matematis, identitas/versi produk VN yang dapat diverifikasi, atau dataset contoh nilai lengkap. Tidak boleh menganggap contoh tersebut formula resmi.
Requirement	Status teknis berdasarkan konfirmasi batch	Gap
Evaluasi jawaban dan kredit parsial	6.3	Penalized partial credit dan aturan kategori ordinal perlu RTM/konfirmasi; jangan klaim semua varian telah terimplementasi
Koreksi uraian	6.4	Konsistensi antarpenilai dan kebijakan koreksi
Nilai reguler	6.5	Penerimaan skala/pembulatan
Gabungan sesi satu periode/paket/versi	6.6	Freeze, pengecualian, ujian susulan, retake
Kesulitan dan daya pembeda deskriptif	6.7	Bukan parameter IRT
Nilai berbasis respons	6.8 research	Metode belum disetujui, implementasi 6.9
Skala VN / rata-rata 50	Belum terverifikasi	Formula dan contoh input-output
Publikasi dan hitung ulang	6.10–6.11	Durable run, approval, stale handling


B. Evidence eksternal dan perbandingan
- [1] Kemendikdasmen, Taklimat Media TKA, Desember 2025, slide metode pengolahan TKA (halaman PDF 11). https://bpmpriau.kemendikdasmen.go.id/wp-content/uploads/2025/12/Taklimat-Media-TKA-Desember-2025.pdf — menjelaskan penggunaan 2PL dan transformasi 0–100. Tidak menjelaskan formula VN atau semua detail kalibrasi/transformasi. Jangan meniru skala TKA hanya dari deskripsi tersebut.
- [2] Masters, G. N. (1982). A Rasch Model for Partial Credit Scoring. Psychometrika, 47(2), 149–174. https://doi.org/10.1007/BF02296272 — model untuk kategori skor berurutan; PCM termasuk keluarga Rasch. Metadata penerbit: https://www.cambridge.org/core/journals/psychometrika/article/abs/rasch-model-for-partial-credit-scoring/D7202CB6D2D1593889B1318DD6297E01
- [3] Muraki, E. (1992). A Generalized Partial Credit Model: Application of an EM Algorithm. Applied Psychological Measurement, 16(2). https://doi.org/10.1177/014662169201600206 — GPCM menambahkan slope berbeda antarbutir dan menggunakan estimasi EM. Laporan ETS: https://www.ets.org/research/policy_research_reports/publications/report/1992/ihkr.html
- [4] Schroeders, U., & Gnambs, T. (2025). Sample-Size Planning in Item-Response Theory: A Tutorial. https://doi.org/10.1177/25152459251314798 — ukuran sampel bergantung pada desain, model, kategori, presisi dan tujuan; rencanakan dengan simulasi. 1PL memiliki total skor sebagai sufficient statistic.
- [5] Practical Considerations in Item Calibration With Small Samples Under Multistage Test Design: A Case Study. https://doi.org/10.1002/ets2.12376 — contoh rekomendasi 500 peserta dan 20 butir untuk 2PL pada kondisi yang menguntungkan; bukan ambang universal atau jaminan GPCM.
- [6] An Optimized Bayesian Hierarchical Two-Parameter Logistic Model for Small-Sample Item Calibration. https://pmc.ncbi.nlm.nih.gov/articles/PMC7262992/ — hasil simulasi model hierarkis tertentu menunjukkan kemungkinan kalibrasi 2PL dengan N=100; tidak dapat digeneralisasi menjadi jaminan untuk engine ini.
Sumber di atas diperiksa melalui halaman penerbit/instansi dan bagian yang tersedia secara publik. Ini kajian terarah, bukan systematic review; full text semua artikel tidak diklaim telah dibaca. Penelusuran tidak menemukan spesifikasi VN yang dapat diverifikasi dari informasi identitas produk yang tersedia. Formula empiris di bagian C adalah desain usulan proyek, bukan hasil yang diatribusikan ke artikel.
Model dan implikasi
Model	Input	Parameter	Implikasi
Regular	kredit 0–1	bobot konfigurasi	Existing 6.5, tidak berubah
Empirical	kredit 0–1	bobot dari mean kredit cohort	sederhana, transparan, relatif terhadap cohort; bukan IRT
1PL/Rasch	0/1	kesulitan, slope tetap	pada form lengkap yang sama, total benar sama menghasilkan estimasi kemampuan sama dengan estimator/prior sama
2PL	0/1	kesulitan b, diskriminasi a	pola dengan jumlah benar sama bisa berbeda bila slope berbeda; sulit saja tidak menjamin kontribusi lebih besar
PCM	kategori integer 0..m	step difficulty, slope tetap	total kategori cukup untuk kemampuan pada form lengkap sama
GPCM	kategori integer 0..m	step difficulty dan slope per item	mendukung campuran butir dikotomis dan polytomous dengan asumsi model sesuai


2PL: P(X=1|theta)=1/(1+exp[-a(theta-b)]), dengan a>0, konstanta skala D=1. 1PL adalah kasus a=1 pada parameterisasi ini.

GPCM: P(X=k|theta)=exp(sum_{h=1..k} a(theta-b_h))/sum_{l=0..m} exp(sum_{h=1..l} a(theta-b_h)); jumlah kosong=0. PCM adalah kasus slope tetap; m=1 menjadi 2PL. Step difficulty bukan bobot nilai dan bukan 1−mean kredit. Estimasi parameter memerlukan kalibrasi; EAP mengestimasi theta dari posterior dengan prior yang ditentukan, bukan menjumlahkan bobot kesulitan. Identifikasi skala theta, prior, metode estimasi, convergence, standard error dan model fit wajib ditetapkan.

Contoh matematis: log likelihood 1PL pada form lengkap memiliki bagian yang bergantung theta melalui thetasum(X) dan denominator yang sama. Karena itu dua pola dengan total sama memiliki posterior theta sama (prior dan parameter sama). Pada 2PL, bagian tersebut menjadi thetasum(a_j X_j). Perbedaan slope, bukan kesulitan saja, dapat membedakan pola. Pada PCM berlaku argumen yang sama terhadap jumlah kategori. Tidak menjanjikan IRT otomatis memenuhi seluruh intuisi klien.
C. Kandidat empiris ERBS-v1 (research only)
Untuk N peserta eligible, K butir utama, c_ij kredit 0–1:
- p_j = sum_i(c_ij)/N; D_j=1−p_j.
- w_j=1+alpha*D_j, alpha=1 untuk eksperimen utama (uji sensitivitas 0, 0.5, 1, 2). Bobot 1–2 pada alpha=1. Ini bounded linear weighting yang diusulkan, bukan estimator IRT.
- S_i=100sum_j(w_jc_ij)/sum_j(w_j).
- Untuk cohort tetap, kredit lebih besar tidak mengurangi nilai, semua full=100 dan semua zero=0. Butir dengan mean lebih rendah memiliki bobot lebih tinggi. Jika alpha=0, sama dengan regular equal-weight secara matematis, tetapi bukan fallback otomatis. Kredit parsial asli dipertahankan, tidak dibulatkan menjadi 0/0.5/1.
- Bobot tidak berasal dari label kesulitan guru, weight_points atau type_weights reguler. Semua item tetap dihitung kecuali ada kebijakan pembatalan yang sah, terdokumentasi, dan disetujui.
- Jangan memakai invers 1/p atau logit p tanpa kebijakan ekstrem; usulan linear menjaga bobot terbatas pada p=0 dan p=1. Butir konstan tetap menjadi masalah kualitas, bukan otomatis layak dipakai karena formula terdefinisi.
- Ketika cohort berubah, bobot dan nilai semua anggota dapat berubah. Monotonicity berlaku pada bobot tetap; tidak mengklaim invariansi lintas cohort, kesetaraan antarpaket, fairness, atau reliabilitas. Perbandingan dengan nilai reguler harus menyebut mode.
- Output internal decimal 2, pembulatan half-up sekali pada akhir merupakan usulan mengikuti regular scoring. Dalam implementasi 6.9, gunakan integer credit unit 10^10 dan akumulasi integer yang aman; evaluasi overflow sebelum mengalikan bobot/credit. Jangan membulatkan p_j dan w_j per item sebelum agregasi. Tentukan algoritma numerik, toleransi dan golden vectors sebelum menulis engine. Script lab memakai float untuk ilustrasi, bukan spesifikasi numerik production.
Skala 50
ERBS 0–100 bukan normalisasi rata-rata 50. Jika klien memang meminta mean 50, perlu membedakan mean 50, median 50, target distribusi, dan sekadar contoh skor. Kandidat transformasi T=50+10*(S−mean)/sd memiliki mean 50 dan SD 10 pada cohort dengan sd>0 sebelum pembulatan; tidak menjamin rentang 0–100. Clipping mengubah mean dan menciptakan ties; sd=0 tidak terdefinisi. Transformasi ini hanya contoh, tidak dipilih atau diimplementasikan. Nilai absolut dan nilai relatif memiliki makna berbeda. Jangan menambahkan scaling tanpa persetujuan.
D. Data contract dan quality gate
Kontrak existing berdasarkan panduan 6.6–6.7 dan konfirmasi developer (belum inspeksi working tree terbaru): ScoringCohortService::inspect(schoolId,periodId,packageId,versionId) memberi status, summary, manifest schema 1, fingerprint. READY memiliki columns terurut question_version_id, members eligible/not_started, responses berisi attempt_id dan cells aligned, credit decimal 10, blank boolean. ExamItemAnalysisService::inspect(...) menyediakan statistik deskriptif dan fingerprint; ItemStatisticsCalculator::METHOD = normalized-credit-descriptive-v1. Gunakan satu snapshot cohort sebagai sumber statistik dan scoring; jangan mengambil dua snapshot independen lalu menggabungkan jika fingerprint berbeda. Batas 2000 roster, 200000 sel dan 200 butir adalah guard engineering existing, bukan target kecukupan kalibrasi.

Eligibility: hanya attempt utama terminal, evaluasi selesai, seluruh koreksi manual selesai, semua sesi relevan selesai; absen tidak diimputasi menjadi nol, blank pada attempt sah tetap kredit nol. Pending, corrupt, duplicate, historical NULL dan lintas sekolah tidak boleh diam-diam dihapus. Practice tidak masuk. Pengecualian diskualifikasi/retake, sesi susulan setelah freeze, dan pembatalan soal memerlukan aturan eksplisit. Tidak ada data siswa asli di research lab.
Mapping kategori IRT (belum disetujui)
Jenis	Kandidat	Guard
single_choice	0/1	kunci pinned
multiple_choice	0/1 bila all-or-nothing; 0/1/2 bila aturan half/full tepat	proportional dapat memiliki banyak nilai, jangan membulatkan otomatis
categorical	sama seperti multiple_choice	subitem/stimulus dapat menimbulkan local dependence
matching	sama	target unik dan hubungan subitem
short_answer	0/1 atau kategori kredit terurut yang ditentukan sebelumnya	persentase arbitrary bukan kategori berjarak sama otomatis
essay	kategori rubrik terurut yang disetujui	reliabilitas antarpenilai, rubrik pinned; jangan memakai skor pending


Mapping 0,0.5,1 ke kategori 0,1,2 valid sebagai encoding ordinal untuk aturan half/full yang sudah ditetapkan, bukan pembuktian fit. PCM/GPCM memodelkan langkah kategori, bukan memasukkan float kredit 0–1 sebagai kategori. Untuk banyak kategori yang jarang, evaluasi desain rubrik sebelum ujian, bukan penggabungan kategori post hoc tanpa approval. Simpan mapping dan versi pada run. Perubahan aturan evaluasi memerlukan audit dan hitung ulang resmi.
Gate sebelum produksi
1. Hard block: cohort bukan READY, data kosong/tidak lengkap, identitas/fingerprint tidak cocok, kredit invalid, kategori tidak valid, hasil nonfinite, gagal konvergensi atau model tidak teridentifikasi. Tidak mengubah regular score atau publikasi.
2. Empirical pilot: usulan review manual jika N<30 atau K<5 (guard konservatif proyek, bukan standar psikometrik), item/rest konstan, korelasi item-rest negatif/null, banyak blank, pola respons anomali, regrade, sesi tambahan. Review harus tercatat; jangan otomatis membuang soal atau mengganti metode. Tidak ada auto-approval hanya karena N>=30. Nilai tidak dipublikasikan selama gate belum disetujui.
3. IRT pilot: mulai rencana simulasi N=100,220,500,1000 dan K=10,20,40 dengan proporsi kategori dan parameter yang realistis. Tidak ada minimum universal. Uji unidimensionality, local independence (termasuk shared stimulus), positive discrimination, item/person fit, DIF antar kelompok/sesi, sparsity kategori, calibration convergence, standard errors, bias/RMSE, recovery dan stability antar seed. Bandingkan estimator dengan implementasi psikometri tepercaya (misalnya mirt setelah evaluasi dependency, belum diinstal). Tetapkan acceptance threshold sebelum melihat hasil; minta review ahli psikometri. Jangan menebak parameter dari mean kredit.
4. Uji sensitivitas bobot dan peringkat, ketidakpastian dengan bootstrap peserta, regrade, tambahan sesi, all-correct/all-wrong, cohort homogen, data kecil, partial credit arbitrary, absen, dan soal konstan. Hasil lab hanya bukti matematis/sintetis; belum validasi data sekolah.
5. Approval developer + klien atas metode, skala, aturan kualitas, pengecualian dan perubahan nilai; untuk klaim IRT perlu validasi model statistik. No silent fallback. Jika gagal, status pending/review, bukan nilai nol.
E. Rencana integrasi Batch 6.9–6.11
- Pertahankan Regular Scoring Strategy dan ledger existing. Empirical dan Statistical IRT merupakan strategi terpisah; jangan menyebut empirical sebagai IRT di kode/dokumentasi. Tidak ada perubahan UI teknis; gunakan label yang disetujui klien, misalnya Penilaian Berbasis Respons jika metode empirical disetujui. Jangan expose raw credit, VN/IRT internals atau parameter kepada siswa.
- Batch 6.9 boleh membuat kandidat internal yang disabled/draft dan synthetic tests sambil menunggu approval, tetapi tidak boleh menjalankan formula sementara untuk nilai operasional. Jika klien memilih IRT wajib, implementasi empiris bukan pemenuhan requirement tersebut. Gunakan engine statistik yang tervalidasi, bukan implementasi EM ad hoc.
- Durable run: school/period/package/version, algorithm ID/version, config alpha atau parameter/model/estimator/prior, category mapping, roster/eligible/excluded dengan alasan, input fingerprint, item stats, hasil per attempt, actor/time, status dan revision. Simpan immutable snapshot input yang cukup untuk reproduksi tanpa raw answer/PII tambahan; akses internal terbatas. Tentukan schema setelah review 6.9. Jangan menganggap hash sebagai tanda tangan atau freeze.
- Revalidasi input di bawah lock sekolah sebelum commit run; bila regrade/sesi baru mengubah fingerprint, tandai stale dan buat run baru setelah review. Jangan overwrite hasil lama, jangan publish otomatis. Idempotency berdasarkan identity+algorithm+config+fingerprint; audit dan authorization. Perubahan cohort dapat mempengaruhi semua peserta. Publikasi 6.10, riwayat/hitung ulang lintas strategi 6.11. Multi-process concurrency, performance, security dan UAT tetap pending.
F. Decision record
Recommendation: empirical ERBS-v1 untuk pilot internal V1 jika klien menerima metode berbasis respons non-IRT; 2PL/GPCM untuk jalur IRT statistik jika diperlukan. Tidak ada metode produksi yang disetujui pada saat dokumen dibuat.
- Developer approval: PENDING.
- Client approval: PENDING.
- Official VN formula and product reference: NOT VERIFIED.
- Scale 0–100 vs centered 50: PENDING.
- Category mapping and calibration validation: PENDING.
- Real data pilot, fairness, stability, production QA: PENDING.
Update keputusan hanya setelah jawaban aktual diterima; simpan tanggal, pihak, dan ringkasan persetujuan tanpa menyimpan data pribadi yang tidak perlu.