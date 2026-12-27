# Hasil pengujian terbaru

27 Desember 2026. Pemeriksaan mencakup tampilan ruang kerja, pengaturan ukuran tulisan, dan katalog demo.

| Pemeriksaan | Hasil |
|---|---|
| Laravel | 79 tes dan 1.251 asersi lulus |
| Blade | 81 tampilan lulus kompilasi dan lint |
| Tampilan utama | Halaman masuk, ringkasan, jadwal, katalog, dan pembuatan pesanan diperiksa di Edge pada desktop dan ponsel. Pengaturan huruf bekerja dari bawah formulir masuk dan dari panel navigasi, termasuk pada lebar 320 piksel. |
| Data demo lokal | 109 produk aktif, 9 pesanan, dan 4 jadwal terbaca dari database demo. |

Jalankan `php artisan test --compact` dan `php scripts/lint-views.php` dari folder proyek.

Untuk pengujian browser, jalankan `powershell -NoProfile -ExecutionPolicy Bypass -File scripts/Start-AutomatedTests.ps1 -Port 8010` di terminal tersendiri. Di terminal lain, atur `$env:BROWSER_READING_SIZE = '22'` dan jalankan `node scripts/browser-workspace.mjs`. Atur `CHROME_PATH` ke lokasi Edge jika memakai Edge. Skrip browser memakai database pengujian terpisah dan menyimpan hasil mentah di `artifacts/`.
