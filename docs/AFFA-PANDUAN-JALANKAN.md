# Menjalankan dan mencoba pengembangan affa

Pembaruan 27 Desember 2026: [QC wajib pada tiga titik](QC-TIGA-TITIK.md), yaitu setoran finishing pelipat, setoran finishing penali, dan sebelum packing. Potong/cetak pada SPK baru cukup mencatat hasil.

## Demo lokal

Dari PowerShell di folder proyek:

```powershell
composer install
powershell -NoProfile -ExecutionPolicy Bypass -File .\Start-Demo.ps1
```

Buka `http://localhost:8000`. Launcher memakai `database/demo.sqlite`, bukan database operasional. Jika GD CLI belum aktif tetapi DLL tersedia, konfigurasi tambahan di `.tools/php-ini` dipakai hanya untuk proses demo/test beserta child process, tanpa menyunting php.ini global. `.env`/key dibuat hanya jika belum ada. Seeder aman dijalankan ulang dan tidak mereset transaksi pengguna.

Akun demo mengikuti panduan lama: `sales@paperbag.test`, `production@paperbag.test`, `operator@paperbag.test`, `qc@paperbag.test`, `warehouse@paperbag.test`, `clerk@paperbag.test`, `assistant@paperbag.test`, `leader@paperbag.test`, `admin@paperbag.test`. Kata sandi demo `PaperbagDemo!2026`. Akun dan kata sandi tersebut hanya untuk fixture/demo; bukan kredensial perusahaan.

Sembilan akun memakai database yang sama. Untuk melihat alur antarbagian secara bersamaan gunakan profil browser/incognito berbeda. Jangan memasukkan transaksi contoh sebagai data nyata.

## Katalog pada database development yang sudah disiapkan

Admin Sistem dapat membuka **Impor katalog**, membaca preview lalu mengonfirmasi. Alternatif CLI:

```powershell
php artisan catalog:import
php artisan catalog:import --apply --actor=9
php artisan catalog:photos --limit=109
php artisan catalog:photos --apply --actor=9 --limit=109
```

Ganti `9` dengan ID Admin Sistem aktif yang benar pada DB tujuan. Selalu periksa koneksi/environment sebelum `--apply`; pada database perusahaan lakukan backup dan review lebih dahulu. Tanpa `--apply`, importer katalog dan foto tidak menulis data; preview foto tidak mengakses jaringan. File JSON lain dapat diberikan sebagai argumen pertama `catalog:import`, dengan schema yang sama dan identitas URL sumber yang tervalidasi.

Impor katalog tidak memberikan stok atau harga resmi. Kepala Gudang mencatat opname melalui Persediaan, Asisten mencatat harga resmi melalui Pengaturan harga. Produk yang belum terverifikasi tetap terlihat di katalog tetapi tidak bisa dipesan. Harga kosong bukan gratis. `WEB-ID` adalah kode internal aplikasi, bukan SKU resmi perusahaan.

Pengambilan foto dilakukan hanya untuk sumber yang pengguna/perusahaan berhak gunakan. Foto disimpan di `storage/app/private/catalog-photos`; runtime tidak membutuhkan koneksi ke situs. Sebanyak 58 gambar di snapshot adalah placeholder sumber dan dilewati. Jika PHP melaporkan sertifikat CA tidak tersedia, konfigurasi `curl.cainfo` dengan bundle CA tepercaya; jangan mematikan verifikasi HTTPS. Komputer pada pekerjaan ini menggunakan bundle akar tepercaya Windows di `.tools/windows-trust.pem` yang tidak masuk Git.

## Skenario demonstrasi

