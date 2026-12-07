# F.7.2 Student Result QA
Baseline F5-01; implementation smoke by developer; all acceptance PENDING until evidence.

| ID | Acceptance | Status |
|---|---|---|
| F72-01 | Siswa menemukan daftar dari Sesi Ujian dan completion | PENDING |
| F72-02 | Empty state dan pagination 20, urutan stabil | PENDING |
| F72-03 | Attempt belum submitted tidak tampil | PENDING |
| F72-04 | Belum publish tidak ada link atau nilai | PENDING |
| F72-05 | show_result false tetap 404 meski terbit | PENDING |
| F72-06 | show_result true dan snapshot valid menampilkan nilai resmi | PENDING |
| F72-07 | Siswa lain satu sekolah tidak melihat attempt atau nilai | PENDING |
| F72-08 | Cross-school dengan context yang sesuai tetap ditolak | PENDING |
| F72-09 | Guest, admin, guru, inactive actor/school ditolak | PENDING |
| F72-10 | Regrade/recalculate membuat snapshot stale tidak terbaca | PENDING |
| F72-11 | Republish hanya menampilkan revisi terbaru, snapshot lama utuh | PENDING |
| F72-12 | Daftar/detail private no-store, error/redirect diperiksa | PENDING |
| F72-13 | Akses daftar tanpa binding admission lama | PENDING |
| F72-14 | Multi-mapel dan multi-sesi tidak mengubah urutan pengerjaan | PENDING |
| F72-15 | Tidak ada perubahan score/publication akibat GET | PENDING |
| F72-16 | Query/performance dan concurrency fresh actor | PENDING |
| F72-17 | Light/dark, keyboard, mobile portal non-ujian | PENDING |
| F72-18 | Regression F.7.1 dan scoring regular | PENDING |

Evidence: commit, environment, command, expected/actual, output, screenshot bila relevan. Tidak ada runtime PASS dari panduan.