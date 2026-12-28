# Menjalankan pengujian ISCP

Pengujian revisi satrio memakai skenario [yang dicatat pada laporan perubahan](PERUBAHAN-SATRIO.md). Skenario Affa tersedia di [panduan Affa](AFFA-PANDUAN-JALANKAN.md#pengujian-yang-aman).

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

Atur BROWSER_READING_SIZE untuk menguji ukuran tulisan lewat browser-workspace.

## Katalon Studio

Di Katalon Studio 11.8.0 untuk Windows, pilih **File → Open Project** lalu pilih folder `katalon` yang berisi [ISCP.prj](../katalon/ISCP.prj). Pada dialog kepercayaan, pilih **Trust Project** untuk folder proyek tersebut. Proyek berisi 16 test case, 14 test suite, satu koleksi berurutan, dua profil, objek antarmuka, keyword Groovy, tabel peran CSV, dan gambar bukti simulasi. [Panduan membuka proyek Katalon](https://docs.katalon.com/katalon-studio/manage-projects/manage-test-projects/open-a-test-project-in-katalon-studio)

1. Siapkan server seperti pada bagian [Server uji Chrome dan Katalon](#server-uji-chrome-dan-katalon).
2. Pilih profil **Lokal** untuk `http://127.0.0.1:8010`. Untuk laptop lain, pilih **LAN** dan isi `baseUrl` dengan alamat server uji. Koleksi memakai profil Lokal per suite. Untuk LAN, ubah profil setiap suite di editor koleksi. [Profil eksekusi Katalon](https://docs.katalon.com/katalon-studio/data-driven-testing/global-variables-and-execution-profile)
3. Buka **Test Suites → TS01_Autentikasi_dan_Hak_Akses**, lalu pilih **Run → Chrome**. Lanjutkan ke **TS12_End_To_End** atau **Koleksi_ISCP_Lokal**. Pilih mode berurutan agar hasil dari transaksi tiap suite mudah ditelusuri. [Panduan eksekusi suite](https://docs.katalon.com/katalon-studio/execute-tests/how-to-execute-test-cases)
4. Setelah **Job Progress** selesai, buka **Reports** atau **Log Viewer**. Laporan disimpan di `katalon/Reports/`. Screenshot kegagalan disimpan melalui keyword Katalon. Untuk mengulang dari data awal, hentikan server uji dan jalankan launcher lagi. Aplikasi membuat database dan folder lampiran uji baru.

Suite bekerja melalui UI Laravel, menggunakan nomor pesanan dan SPK yang diterbitkan. Sebelum membuka formulir, suite memeriksa penanda database pengujian pada URL yang dipilih. Akun berasal dari seeder demo dan pemilihan peran pada layar login.

Setelah mengubah keyword atau skrip dari editor di luar Studio, gunakan **Project → Refresh** sebelum menekan **Run**. Studio dapat memakai hasil kompilasi keyword dari eksekusi sebelumnya hingga proyek disegarkan.

Pada pengujian historis, Katalon Studio 11.8.0 ditemukan melalui Start Menu dan proses Windows, dengan executable di `%USERPROFILE%\.katalon\packages\KS-11.8.0\katalon.exe`. Trial Studio Enterprise aktif dan jalur GUI memakai lisensi tersebut. Percobaan dengan `katalonc.exe` berhenti dengan kode 2 pada aktivasi Runtime Engine karena belum ada kredensial KRE online atau lisensi offline yang valid. [Perbedaan lisensi GUI dan CLI](https://docs.katalon.com/katalon-studio/katalon-studio-enterprise-and-katalon-runtime-engine-license/katalon-runtime-engine-floating-license)

[Hasil eksekusi aktual dan bukti](HASIL-PENGUJIAN.md)