1. **Ready Stock:** pilih produk yang harga/stoknya sudah disahkan atau produk demo berlabel simulasi. Buat 40 pcs, bayar penuh dan sahkan. Cetak BPB. Gudang keluarkan 25 pcs; status masih menunggu bukti. Penjualan unggah tanda terima simulasi yang jelas berlabel contoh. Keluarkan sisa 15 dan catat bukti kedua. Stok hanya turun 40, bukan turun lagi saat bukti diunggah.
2. **Custom:** buat draf lengkap. Buka Jadwal produksi, ajukan slot pada resource yang benar-benar tersedia. Kepala Produksi konfirmasi. Unggah gambar draf, cetak lembar persetujuan, lalu simpan bukti pelanggan sesuai versi. Catat DP, sahkan dan terbitkan SPK dengan tanggal slot. Jangan membuat resource semu untuk menghindari bentrok.
3. **Bahan:** Gudang menyiapkan dokumen STB tanpa mengurangi stok, lalu catat keluar. Operator yang ditugaskan menerima fisik. Terima 18 dari 20 untuk menunjukkan sisa dua masih transit. Lengkapi penerimaan dan kebutuhan lain; baru mulai tahap.
4. **Produksi dan hasil:** catat target/hasil baru harian. Ajukan hasil ke QC; inspeksi memakai akun QC. Rework memakai sumber gagal, bukan output baru. Setelah final lolos, Produksi terbitkan STH; Gudang menerima fisik dan stok bertambah. Realisasikan bahan/sisa sebelum tutup SPK.
5. **Restock:** Kepala Gudang membuat kebutuhan tanpa pelanggan. Kepala Produksi bisa menjadwalkannya pada resource yang sama dengan Custom untuk memperlihatkan konflik, atau resource lain yang sah. Lanjutkan SPK/QC/serah hasil dan penerimaan Gudang.

Selisih transit tetap terbuka sampai diselesaikan melalui keputusan yang sah; versi awal belum mempunyai wizard kehilangan. Jangan mengubah jumlah untuk sekadar membuat status hijau. SPK lama yang berlabel historis belum mempunyai bukti penerimaan baru.

## Pengujian yang aman

```powershell
php -d extension=gd vendor/phpunit/phpunit/phpunit --no-progress
php scripts/lint-views.php
npm.cmd run check
php scripts/concurrency-check.php
php scripts/verify-affa-migration.php
```

PHPUnit memakai SQLite di memori. Jika GD sudah aktif global, cukup jalankan `php artisan test --compact` agar tidak memuat modul dua kali. Skrip konkurensi dan migrasi membuat database disposable di `artifacts`; tidak menggunakan database kerja.

Untuk browser, jalankan server fixture pada terminal pertama:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File scripts/Start-AutomatedTests.ps1 -Port 8010
```

Terminal kedua:

```powershell
$env:CHROME_PATH = 'C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe'
node scripts/browser-e2e.mjs
php scripts/verify-browser-e2e.php
node scripts/browser-shipping.mjs
```

Jika Chrome tersedia, set `CHROME_PATH` ke Chrome. Client menolak server tanpa penanda `ISCP_AUTOMATED_TEST`. Jangan menjalankan skrip transaksi terhadap URL demo/kerja. Untuk pemeriksaan tambahan `npm.cmd run test:affa`, siapkan snapshot katalog pada **DB fixture dan storage fixture yang sama** melalui importer/foto terlebih dahulu; gunakan fixture baru untuk pengulangan karena skenario mencatat harga dan opname.

Artefak lokal lengkap ada di `artifacts/`; salinan hasil yang aman untuk tim ada di [affa-test-results](affa-test-results/). Hasil runtime terbaru dan batasnya ada di [AFFA-HASIL-PENGEMBANGAN.md](AFFA-HASIL-PENGEMBANGAN.md).

## Menyiapkan LAN kelompok

Gunakan satu server dan DB lokal server yang sama. `Start-Demo.ps1 -ServerAddress IP-SERVER -Port 8000` mengatur URL sesuai server. Laptop lain memakai browser dan akun berbeda melalui jaringan privat tepercaya. Jangan menyalin file SQLite ke shared folder atau membuka database per laptop. Pengaturan firewall jaringan privat dilakukan pengguna bila diperlukan. LAN fisik belum diverifikasi pada pekerjaan ini, sehingga keberhasilannya harus diuji di perangkat kelompok.
