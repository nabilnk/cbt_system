# Phase 10 Group B — Checkpoint

Baseline [Group A](PHASE_10_GROUP_A_CHECKPOINT.md) dan [rencana Phase 10](PHASE_10_CLIENT_REVISION_PLAN.md). HEAD awal `b1b1c4e`, 86 entri working tree sebelum Group B. Perubahan impor dan UX-001 dipertahankan.

- **R01/R11/R12.** Root menuju login siswa, tautan Login Admin/Guru tetap menggunakan login staf, dan redirect role tetap pada middleware existing. Dashboard memakai daftar sesi terdaftar dengan kelompok berlangsung, tersedia, akan datang dan riwayat. Modal token memakai form admission yang sama, dengan CSRF dan throttle existing.
- **R12–R17.** Player memakai route fragmen yang melewati engine baca dan binding existing. Setelah ACK, client memvalidasi attempt, posisi, revisi dan epoch sebelum mengganti area soal. Timer, pengawasan dan heartbeat tetap pada shell yang sama. Gagal memuat fragmen mengunci perpindahan serta mengizinkan retry baca tanpa mengulang POST. Modal pengumpulan tidak memblokir timer. Layout menaruh navigasi dan aksi di atas, memberi zoom/font terpisah, dan marker kuning plus simbol untuk ragu-ragu.
- **Scope sesi.** UI dan backend membatasi fleksibel ke satu paket dengan pesan yang sama. Multi-paket tetap tersedia untuk terjadwal dan menjadi backlog khusus mode fleksibel.

File fokus meliputi `routes/web.php`, `ExamAdmissionService`, `MainExamEngineController`, Blade login dan `student/exam-sessions/{index,show,main,main-question}.blade.php`, form sesi Admin, `resources/css/layout.css`, `resources/js/app.js`, komponen `exam-autosave.js`, serta tes terkait. Tidak ada perubahan skema atau runtime Group A.

## Verifikasi

| Pemeriksaan | Hasil aktual |
| --- | --- |
| PHP terarah, SQLite `:memory:` | **248 tes, 2.498 assertion**, exit 0. Mencakup autentikasi, admission, validasi satu paket pada request yang dimanipulasi, fragment dengan binding, player, recovery, submission, dan timeout. Preflight memakai environment testing tanpa config cache serta PRAGMA tanpa file. |
| JavaScript | **34 tes**, exit 0. Mencakup navigasi setelah ACK, retry fragmen tanpa mengirim jawaban ulang, ACK lama, kondisi offline, pengumpulan berulang, dan timeout saat dialog terbuka. |
| Build | Vite 7.3.8, exit 0. |
| Playwright | Kandidat pada `127.0.0.1:8021`, salinan SQLite sintetis dari QA Group A. Root, login staf, nomor peserta dan NISN, dashboard akademik dan independen, modal token, jawaban keenam tipe, perpindahan tanpa reload dengan fullscreen aktif, zoom/font, ragu-ragu, dan modal pengumpulan termasuk batal serta konfirmasi lulus. Pada sesi satu menit, browser pengganti berhasil melanjutkan setelah pemulihan disetujui, browser lama kehilangan binding, dan timer habis mengalihkan peserta ke penyelesaian otomatis. |

Pada putaran awal, tes daftar sesi menemukan kode sesi yang hilang setelah penyederhanaan UI. Kode dikembalikan dan assertion asli kembali lulus. Tes dashboard diperbarui untuk menegakkan requirement baru berupa daftar sesi tanpa ringkasan kelas. Bukti dalam `storage/logs/phase-10-b-*.log` dan `storage/logs/phase-10-b-browser/`. Regresi penuh 868 tes Group A tidak diulang.

**Group B selesai. Deployment HOLD** sampai kandidat dan bukti QA mendapat persetujuan rilis. Fleksibel multi-paket tetap backlog sesuai keputusan scope. HEAD akhir `b1b1c4e`, dengan 78 file diubah dan 18 file baru termasuk baseline sebelumnya. `git diff --check` lulus. Tidak ada perubahan pada production, commit atau push.
