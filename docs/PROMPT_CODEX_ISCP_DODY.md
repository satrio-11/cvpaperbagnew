# Prompt Codex Pengembangan ISCP (`satrio-11/cvpaperbagnew` · Branch `dody`)

Salin seluruh prompt di dalam blok di bawah ini untuk dijalankan di Codex pada repositori `https://github.com/satrio-11/cvpaperbagnew`.

```markdown
Kamu adalah Senior Full-Stack Laravel Engineer & UI/UX Designer. Kerjakan pengembangan lanjutan repositori `https://github.com/satrio-11/cvpaperbagnew` (Laravel 12, PHP 8.3, Blade + `public/assets/app.css` + `public/assets/app.js`, tanpa CDN/Vite wajib).

Di repositori pada branch `dody` sudah tersedia file referensi hasil audit & data asli yang harus kamu baca terlebih dahulu:
- `docs/DODY-AUDIT.md` (analisis masukan dosen, bug/celah sistem, & perbaikan UI/UX)
- `docs/DODY-CATALOG-IMPORT.md` (ringkasan data asli `taskainmurah.com`)
- `docs/data/taskainmurah-dody-catalog.json` (107 produk unik lengkap dengan harga, dimensi, berat, kategori, dan URL foto)
- Dokumen existing: `docs/HASIL-SISTEM-ISCP.txt`, `docs/RANCANGAN-SISTEM.md`, `docs/AUDIT-DAN-ASUMSI.md`, `docs/HASIL-UJI.md`, `docs/MATRICS-PENGUJIAN.md`.

====================================================================
1. ATURAN GIT & BRANCH GITHUB (WAJIB DIPATUHI)
====================================================================
- JANGAN PERNAH mengubah, commit, atau push ke branch `main` maupun `affa`.
- Langkah pertama sebelum mengedit file apa pun:
  1. Jalankan `git fetch origin`.
  2. Pastikan kamu berada di branch `dody` yang sudah up-to-date terhadap `origin/dody` (atau bila membuat baru dari `origin/main`, jangan hapus dokumen `docs/DODY-*` dan `docs/data/taskainmurah-dody-catalog.*`):
     `git checkout dody` (dan cek `git status` bersih sebelum mulai).
- Pastikan seluruh pekerjaan di-commit rapi di branch `dody`, lolos semua verifikasi, lalu push ke GitHub:
  `git push -u origin dody`
- Di laporan akhir, tampilkan `git diff --stat origin/main...dody` serta perbandingan fitur dengan `origin/main` dan `origin/affa`.

====================================================================
2. TARGET PERUBAHAN FUNGSIONAL (MASUKAN DOSEN & AUDIT)
====================================================================
Pertahankan transaksi atomik, token idempotensi UUID, lock stok, dan Gate server di `Access.php` / `AppServiceProvider.php`, lalu implementasikan peningkatan berikut:

A. Bukti Pengambilan (Pickup), Dokumen Persetujuan Desain, & Retur Kiriman Gagal
1. **Otorisasi & bukti pengambilan (`ambil sendiri` / `pickup`):**
   - Pisahkan keluar fisik dari kelengkapan bukti serah terima pengambilan pada `Warehouse::ship()` dan `Order::pendingReceipts()`.
   - Sediakan dokumen cetak **Otorisasi Pengambilan** dari Penjualan serta pencatatan **Bukti Serah Terima Pengambilan** (nama pengambil, kontak/identitas, waktu serah terima, catatan, upload bukti opsional) sebelum pesanan berstatus `Selesai`.
2. **Dokumen persetujuan desain (`DocumentController::show()`):**
   - Tambahkan jenis dokumen cetak A4 `agreement` yang menampilkan spesifikasi Custom versi aktif, gambar desain, tenggat, dan ruang tanda tangan pelanggan serta perusahaan.
   - Pastikan revisi baru tidak dapat disahkan menggunakan bukti versi lama.
3. **Kiriman gagal sampai / retur ekspedisi sebelum diterima pelanggan (`HASIL-UJI.md`):**
   - Tambahkan aksi di `WarehouseController` & `Warehouse.php` untuk surat jalan berstatus `Dikirim` (sebelum dikonfirmasi diterima pelanggan) agar Gudang dapat mencatat **Pengiriman Gagal / Retur Balik ke Gudang** (alasan wajib + token idempotensi), mengembalikan stok fisik & alokasi secara atomik, mencatat ledger & audit, serta membiarkan Penjualan mengirim ulang atau membatalkan/refund.

