# Instruksi Agent CBT System

- Periksa implementasi, instruksi lokal, histori perubahan dan dokumentasi terkait sebelum mengedit. Pertahankan arsitektur, implementasi sebelumnya, aturan bisnis dan kompatibilitas mundur.
- Gunakan [Development Progress](docs/DEVELOPMENT_PROGRESS.md), [Testing Checklist](docs/TESTING_CHECKLIST.md), [QA Automation](docs/QA_AUTOMATION.md) dan [QA Backlog](docs/QA_BACKLOG.md) untuk menentukan cakupan dan status.
- Jalankan preflight isolasi untuk setiap pengujian yang memakai database. Verifikasi target efektif dan hentikan pengujian terkait sebagai BLOCKED bila isolasi belum terbukti. Database operasional dilarang untuk pengujian destruktif, termasuk refresh, migration dan seeding pengujian.
- Lindungi kredensial dan data pribadi siswa dalam output, log, fixture dan bukti. UI yang dilihat pengguna tidak boleh menampilkan VN, IRT, skor mentah internal atau istilah khusus pengembang.
- Jalankan sendiri pengujian yang dapat dieksekusi dalam cakupan dan izin yang tersedia. Hormati pembatasan OS, browser dan keamanan.
- Pertahankan maksud dan assertion test. Dilarang mengubah test sekadar untuk memperoleh PASS atau mengarang hasil.
- Laporkan hasil aktual dalam bahasa Indonesia. Bedakan pengujian otomatis, pengujian browser, pengujian manual dan pengujian yang terblokir. Catat perintah, lingkungan, hasil dan bukti sesuai jenis pengujian.
- Commit dan push memerlukan otorisasi pengguna.
