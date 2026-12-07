# F.3 Publication interface QA
Status: PENDING — tidak ada hasil tes yang diklaim.

| ID | Skenario | Ekspektasi | Status |
|---|---|---|---|
| F3-01 | Admin buka halaman | Layout staff, sidebar/topbar, tema konsisten | PENDING |
| F3-02 | Pilih periode/paket/versi | Nama tampil, opsi anak sesuai induk, tanpa ID manual | PENDING |
| F3-03 | Ganti periode/paket | Scope lama tidak dapat dipakai jika tidak cocok; preview hilang setelah apply | PENDING |
| F3-04 | Tidak ada versi published | Empty state, aksi tidak tersedia | PENDING |
| F3-05 | Guru/siswa akses admin | 403 | PENDING |
| F3-06 | Tenant lain / manipulasi POST | Tidak bocor; service menolak scope asing | PENDING |
| F3-07 | Cohort belum siap | Tidak dapat publish, pesan aman | PENDING |
| F3-08 | Cohort siap | Count aktual, konfirmasi diperlukan | PENDING |
| F3-09 | Publikasi pertama dan retry | Snapshot benar, idempotent | PENDING |
| F3-10 | Data berubah setelah preview | Publish stale ditolak | PENDING |
| F3-11 | Hitung ulang | Konfirmasi, tidak auto publish, preview baru diperlukan | PENDING |
| F3-12 | Publikasi ulang | Alasan dan previous_id wajib sesuai service | PENDING |
| F3-13 | Riwayat | Nama, nilai, alasan, revisi, UTC benar; tenant scoped | PENDING |
| F3-14 | Siswa hasil resmi | Layout siswa, hanya hasil sendiri bila show_result aktif | PENDING |
| F3-15 | Siswa hasil belum resmi/stale/asing | 404 | PENDING |
| F3-16 | Metode belum didukung | Tidak dipublikasikan secara paksa | PENDING |
| F3-17 | Dark/light dan keyboard | Form dan tabel terbaca, label jelas | PENDING |
| F3-18 | Regression F.2 dan laporan | Kartu, route laporan dan export tetap berfungsi | PENDING |
| F3-19 | GET scope array/invalid dan XSS | Tidak crash, nama escaped, tidak ada aksi scope invalid | PENDING |
| F3-20 | Data besar | Ukur ukuran opsi dan riwayat, waktu render dan memory | PENDING |

Evidence: command output, screenshot/trace Playwright, fixture dan commit SHA. Gunakan database testing terisolasi. Jangan ubah data produksi.