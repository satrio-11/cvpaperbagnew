# Pengujian manual ISCP

Gunakan database simulasi dan lampiran berlabel contoh. Jalankan demo dari PowerShell, lalu buka `http://localhost:8000`. Siapkan profil browser terpisah untuk setiap akun yang diuji bersamaan. [Persiapan dan akun demo](PANDUAN-DEMO.md#akun-demo-lokal).

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\Start-Demo.ps1
```

## Pemeriksaan lintas bagian

| Skenario | Langkah manual | Hasil yang diharapkan |
|---|---|---|
| Hak akses | Masuk sebagai Penjualan, Produksi, dan Gudang. Coba buka halaman yang hanya boleh diakses bagian lain. | Tiap akun hanya bisa membuka halaman sesuai izin. |
| Ready Stock | Buat pesanan ambil sendiri, catat pelunasan, sahkan, lalu terbitkan otorisasi pengambilan. Gudang cetak dokumen dan konfirmasi jumlah keluar. | Pesanan masuk alokasi setelah disahkan. Stok berkurang saat barang keluar. Nomor otorisasi tetap saat dicetak ulang. |
| Custom | Buat draf, minta jadwal, lalu konfirmasi sebagai Kepala Produksi. Simpan bukti desain, status persetujuan, dan DP. Terbitkan SPK. | Jadwal dari versi yang disetujui terpakai pada SPK. Jumlah bahan sesuai target dan BOM. |
| Serah terima bahan | Gudang menyiapkan dokumen, mengeluarkan 20 lembar, lalu Operator menerima 18 dan menyusulkan 2 lembar. | Dua lembar masih transit setelah penerimaan pertama. Stok Gudang berkurang sekali saat pengeluaran. Tahap awal dapat dimulai setelah bahan wajib diterima. |
| Produksi dan QC | Pada SPK baru, catat hasil potong/cetak bila dipakai. Setorkan hasil finishing pelipat, finishing penali, dan sebelum packing ke QC. Ajukan satu rework, lalu serahkan hasil final. | Tiga titik wajib tampil di antrean QC. Rework mengacu ke setoran gagal. Gudang mencatat penerimaan sebelum stok bertambah. |
| Pengadaan dan Restock | Ajukan kebutuhan bahan, setujui PO, lalu terima sebagian. Buat SPK Restock dan terima hasil lulus ke Gudang. | Sisa PO tetap terbuka. Hanya jumlah bahan diterima atau hasil Restock yang diterima masuk stok. |
| Pengiriman | Buat dua surat jalan untuk satu pesanan, lalu unggah bukti penerimaan per surat jalan. | Pesanan lunas selesai setelah kedua penerimaan tercatat. Ongkir dibebankan sekali. |
| Katalog dan tampilan | Buka katalog, ubah filter, periksa foto, lalu buka PDF. Ulangi di desktop dan ponsel. | Daftar dan PDF sesuai filter. Tombol utama, informasi harga, dan kontrol ukuran tulisan terbaca. |

Catat tanggal, branch, browser, peran, nomor dokumen, hasil aktual, dan status setiap skenario. Tulis langkah reproduksi saat menemukan masalah. [Matriks dan hasil terdahulu](MATRIKS-PENGUJIAN.md).

## Regresi pengembang

```powershell
php artisan test --compact
php scripts/lint-views.php
npm.cmd run check
php scripts/concurrency-check.php
php scripts/verify-integration-migration.php
```

PHPUnit memakai SQLite di memori. Pemeriksaan konkurensi dan migrasi membuat database sementara di `artifacts/`.

Skrip regresi browser memakai server fixture tersendiri. Penanda `ISCP_AUTOMATED_TEST` tersedia di `http://127.0.0.1:8010/__iscp-test` saat fixture aktif.

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File scripts/Start-AutomatedTests.ps1 -Port 8010
```

Dari terminal kedua, setel `BROWSER_BASE_URL` ke alamat fixture dan `CHROME_PATH` bila browser berada di lokasi khusus. Jalankan `node scripts/browser-e2e.mjs`, lalu `php scripts/verify-browser-e2e.php`. Untuk `npm.cmd run test:integration`, siapkan snapshot dan foto di database serta penyimpanan fixture yang sama. Skrip itu mencatat harga dan opname pada fixture uji.