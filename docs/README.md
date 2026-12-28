# Dokumentasi ISCP

```text
docs/
├── katalog/
│   ├── snapshot-tas-kain-murah.csv
│   └── snapshot-tas-kain-murah.json
├── bukti-integrasi/
├── riwayat/
│   ├── RIWAYAT-INTEGRASI-BRANCH.md
│   └── SOP-DAN-ASUMSI.md
├── IMPOR-KATALOG.md
├── MATRIKS-PENGUJIAN.md
├── PANDUAN-DEMO.md
└── PANDUAN-JALANKAN-TESTING.md
```

| Keperluan | Dokumen |
|---|---|
| Menjalankan aplikasi dan mencoba alur | [Panduan demo](PANDUAN-DEMO.md) · [Alur penyerahan](ALUR-PENYERAHAN-FINAL.md) · [QC tiga titik](QC-TIGA-TITIK.md) |
| Menjalankan pengujian | [Panduan pengujian manual](PANDUAN-JALANKAN-TESTING.md) · [Matriks pengujian](MATRIKS-PENGUJIAN.md) |
| Memeriksa implementasi dan hasil uji | [Perubahan Satrio](PERUBAHAN-SATRIO.md) · [Hasil pengujian](HASIL-PENGUJIAN.md) · [Daftar perbaikan](DAFTAR-BUG-DAN-PERBAIKAN.md) |
| Membaca desain sistem | [Rancangan sistem](RANCANGAN-SISTEM.md) · [ERD](ERD-detail.mmd) · [Skema JSON](schema-aktual.json) · [Audit dan asumsi](AUDIT-DAN-ASUMSI.md) |
| Mengelola referensi katalog | [Panduan impor katalog](IMPOR-KATALOG.md) · [Snapshot JSON untuk aplikasi](katalog/snapshot-tas-kain-murah.json) · [CSV untuk peninjauan](katalog/snapshot-tas-kain-murah.csv) |
| Menyiapkan laporan dan menelusuri keputusan lama | [Laporan Word](LAPORAN-SISTEM-ISCP.docx) · [Laporan Markdown](LAPORAN-SISTEM-ISCP.md) · [Arsip hasil uji](riwayat/HASIL-UJI.md) · [SOP dan asumsi](riwayat/SOP-DAN-ASUMSI.md) · [Riwayat integrasi branch](riwayat/RIWAYAT-INTEGRASI-BRANCH.md) |

Berkas dalam direktori **riwayat** mencatat versi, keputusan, dan hasil pengujian pada waktu masing-masing.

## Branch tim

| Bagian | Branch lokal | Nama yang masih terdaftar di GitHub |
|---|---|---|
| Penjualan | `penjualan-satrio` | `satrio` |
| Produksi | `produksi-dody` | `dody` |
| Gudang | `gudang-afa` | `affa` |
| Integrasi tim | `main` | `main` |

Penjualan, Produksi, dan Gudang dikembangkan sebagai satu sistem. Nama branch menunjukkan pembagian pekerjaan. Branch lokal Produksi dan Gudang berawal dari `origin/dody` dan `origin/affa`. Branch Penjualan meneruskan pekerjaan integrasi lokal dari `satrio`. Publikasi nama baru menunggu persetujuan.

## Folder artifacts

Skrip pengujian menyimpan fixture SQLite, profil browser, cache kompilasi, log, dan bukti lokal di **artifacts**. Git mengabaikan folder ini. Profil browser otomatis dan cache Blade dapat dibersihkan setelah tes selesai. Worktree aktif ada di `artifacts/satrio-verified`. Cadangan worktree percobaan yang sudah dihapus ada di `artifacts/satrio-local-snapshot-4cf1579`. Database demo dari integrasi sebelumnya tersimpan di `artifacts/demo-integrasi-lokal`. Simpan fixture yang masih berjalan, bukti yang dirujuk laporan, dan cadangan data.