B. Penjadwalan Lintas Bagian, Transfer Bahan Dua Pihak, & Log Harian Operator
1. **Konfirmasi transfer bahan dua pihak (`Warehouse::issueMaterial()` & `issueAddition()`):**
   - Tambahkan tabel/entitas `material_transfers` yang mencatat penyerahan fisik dari Gudang (`issued`) dan konfirmasi penerimaan oleh akun Produksi/Operator (`received` / `discrepancy` dengan selisih bila jumlah diterima != keluar).
   - Kurangi stok Gudang saat penyerahan fisik Gudang; nyatakan kesiapan bahan SPK (`ready`) setelah bahan awal dikonfirmasi diterima Produksi (jaga kompatibilitas test existing atau perbarui skenario test dengan jelas).
2. **Jadwal produksi lintas divisi:**
   - Tambahkan jadwal rencana/antrean produksi (`production_schedules` / atribut jadwal di `production_requests` & `work_orders` + halaman/panel **Jadwal Produksi Bersama** untuk Custom & Restock) sehingga:
     - Penjualan melihat perkiraan antrean mulai–selesai saat menyusun draf/penawaran.
     - Gudang melihat `material_due_date` (tanggal wajib bahan siap) untuk mencegah keterlambatan pengadaan.
     - Kepala Produksi dapat menjadwalkan dan melakukan *reschedule* dengan alasan dan audit.
3. **Log progres harian Operator (`stage_daily_logs`):**
   - Tambahkan pencatatan output harian per operator/tahap (tanggal, jam mulai/selesai, jumlah selesai hari itu, kendala) yang terhubung ke kapasitas pengajuan QC, sambil mempertahankan QC bertahap dan QC final wajib.

C. Multi-Kategori, Berat Satuan, Estimasi HPP BOM, & Ekspor Excel (`.xlsx`)
1. Buat migrasi aditif pada tabel `items`:
   - `category` (`string(60)`, nullable, indexed)
   - `weight_kg` (`decimal(8, 3)`, nullable)
   - `cost_price` (`unsignedBigInteger`, default `0`)
   - `verification_status` (`string(24)`, default `'verified'`)
   - `source_url` (`string(255)`, nullable)
2. **Estimasi HPP pada BOM & Laporan Margin:**
   - Tampilkan estimasi biaya bahan per pcs pada `master/bom.blade.php` & detail SPK (hanya untuk peran berizin; sembunyikan dari Operator, QC, dan Petugas Gudang).
   - Tampilkan estimasi HPP & proyeksi margin kotor pada Laporan Penjualan untuk `Pimpinan` dan `Asisten Pimpinan`.
3. **Ekspor Laporan Excel Asli (`.xlsx`) (`MATRICS-PENGUJIAN.md`):**
   - Tambahkan `export=xlsx` di `ReportController` menggunakan generator OpenXML `.xlsx` berbasis `ZipArchive` (ekstensi `zip` aktif di PHP 8.3; tetap pertahankan `export=csv` dan `print=1`). Tambahkan tombol **Ekspor Excel (.xlsx)** di `resources/views/reports.blade.php`.

====================================================================
3. PERUBAHAN TAMPILAN / UI/UX (`resources/views/` & `public/assets/`)
====================================================================
Pertahankan desain bersih & responsif (1366×768, 1920×1080, 390×844) tanpa ketergantungan CDN/Vite:
1. **Dashboard Pimpinan & Asisten (`resources/views/management-dashboard.blade.php` & `DashboardController`):**
   - Ganti tabel 3-baris yang terlalu polos menjadi dashboard eksekutif: 4 kartu KPI (omzet bulan ini, piutang berjalan, PO/pengadaan aktif, SPK aktif & bahan kritis), grafik penjualan 7 hari memakai `.bar-chart`, daftar prioritas persetujuan, dan riwayat aktivitas lintas modul.
2. **Katalog (`resources/views/master/catalog.blade.php`), Master (`master/index.blade.php`), & Persediaan (`warehouse/inventory.blade.php`):**
   - Tambahkan filter **Kategori** (`Tas Kertas`, `Box & Kemasan`, `Spunbond / Furing`), opsi **Urutkan** (Nama A–Z, Harga Termurah, Harga Termahal, Stok Terbanyak), pagination `12` atau `18` item, tampilan dimensi & berat (`kg`), dan foto produk.
   - Perbarui `components/bag.blade.php` (atau komponen visual produk) agar item `Box & Kemasan` dan `Spunbond / Furing` yang belum memiliki foto menampilkan ilustrasi box/tote spunbond yang sesuai.
   - Perbaiki `MasterController::index()` agar mencari `name` **dan** `code`, serta dukung filter `category` pada Master & Persediaan.
3. **Detail SPK (`resources/views/production/show.blade.php`):**
   - Tambahkan *stepper* visual progres tahapan di bagian atas dan kelompokkan panel/tab (`Jadwal & Bahan`, `Progres Harian & Tahap QC`, `Penyelesaian`) agar mudah dipindai tanpa scroll terlalu panjang.
