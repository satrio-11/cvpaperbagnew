# Audit & Rencana Pengembangan Lanjutan (Branch `dody`)

Tanggal: 26 Desember 2026  
Basis branch: `origin/main` (`5561ea2`, termasuk `docs/ISCP_PERT12_FINAL_2026-12-22.drawio`)  
Referensi dokumen: `docs/HASIL-SISTEM-ISCP.txt`, `docs/RANCANGAN-SISTEM.md`, `docs/AUDIT-DAN-ASUMSI.md`, `docs/HASIL-UJI.md`, `docs/HASIL-PENGUJIAN.md`, `docs/MATRICS-PENGUJIAN.md`, serta perbandingan catatan diskusi dosen (`origin/affa`).

## 1. Ringkasan Posisi Saat Ini

Aplikasi pada `origin/main` sudah memiliki fondasi transaksi yang kuat (Laravel 12, transaksi atomik, token idempotensi UUID, lock stok, 9 peran, BOM & rekomendasi bahan SPK, pengiriman & ongkos kirim, serta PDF katalog). Namun, hasil diskusi dosen dan audit kode menunjukkan beberapa celah kontrol fisik/bukti, jadwal lintas bagian, kelengkapan ekspor/analitik, antarmuka pengguna, dan data produk yang masih bersifat simulasi (6 produk dummy).

Branch `dody` dipisahkan dari `main` dan `affa` agar pengembangan fitur, penyempurnaan UI/UX, dan migrasi ke data asli `https://taskainmurah.com/` dapat dievaluasi tanpa bertabrakan dengan pembaruan rekan tim.

## 2. Analisis Perubahan Fungsional & Kontrol Bisnis (Saran Dosen + Audit)

| Prioritas | Area / Referensi | Kondisi Saat Ini di `main` | Perubahan yang Diperlukan |
|---|---|---|---|
| **P0** | Otorisasi & bukti pickup (`Warehouse::ship()`, `Order::pendingReceipts()`) | Pesanan `pickup` langsung selesai setelah barang keluar dan lunas tanpa `waktu_kirim` maupun bukti serah terima tertulis/terverifikasi. | Pisahkan keluar fisik dari kelengkapan bukti pengambilan: buat dokumen **Otorisasi Pengambilan** dari Penjualan serta pencatatan **Bukti Serah Terima Pengambilan** (nama pengambil, kontak/identitas, waktu, jumlah, lampiran opsional) sebelum pesanan berstatus `Selesai`. |
| **P0** | Dokumen persetujuan desain (`DocumentController::show()`) | `agreements` menyimpan `proof_path` dan `design_path`, tetapi belum ada generator dokumen A4 persetujuan desain + spesifikasi + ruang tanda tangan. | Tambahkan jenis dokumen `agreement` pada `DocumentController::show()` yang memuat spesifikasi versi aktif, gambar desain, tenggat, dan ruang tanda tangan pelanggan & perusahaan; pastikan revisi versi baru tidak sah memakai bukti lama. |
| **P0** | Konfirmasi transfer bahan dua pihak (`Warehouse::issueMaterial()`) | Penyerahan bahan oleh Gudang langsung menaikkan `issued` dan membuat SPK berstatus `ready` tanpa konfirmasi penerimaan akun Produksi/Operator. | Tambahkan entitas/status transfer bahan dua pihak (`material_transfers`: `issued` oleh Gudang → `received` / `discrepancy` oleh Produksi/Operator) beserta pencatatan selisih penerimaan. |
| **P1** | Kiriman gagal sampai sebelum diterima (`sales/show.blade.php`, `Warehouse.php`) | Tercatat di `HASIL-UJI.md`: form retur (`warehouse.customer-return`) hanya aktif jika `!$shipment->awaiting_receipt`. | Tambahkan aksi **Kiriman Gagal / Retur Balik ke Gudang** untuk surat jalan berstatus `Dikirim` agar stok fisik & reservasi kembali konsisten sebelum Penjualan mengirim ulang atau membatalkan/refund. |
| **P1** | Penjadwalan produksi lintas bagian (`ProductionController`, `SalesController`) | SPK memiliki `start_date` dan `due_date`, tetapi belum ada tampilan antrean jadwal bersama (Custom + Restock) sebelum SPK diterbitkan dan belum ada tanggal kesiapan bahan (`material_due_date`). | Sediakan jadwal rencana/antrean produksi bersama yang terbaca di Penjualan (saat penawaran/draf) dan Gudang (`material_due_date`), serta fitur *reschedule* berizin dengan alasan dan audit. |
| **P1** | Log hasil harian Operator (`Stage`, `Production.php`) | Operator memulai tahap dan mengirim pengajuan ke QC, tetapi belum ada catatan output & jam kerja harian per operator. | Tambahkan `stage_daily_logs` (tanggal, operator, jam mulai/selesai, jumlah selesai hari itu, kendala) yang terhubung ke kapasitas pengajuan QC sambil tetap mempertahankan QC bertahap & QC final wajib. |
| **P1** | Ekspor Excel asli `.xlsx` (`ReportController`, `MATRICS-PENGUJIAN.md`) | Tercatat di `MATRICS-PENGUJIAN.md` (*Not Run / belum tersedia*): aplikasi hanya menghasilkan CSV dan cetak HTML. | Tambahkan dukungan `export=xlsx` di `ReportController` memakai OpenXML ringan berbasis `ZipArchive` (ekstensi `zip` aktif) dengan mempertahankan CSV dan cetak PDF. |
| **P1** | Estimasi HPP BOM & margin kotor (`AUDIT-DAN-ASUMSI.md`) | BOM belum menampilkan estimasi HPP karena master bahan baku (`items`) belum menyimpan standar biaya bahan (`cost_price`). | Tambahkan `cost_price` pada `items` untuk menghitung estimasi HPP di menu BOM & SPK (khusus peran berizin; sembunyikan dari Operator/QC/Petugas Gudang) serta margin kotor di Laporan Pimpinan/Asisten. |
| **P1** | Multi-kategori & berat produk (`items`, `TaskainMurahSeeder`) | `items` hanya punya `kind` tanpa `category` dan `weight_kg`, sementara data asli `taskainmurah.com` terbagi atas Tas Kertas, Box & Kemasan, dan Spunbond/Furing dengan berat per pcs. | Tambahkan kolom `category`, `weight_kg`, `verification_status`, dan `source_url` pada `items`, serta command `php artisan app:seed-real` yang dapat dijalankan pada **MySQL** maupun SQLite. |
| **P2** | Konsistensi dokumen (`RANCANGAN-SISTEM.md`) | Tabel status di `RANCANGAN-SISTEM.md` masih menulis Surat Jalan *"Diterima setelah dikonfirmasi Gudang"*, padahal kode aktual memakai konfirmasi Admin Penjualan. | Sinkronkan seluruh dokumen (`RANCANGAN-SISTEM.md`, `HASIL-SISTEM-ISCP.txt`, `AUDIT-DAN-ASUMSI.md`, `MATRICS-PENGUJIAN.md`, `schema-aktual.json`, `ERD-detail.mmd`) dengan implementasi aktual. |

