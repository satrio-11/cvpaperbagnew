# ISCP · CV Paperbag Abadi

Laravel 12 untuk **Penjualan, Produksi, dan Gudang** dengan database terpusat, UI Bahasa Indonesia, sembilan peran, dan aset lokal siap demo.

```powershell
powershell -ExecutionPolicy Bypass -File .\Start-Demo.ps1
```

Buka **http://localhost:8000**. Akun Penjualan: **sales@paperbag.test**, kata sandi **PaperbagDemo!2026**. Pilihan akun demo tersedia di login lokal. Data simulasi memakai `database/demo.sqlite`, terpisah dari database operasional kosong.

Jika dependensi belum ada: `composer install`; buat `.env` dari `.env.example` bila belum tersedia, lalu `php artisan key:generate`. Skrip demo menyiapkan migrasi/data awal secara idempoten. Frontend tidak membutuhkan npm, CDN, atau Vite.

Untuk menjalankan aplikasi dengan database yang dipilih di `.env`, gunakan `php artisan serve --host=127.0.0.1 --port=8000`. Untuk akses dari perangkat satu jaringan, ganti nilai `--host` dengan IPv4 laptop server. Pada Laragon dengan MySQL, database dapat dikelola melalui [phpMyAdmin lokal](http://127.0.0.1/phpmyadmin/). `Start-Demo.ps1` khusus membuka database SQLite demo. Gunakan menu **Export** phpMyAdmin untuk mencadangkan database MySQL.

- Penjualan mengelola Ready Stock dan Custom, konfirmasi pembayaran dan refund, revisi, penawaran, nota, serta katalog PDF A4 untuk pelanggan.
- Pesanan baru mendukung ambil sendiri dan antar perusahaan. Untuk antar perusahaan, Gudang mencatat nama kurir dan stok berkurang saat barang keluar. Petugas Gudang dan kurir menandatangani surat jalan saat barang keluar, lalu pelanggan menandatanganinya saat barang sampai. Kurir menyerahkan surat jalan melalui WhatsApp atau langsung kepada Admin Penjualan. Admin Penjualan memeriksa ketiga tanda tangan dan mengunggah dokumen untuk setiap surat jalan. Pesanan selesai setelah seluruh barang diterima dan pembayaran lunas.
- Produksi memakai standar bahan per unit sebagai acuan SPK, mencatat bahan tambahan dan realisasi, serta menangani rework dan pengganti pada SPK yang sama.
- Gudang mengelola batas stok, rekomendasi pembelian bahan dari kebutuhan SPK dan sisa PO, restock produk standar, penerimaan parsial, retur, kartu stok, serta transaksi fisik.
- Nomor penerimaan supplier dibuat otomatis. Bukti dari supplier wajib dilampirkan, nomor surat jalannya opsional, dan alasan penolakan wajib jika ada bahan gagal. Penggantian tetap mengikuti PO asal.
- Asisten Pimpinan mengajukan harga, menetapkan kebijakan, menyetujui pengadaan satu tahap, serta memantau pembayaran. Pimpinan membaca dashboard dan laporan serta memutus pengajuan harga. Admin Sistem mengelola pengguna dan identitas.
- Gate server, lampiran privat, audit pengguna/waktu, transaksi atomik dan idempotensi; laporan layar/CSV/cetak dari query yang sama.

Dokumentasi di folder [docs](docs):

- **Word** ([docs/word](docs/word)): [SRS](docs/word/SRS-CV-Paperbag-Abadi.docx) · [SKPL](docs/word/SKPL-CV-Paperbag-Abadi.docx) · [Laporan ISCP Satrio, Modul Penjualan](docs/word/LAPORAN-ISCP-Satrio-Penjualan.docx) · [Laporan ISCP Afa, Modul Gudang](docs/word/LAPORAN-ISCP-Afa-Gudang.docx) · [Laporan sistem](docs/word/LAPORAN-SISTEM-ISCP.docx)
- **Diagram** ([docs/diagram](docs/diagram)): [Diagram kelompok](docs/diagram/ISCP-Kelompok.drawio) · [Diagram Modul Penjualan](docs/diagram/ISCP-Penjualan-Satrio.drawio) · [Diagram Modul Gudang](docs/diagram/ISCP-Gudang-Afa.drawio) · [ERD seluruh kolom](docs/diagram/ERD-detail.mmd)
- **Catatan** ([docs/catatan](docs/catatan)): [Panduan demo, akun, LAN, backup/pemulihan](docs/catatan/PANDUAN-DEMO.md) · [Rancangan sistem](docs/catatan/RANCANGAN-SISTEM.md) · [Laporan sistem](docs/catatan/LAPORAN-SISTEM-ISCP.md) · [Kamus data dan pemetaan tabel](docs/catatan/KAMUS-DATA-DAN-PEMETAAN-TABEL.md) · [Alur penyerahan final](docs/catatan/ALUR-PENYERAHAN-FINAL.md) · [QC tiga titik](docs/catatan/QC-TIGA-TITIK.md) · [Audit dan asumsi](docs/catatan/AUDIT-DAN-ASUMSI.md) · [Hasil pengembangan tim](docs/catatan/HASIL-PENGEMBANGAN-TIM.md) · [Pembagian tugas laporan ISCP](docs/catatan/PEMBAGIAN-TUGAS-LAPORAN-ISCP.md)
- **Pengujian** ([docs/pengujian](docs/pengujian)): [Panduan manual](docs/pengujian/README.md) · [Matriks manual](docs/pengujian/MATRIKS-MANUAL.md) · [Hasil pengujian](docs/pengujian/HASIL-PENGUJIAN.md) · [Daftar bug dan perbaikan](docs/pengujian/DAFTAR-BUG-DAN-PERBAIKAN.md)
- **Data** ([docs/data](docs/data)): [Schema aktual JSON](docs/data/schema-aktual.json) dan snapshot katalog yang dibaca aplikasi

```powershell
php artisan test --compact
php scripts/lint-views.php
php scripts/concurrency-check.php
node --check public/assets/app.js
```

`php artisan demo:backup` membuat snapshot SQLite dan lampiran. `php artisan demo:restore NAMA-FOLDER-BACKUP` memulihkan ke berkas baru tanpa menimpa database aktif. Tidak ada reset atau push GitHub otomatis.

Katalog demo memuat 109 produk Tas Kain Murah, 51 gambar dari katalog sumber, serta harga dan stok simulasi. Produk tanpa gambar diberi keterangan di katalog. Dokumen memakai cetak A4 dan **Simpan sebagai PDF** dari browser. SQLite telah diuji untuk demo, belum untuk beban produksi perusahaan atau LAN lintas perangkat fisik.
