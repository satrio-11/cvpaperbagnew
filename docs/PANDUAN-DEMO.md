# Menjalankan ISCP Paperbag Abadi

## Kebutuhan server

PHP 8.3+ (SQLite, PDO, Fileinfo, Mbstring, GD), Composer, browser modern. Node hanya diperlukan untuk skrip pengujian browser, bukan menjalankan aplikasi. Aset CSS/JS sudah lokal dan siap pakai.

```powershell
composer install
Copy-Item .env.example .env # hanya bila .env belum ada
php artisan key:generate   # hanya saat pemasangan awal
php artisan demo:setup
```

Di proyek yang sudah disiapkan, cukup jalankan:

```powershell
powershell -ExecutionPolicy Bypass -File .\Start-Demo.ps1
```

Buka `http://localhost:8000`. Skrip mengaktifkan **database/demo.sqlite**, menjalankan migrasi penambahan, lalu mengisi demo hanya jika belum pernah diisi. Menjalankan ulang tidak mereset transaksi pengguna. Tidak ada `migrate:fresh`, truncate, atau reset database aktif.

Alternatif tanpa skrip: atur `.env` dengan `APP_ENV=local`, `DEMO_MODE=true`, `DB_CONNECTION=sqlite`, `DB_DATABASE=database/demo.sqlite`; jalankan `php artisan config:clear`, `php artisan demo:setup`, lalu `php artisan serve --host=0.0.0.0 --port=8000 --no-reload`.

## Akun demo lokal

Kata sandi semua akun: **`PaperbagDemo!2026`**. Ini khusus simulasi lokal, bukan kredensial perusahaan.

| Email | Peran |
|---|---|
| sales@paperbag.test | Admin Penjualan |
| leader@paperbag.test | Pimpinan |
| production@paperbag.test | Kepala Produksi |
| operator@paperbag.test | Operator Produksi |
| qc@paperbag.test | Staf QC |
| warehouse@paperbag.test | Kepala Gudang |
| clerk@paperbag.test | Petugas Gudang |

Pilihan peran pada login hanya mengisi kredensial di lingkungan lokal dengan DEMO_MODE aktif. Pengguna tetap menekan Masuk. Gunakan profil browser berbeda atau perangkat berbeda agar tiap peran memiliki sesi sendiri.

## Demo melalui LAN

1. Satu laptop menjadi server; semua data SQLite dan lampiran tetap pada laptop itu.
2. Sambungkan perangkat ke Wi-Fi/hotspot tepercaya yang sama. Temukan IPv4 server melalui `ipconfig`.
3. Jalankan, misalnya `powershell -ExecutionPolicy Bypass -File .\Start-Demo.ps1 -ServerAddress 192.168.1.10 -Port 8000`.
4. Laptop lain membuka `http://192.168.1.10:8000`, lalu masuk dengan akun peran masing-masing. Tidak perlu PHP/database pada laptop klien.
5. Jika Windows Firewall meminta izin, izinkan port untuk jaringan privat yang dipakai demo. Skrip tidak mengubah firewall otomatis.
6. Muat ulang halaman setelah peran lain menyimpan perubahan. Tidak memerlukan websocket/queue worker.

Aset menggunakan alamat request; tidak ditulis khusus ke 127.0.0.1. `SESSION_DOMAIN=null`. Jangan memindahkan SQLite ke folder network share. Jika Wi-Fi kampus memakai client isolation, gunakan hotspot sendiri atau jaringan yang mengizinkan koneksi antarperangkat. Uji LAN lintas perangkat belum dilakukan di lingkungan pengembangan ini; pengujian browser memakai localhost dengan akun berbeda.

## Data latihan bawaan

Semua harga, kontak, alamat, bukti, dan logo adalah simulasi. PNG kesepakatan demo diberi penanda SIMULASI, bukan bukti persetujuan nyata.

- Ready Stock Kraft: fisik 200, alokasi 100, tersedia 100. Pesanan Toko Laras sudah lunas dan disahkan; Petugas Gudang dapat menyerahkan 100 untuk mencapai fisik 100, alokasi 0.
- Custom Nusantara: 500 pcs × Rp4.000, DP Rp1.000.000, desain v1 disepakati, satu SPK dengan kebutuhan 520 lembar Kraft. Bahan awal 300; PO 250 sudah diterima 240 baik/10 gagal. Saldo Kraft 540; kewajiban PO masih 10.
- Studio Ruang: contoh QC tahap 190 lolos/10 gagal yang memerlukan rework.
- Sampel QC rusak permanen: 20 diajukan, 18 lolos, 2 ditetapkan rusak oleh Kepala Produksi; tersedia untuk latihan penerimaan hasil parsial dan sisa kebutuhan.
- Bloom Florist: pembayaran tercatat namun belum diverifikasi.
- Roti Senja: contoh pesanan selesai serta draf Custom baru.
- Event: pembayaran nyata simulasi sudah diverifikasi tetapi stok tidak mencukupi untuk pengesahan.
- Goodie bag revisi: versi desain berubah sebelum SPK; bukti versi lama dipertahankan, versi baru belum disepakati.