4. **Form Pesanan (`resources/views/sales/create.blade.php`):**
   - Pada mode Custom, tambahkan preset kategori (`Tas Kertas`, `Box & Kardus`, `Tas Kain Spunbond`) yang menyesuaikan default spesifikasi (tidak terkunci hanya `Kraft Paper`), serta tampilkan estimasi total berat (`kg`) dan estimasi jadwal produksi pada Ringkasan Tagihan.
5. **Perbaikan Detail UI:**
   - Perbaiki typo huruf Cyrillic pada `brand-isсp` → `brand-iscp` di `resources/views/layouts/app.blade.php` dan `public/assets/app.css`.
   - Jadikan titik notifikasi ikon lonceng di topbar (`app.blade.php`) dinamis sesuai jumlah prioritas aktif.
   - Perbarui copywriting halaman login (`resources/views/auth/login.blade.php`) untuk lini Paperbag, Box Kemasan, dan Tas Kain Spunbond sambil tetap mempertahankan selector test (`#demo-role`, `data-testid="login-email"`, `data-testid="login-password"`, `data-testid="login-submit"`).

====================================================================
4. SEEDER DATA ASLI DARI `docs/data/taskainmurah-dody-catalog.json`
====================================================================
Buat `database/seeders/TaskainMurahSeeder.php` dan command Artisan `php artisan app:seed-real` yang idempoten serta dapat berjalan di **MySQL** maupun **SQLite** (pertahankan `DemoSeeder` untuk test/demo SQLite lama agar tes eksisting tetap lulus):
1. Isi identitas perusahaan di `settings` dari `company_profile` di `docs/data/taskainmurah-dody-catalog.json`.
2. Buat 4 supplier nyata (`PT Kertas Nusantara`, `CV Sumber Kemasan Jogja`, `Supplier Kain Spunbond Nusantara`, `Percetakan & Laminasi Sleman`) dan 12 bahan baku nyata (`BB-KRF-125`, `BB-KRF-150`, `BB-AP-210`, `BB-AC-260`, `BB-DPX-250`, `BB-EFL-01`, `BB-SPB-75`, `BB-TAL-KR`, `BB-TAL-KU`, `BB-LAM-01`, `BB-LEM-01`, `BB-MIK-01`) lengkap dengan `cost_price`, `minimum`, `target`, dan saldo awal `SALDO-AWAL-REAL`.
3. Impor seluruh **107 produk** dari `docs/data/taskainmurah-dody-catalog.json` menggunakan `suggested_code`, `name`, `category`, `price_idr`, `dimensions`, `weight_kg`, `suggested_material`, `suggested_color`, `source_url`, dan `active_default` (`Tas Kertas A1` berharga 0 tetap `active=false` & `verification_status='staging'`), serta beri saldo awal simulasi Ready Stock yang wajar (`SALDO-AWAL-REAL`) dan BOM dasar untuk seri utama (`TB`, `AP`, `AS`, `ASR`, `DOS`, `BOX`, `FURING`).
4. Buat command opsional `php artisan app:fetch-product-photos` yang (jika internet tersedia) mengunduh gambar `image_url` ke `storage/app/private/product-photos/` dan meresize maks `1600×1600` pakai GD agar lolos validasi `MasterController` dan tampil di Katalog + PDF (bila offline, aplikasi tetap berjalan lancar memakai ilustrasi SVG).

====================================================================
5. DOKUMENTASI, VERIFIKASI, & PUSH KE BRANCH `dody`
====================================================================
1. Sinkronkan `docs/RANCANGAN-SISTEM.md` (termasuk perbaiki keterangan status Surat Jalan agar cocok dengan Admin Penjualan), `docs/HASIL-SISTEM-ISCP.txt`, `docs/AUDIT-DAN-ASUMSI.md`, `docs/MATRICS-PENGUJIAN.md`, serta regenerasi `docs/schema-aktual.json` & `docs/ERD-detail.mmd` (`php scripts/schema-docs.php`).
2. Tambahkan Feature Tests untuk seluruh fitur baru & regresi.
3. Jalankan dan pastikan semua lulus:
   - `php artisan test --compact`
   - `php scripts/lint-views.php`
   - `node --check public/assets/app.js`
   - `php artisan app:seed-real` (pada database uji terpisah)
4. Periksa `git status` agar `.env`, `database/*.sqlite`, dan `artifacts/` tidak ikut ter-commit.
5. Commit di branch `dody` dan jalankan `git push -u origin dody`.
6. Akhiri laporan dengan `git diff --stat origin/main...dody`, perbandingan dengan `origin/main` dan `origin/affa`, serta seluruh hasil pengujian aktual.
```