## 3. Analisis Perubahan Tampilan (UI/UX)

Audit langsung pada `resources/views/` dan `public/assets/app.css`:

1. **Dashboard Pimpinan & Asisten (`resources/views/management-dashboard.blade.php`):**
   - Saat ini hanya menampilkan 1 tabel ringkas 3 baris (`pendingPurchases`, `approvedPurchases`, `activeWorks`) dan 4 tombol tautan laporan, jauh lebih minim dibanding `dashboard.blade.php`.
   - **Perubahan:** Ubah menjadi dashboard eksekutif dengan 4 kartu KPI (omzet bulan ini, piutang berjalan, PO/pengadaan terbuka, SPK aktif & bahan kritis), grafik penjualan 7 hari memakai `.bar-chart`, antrean keputusan, dan riwayat aktivitas lintas modul.
2. **Katalog Produk (`resources/views/master/catalog.blade.php`, `MasterController::catalog`):**
   - Saat ini hanya memfilter `Semua produk` / `Stok tersedia` dengan `paginate(9)`. Dengan **107 produk unik** dari `taskainmurah.com`, pencarian akan berat jika tidak dikelompokkan.
   - **Perubahan:** Tambahkan filter **Kategori** (`Tas Kertas`, `Box & Kemasan`, `Spunbond / Furing`), pilihan **Urutkan** (`Nama A–Z`, `Harga Termurah`, `Harga Termahal`, `Stok Terbanyak`), pagination `12`/`18`, tampilan dimensi & berat (`kg`), serta ilustrasi SVG yang membedakan Box dan Spunbond saat foto belum diunggah.
3. **Master Data & Persediaan (`master/index.blade.php`, `warehouse/inventory.blade.php`):**
   - `MasterController::index()` saat ini hanya mencari kolom `name` (sehingga pencarian kode produk gagal seperti dicatat di `DAFTAR-BUG-DAN-PERBAIKAN.md`).
   - **Perubahan:** Cari `name` **dan** `code`, serta tambahkan filter `category` pada Master Produk/Bahan dan Persediaan.
4. **Detail SPK (`resources/views/production/show.blade.php`):**
   - Halaman detail SPK menumpuk spesifikasi, tabel rekonsiliasi bahan, akordion, bahan tambahan, dan seluruh tahap QC dalam satu aliran vertikal panjang.
   - **Perubahan:** Tambahkan *stepper* visual progres tahapan di bagian atas dan pengelompokan tab/sub-bagian (`Jadwal & Bahan`, `Progres Harian & Tahap QC`, `Penyelesaian`).
5. **Form Pesanan (`resources/views/sales/create.blade.php`):**
   - Pada mode Custom, field spesifikasi masih memakai default statis Paperbag (`Kraft Paper`, `150 gsm`, `Tali kertas pilin`).
   - **Perubahan:** Tambahkan preset kategori (`Tas Kertas`, `Box & Kardus`, `Tas Kain Spunbond`), tampilkan estimasi total berat (`kg`), dan tampilkan estimasi jadwal antrean produksi pada Ringkasan Tagihan.
6. **Perbaikan Detail Teknis CSS & Layout (`layouts/app.blade.php`, `public/assets/app.css`, `auth/login.blade.php`):**
   - Perbaiki typo huruf Cyrillic pada class `brand-isсp` → `brand-iscp`.
   - Jadikan titik indikator ikon lonceng notifikasi di topbar dinamis (hanya tampil bila ada prioritas aktif).
   - Segarkan teks halaman login agar mencerminkan lini Paperbag, Box Kemasan, dan Tas Kain Spunbond (`TasKainMurah.com` / `CV Paperbag Abadi`).
