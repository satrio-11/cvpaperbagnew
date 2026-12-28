# Dokumentasi ISCP

| Keperluan | Dokumen |
|---|---|
| Menjalankan aplikasi dan mencoba alur | [Panduan demo](PANDUAN-DEMO.md) · [Alur penyerahan](ALUR-PENYERAHAN-FINAL.md) · [QC tiga titik](QC-TIGA-TITIK.md) |
| Menjalankan pengujian | [Panduan pengujian dan Katalon](PANDUAN-JALANKAN-TESTING.md) · [Matriks pengujian](MATRICS-PENGUJIAN.md) |
| Memeriksa implementasi dan hasil uji | [Perubahan Satrio](PERUBAHAN-SATRIO.md) · [Hasil pengujian](HASIL-PENGUJIAN.md) · [Daftar perbaikan](DAFTAR-BUG-DAN-PERBAIKAN.md) |
| Membaca desain sistem | [Rancangan sistem](RANCANGAN-SISTEM.md) · [ERD](ERD-detail.mmd) · [Skema JSON](schema-aktual.json) · [Audit dan asumsi](AUDIT-DAN-ASUMSI.md) |
| Mengelola referensi katalog | [Panduan impor katalog](AFFA-CATALOG-IMPORT.md) · [Snapshot JSON untuk aplikasi](katalog/taskainmurah-catalog.snapshot.json) · [CSV untuk peninjauan](katalog/taskainmurah-catalog.snapshot.csv) |
| Menyiapkan laporan dan menelusuri keputusan lama | [Laporan Word](LAPORAN-SISTEM-ISCP.docx) · [Laporan Markdown](LAPORAN-SISTEM-ISCP.md) · [Arsip hasil uji](riwayat/HASIL-UJI.md) · [Asumsi SOP Affa](riwayat/AFFA-SOP-AND-ASSUMPTIONS.md) · [Review branch Affa](riwayat/AFFA-BRANCH-REVIEW.md) |

Berkas dalam direktori **riwayat** mencatat versi, keputusan, dan hasil pengujian pada waktu masing-masing.

## Folder artifacts

Skrip pengujian menyimpan fixture SQLite, profil browser, cache kompilasi, log, dan bukti lokal di **artifacts**. Git mengabaikan folder ini. Profil browser otomatis dan cache Blade dapat dibersihkan setelah tes selesai. Simpan basis data fixture yang masih dipakai, bukti yang dirujuk laporan, serta cadangan dan worktree yang ada di dalamnya.