Data draf dapat dipakai untuk latihan; transaksi baru dari UI menggunakan logika yang sama. Jumlah transaksi demo awal tidak dimaksudkan sebagai penjualan historis perusahaan.

## Skenario lengkap A / B / C

**A, Ready Stock.** Buat pesanan Kraft 100 pcs. Catat pembayaran Rp250.000, verifikasi lalu sahkan. Stok fisik tetap 200, alokasi menjadi 100. Gudang menyerahkan 100; stok fisik menjadi 100 dan pesanan selesai. Alternatif: batalkan sebelum pengeluaran, kemudian catat dan verifikasi refund.

**B, Custom.** Buat Custom 500 pcs sesuai spesifikasi Nusantara; catat satu bukti lengkap serta desain final, DP Rp1.000.000, verifikasi, sahkan. Kepala Produksi menerbitkan SPK 500 dengan kebutuhan Kraft 520 lembar. Kepala Gudang membuat PO 250; penerimaan 240 baik/10 ditolak membuat saldo 540. Retur 10 ditolak tidak mengubah saldo layak. Serahkan 520 → saldo 20. Operator menjalankan tiap tahap; Staf QC memeriksa 480 lolos/20 gagal pada satu tahap. Operator rework 20 dan mengajukan ulang; QC meloloskan 20. Lolos unik tahap = 500. Selesaikan semua tahap dan final. Gudang menerima 500 produk Custom, seluruhnya teralokasi pada pesanan asal. Terima sisa 15 lembar → saldo 35; Operator mencatat konsumsi 505. Setelah SPK tuntas dan pelunasan Rp1.000.000 diverifikasi, Gudang menyerahkan 500. Tagihan nol, stok item Custom nol. PO masih menyisakan kewajiban 10 sampai supplier mengganti atau Kepala Gudang menutup dengan alasan resmi.

**C, Restock.** Setelah A, stok tersedia 100, minimum 120, target 200, tidak ada restock terbuka: saran 100 pcs. Kepala Gudang membuat kebutuhan restock; Produksi menerbitkan SPK tanpa pelanggan, menentukan bahan, menjalankan tahap dan QC. Gudang menerima 100 baik → Ready Stock menjadi 200. Siapkan saldo/pengadaan bahan terpisah agar tidak mengubah rekonsiliasi skenario B.

Skrip `scripts/browser-e2e.mjs` menguji A/B/C tersebut melalui formulir browser pada salinan database terpisah. Lihat HASIL-UJI untuk hasil aktual.

## Backup dan pemulihan

Hentikan input pengguna saat membuat backup supaya lampiran cocok dengan snapshot database.

```powershell
php artisan demo:backup
php artisan demo:restore demo-YYYYMMDD-HHMMSS-xxxx
```

Backup tersimpan di `storage/app/backups/` dan menggunakan SQLite `VACUUM INTO`, bukan menyalin file database ketika WAL masih aktif. Lampiran privat dan checksum SHA-256 disertakan.

Restore memverifikasi checksum dan integritas SQLite, lalu menulis **database baru** bernama `database/restore-....sqlite` dan **folder lampiran baru** di `storage/app/restores/`. Database aktif tidak ditimpa. Untuk memakai hasil restore, hentikan server, salin nilai `DB_DATABASE` dan `PRIVATE_STORAGE_PATH` yang dicetak perintah ke `.env`, jalankan `php artisan config:clear`, lalu `php artisan serve`. Jangan memakai Start-Demo.ps1 untuk restore karena skrip itu memilih demo.sqlite.

## Database operasional kosong

Gunakan `.env.example`, `DEMO_MODE=false`, dan `database/database.sqlite` yang terpisah. Pastikan berkas SQLite ada, jalankan `php artisan migrate`, lalu `php artisan app:create-leader email@perusahaan --name="Nama Pimpinan"`. Kata sandi dimasukkan tersembunyi di terminal.

Pimpinan mengisi identitas, akun/peran, kebijakan dan harga produk; Gudang mengisi supplier/bahan/saldo awal; Penjualan mengisi pelanggan; Kepala Produksi mengisi BOM produk melalui katalog. Jangan menjalankan DemoSeeder pada database operasional. Kredensial, .env, database, dan lampiran privat tidak di-commit.
