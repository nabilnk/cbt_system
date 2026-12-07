# F.4 Reporting Interface QA
Status: PENDING (runtime/browser acceptance)

| ID | Skenario | Expected | Status |
|---|---|---|---|
| F4-01 | Admin buka kedua menu | Staff layout, tanpa input ID manual | PENDING |
| F4-02 | Pilih periode saja | Paket sesuai periode, tanpa report | PENDING |
| F4-03 | Pilih paket | Versi sesuai paket, tanpa report | PENDING |
| F4-04 | Ganti parent | Child tidak cocok direset | PENDING |
| F4-05 | Katalog kosong | Empty state, tanpa data | PENDING |
| F4-06 | Scope resmi valid | Nilai sama dengan snapshot publikasi | PENDING |
| F4-07 | Analisis READY | Statistik sama dengan service | PENDING |
| F4-08 | Belum READY/publikasi | Pesan aman, tanpa export | PENDING |
| F4-09 | Pagination >50 | Scope tetap, nomor urut benar | PENDING |
| F4-10 | Excel kedua laporan | Scope benar, seluruh data, bukan halaman saja | PENDING |
| F4-11 | Scope sekolah lain/mixed | Tidak ada data/opsi asing | PENDING |
| F4-12 | Guru/siswa/guest | Tidak dapat mengakses laporan admin | PENDING |
| F4-13 | Dark mode dan keyboard | Dropdown dan tabel terbaca | PENDING |
| F4-14 | Reset/link silang | Scope konsisten, reset mengosongkan | PENDING |
| F4-15 | Publikasi F.3 | Preview/history/publish/recalculate tetap bekerja | PENDING |
| F4-16 | ID malformed dan page invalid | Validasi existing, tidak ada kebocoran | PENDING |
| F4-17 | GET report | Tidak mengubah nilai/publikasi | PENDING |
| F4-18 | Unit normalisasi dan regression suite | Semua lulus dengan evidence aktual | PENDING |

Evidence: command, exit code, commit, fixture, screenshot/trace dan hasil aktual.