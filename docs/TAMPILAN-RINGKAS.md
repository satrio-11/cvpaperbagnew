# Tampilan aplikasi yang lebih mudah dibaca

Buka http://127.0.0.1:8000/login untuk mencoba tampilan aplikasi.

## Perubahan

- Sidebar biru tua dengan menu aktif kuning dan halaman masuk dengan ilustrasi paper bag.
- Tombol **A− / A+** menyediakan pilihan 16, 18, 20, dan 22 px dengan ukuran awal 18 px. Browser menyimpan pilihan saat berpindah halaman dan masuk kembali.
- Jadwal produksi menampilkan tabel pada ruang yang lebar dan kartu berlabel ketika layar sempit atau tulisan diperbesar.
- Ringkasan penjualan menampilkan grafik aktivitas dan pekerjaan yang perlu perhatian di atas daftar pesanan terbaru.
- Dokumen cetak dan katalog PDF menggunakan warna hijau dan teks lebih jelas. Ukuran cetak disesuaikan dengan kertas A4, terpisah dari pilihan ukuran tulisan pada aplikasi.

## Pemeriksaan

Arsip pemeriksaan tampilan versi 26 Desember 2026:

- Pemeriksaan kompilasi 78 Blade view lulus.
- PHPUnit lulus: **76 pengujian, 1.190 assertion**.
- Pemeriksaan browser pada ukuran 1366×768, 1920×1080, dan 390×844 mencakup 183 tampilan untuk sembilan peran dan login. Bukti ukuran tulisan standar: [readable-workspace-18.json](affa-test-results/readable-workspace-18.json).
- Pengulangan 183 pemeriksaan pada tulisan 22 px juga lulus: [readable-workspace-22.json](affa-test-results/readable-workspace-22.json). Total 366 pemeriksaan tampilan pada dua ukuran tulisan.
- Pemeriksaan tambahan 62 kasus, termasuk filter, navigasi ponsel, dan PDF, lulus tanpa kesalahan browser maupun masalah tata letak: [readable-smoke.json](affa-test-results/readable-smoke.json).
- Ukuran tulisan tersimpan setelah navigasi; modal, Escape dan pengembalian fokus, validasi, status penyimpanan, serta notifikasi diperiksa melalui browser.
- Empat alur transaksi lintas peran lulus: Ready Stock, Custom termasuk lima tahap produksi dan QC, restock, serta pembayaran sementara/pembatalan/refund. Bukti: [readable-e2e.json](affa-test-results/readable-e2e.json).
- Server demo utama merespons 200 pada login dengan aset desain baru, sementara halaman contoh merespons 404.

Pengujian transaksi memakai database fixture terisolasi. Pemeriksaan ini bukan sertifikasi aksesibilitas atau pengujian langsung dengan pengguna lanjut usia. Uji Katalon dan perangkat fisik tidak dijalankan ulang untuk perubahan ini.

## Menjalankan pemeriksaan browser

Jalankan `scripts/Start-AutomatedTests.ps1 -Port 8011`, atur `BROWSER_BASE_URL=http://127.0.0.1:8011` dan `CHROME_PATH` ke lokasi Edge/Chrome, lalu jalankan `node scripts/browser-workspace.mjs`. Gunakan `BROWSER_READING_SIZE=22` untuk mengulang pemeriksaan pada ukuran terbesar. Jalankan kedua ukuran secara bergiliran karena skrip menggunakan port browser yang sama.

Jika browser masih menampilkan gaya lama, tekan **Ctrl+F5**. Halaman contoh tidak diperlukan lagi; gunakan halaman aplikasi sesungguhnya setelah login.
