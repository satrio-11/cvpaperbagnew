# Menjalankan pengujian ISCP

Untuk pengembangan integrasi tim, ikuti [pengujian dan fixture terbaru](PANDUAN-JALANKAN-TIM.md#pengujian-yang-aman). Skrip browser sudah mengikuti bukti penerimaan, jadwal Custom, transfer bahan dan serah hasil. [Hasil pengembangan tim](HASIL-PENGEMBANGAN-TIM.md) mencatat 76 tes / 1.190 asersi; angka historis di dokumen lain tidak menggantikan hasil ini.

Jalankan dari terminal PowerShell pada folder proyek. Gunakan PHP Laragon dengan ekstensi SQLite, Composer, Node.js, dan Chrome. Untuk suite Katalon, buka proyek melalui aplikasi Windows yang telah aktif.

## Laravel dan aset

```powershell
composer install
php artisan test --compact
php scripts/lint-views.php
npm.cmd run check
python scripts/check-katalon-project.py
```

Laravel memakai SQLite di memori dari konfigurasi PHPUnit. Skrip Blade mengompilasi view. JavaScript disajikan langsung dari `public/assets` dan diperiksa dengan `npm run check`.

## Server uji Chrome dan Katalon

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File scripts/Start-AutomatedTests.ps1 -Port 8010
```

Launcher menyiapkan SQLite, sesi, serta lampiran tersendiri. Server uji memakai port 8010. Untuk LAN, tambahkan `-ServerAddress` diikuti IP server uji, kemudian isi URL yang sama pada profil LAN Katalon. Buka `http://127.0.0.1:8010/__iscp-test` untuk memeriksa penanda `ISCP_AUTOMATED_TEST` pada profil Lokal. Gunakan terminal lain untuk tes berikut.

```powershell
$env:BROWSER_BASE_URL = 'http://127.0.0.1:8010'
node scripts/browser-e2e.mjs
php scripts/verify-browser-e2e.php
node scripts/browser-shipping.mjs
node scripts/browser-workspace.mjs
$env:BROWSER_STOCK_FIXTURE = '1'
node scripts/browser-smoke.mjs
```

Jalankan skrip secara berurutan. Skrip verifikasi dan smoke memeriksa saldo yang terbentuk dari E2E. Jika menjalankan lebih dari satu server untuk suite yang berbeda, jalankan browser dengan fixture terbaru dari `artifacts/browser-fixture.json`. Simpan hasil lama sebelum menyiapkan fixture baru jika diperlukan untuk laporan. Jalur Chrome dapat ditetapkan lewat `CHROME_PATH`.

## Katalon Studio

Gunakan [panduan membuka proyek dan menjalankan suite](README-KATALON.md). Di Studio 11.8.0 pilih folder `katalon` melalui **File → Open Project**. Pilih **Lokal** atau **LAN** sesuai alamat server uji. Untuk seluruh rangkaian, buka `Koleksi_ISCP_Lokal`, periksa kolom **Run with**, **Profile** dan **Run**, lalu klik **Execute** di editor koleksi. Verifikasi hasil di **Job Progress** dan `katalon/Reports/`. Lampirkan screenshot dan nomor transaksi pada [matriks pengujian](MATRICS-PENGUJIAN.md).
