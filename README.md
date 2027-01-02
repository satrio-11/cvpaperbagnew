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

Dokumentasi:

- [Panduan pengujian manual](docs/pengujian/README.md) · [Matriks manual](docs/pengujian/MATRIKS-MANUAL.md) · [Hasil pengujian](docs/HASIL-PENGUJIAN.md)
- Laporan lengkap sistem, layanan, fitur, kebutuhan fungsional, dan alur · [Word](docs/LAPORAN-SISTEM-ISCP.docx) · [Markdown](docs/LAPORAN-SISTEM-ISCP.md)
- SRS, kebutuhan fungsional dan nonfungsional · [Word](docs/SRS-CV-Paperbag-Abadi.docx)
- SKPL, DFD, ERD, kamus data, dan model antarmuka · [Word](docs/SKPL-CV-Paperbag-Abadi.docx)
- Laporan ISCP Modul Penjualan, Satrio Lintang Permono · [Word](docs/LAPORAN-ISCP-Satrio-Penjualan.docx) · [Diagram](docs/diagram/ISCP-Penjualan-Satrio.drawio)
- [Diagram kelompok](docs/diagram/ISCP-Kelompok.drawio) · [Pembagian tugas laporan ISCP](docs/PEMBAGIAN-TUGAS-LAPORAN-ISCP.md)
- [Panduan demo, akun, LAN, backup/pemulihan](docs/PANDUAN-DEMO.md) · [Alur penyerahan final](docs/ALUR-PENYERAHAN-FINAL.md) · [QC tiga titik](docs/QC-TIGA-TITIK.md)
- [Kebutuhan fungsional, role, status, DFD dan ERD](docs/RANCANGAN-SISTEM.md)
- [Pemetaan Tabel Database, Penelusuran Gudang & Kamus Data SKPL](docs/KAMUS-DATA-DAN-PEMETAAN-TABEL.md)
- [ERD seluruh kolom](docs/ERD-detail.mmd) · [Schema aktual JSON](docs/schema-aktual.json)
- [Audit, asumsi dan batas implementasi](docs/AUDIT-DAN-ASUMSI.md) · [Hasil pengembangan tim](docs/HASIL-PENGEMBANGAN-TIM.md)

```powershell
php artisan test --compact
php scripts/lint-views.php
php scripts/concurrency-check.php
node --check public/assets/app.js
```

`php artisan demo:backup` membuat snapshot SQLite dan lampiran. `php artisan demo:restore NAMA-FOLDER-BACKUP` memulihkan ke berkas baru tanpa menimpa database aktif. Tidak ada reset atau push GitHub otomatis.

Katalog demo memuat 109 produk Tas Kain Murah, 51 gambar dari katalog sumber, serta harga dan stok simulasi. Produk tanpa gambar diberi keterangan di katalog. Dokumen memakai cetak A4 dan **Simpan sebagai PDF** dari browser. SQLite telah diuji untuk demo, belum untuk beban produksi perusahaan atau LAN lintas perangkat fisik.
