# Tampilan aplikasi yang lebih mudah dibaca

Desain krem dan hijau tua yang dipilih pengguna sudah diterapkan melalui tata letak bersama aplikasi. Buka http://127.0.0.1:8000/login. Halaman `/contoh-tampilan` beserta aset, dokumentasi, dan gambar contoh lamanya sudah dihapus; alamat tersebut mengembalikan 404.

## Perubahan

- Sidebar putih dengan penanda menu aktif hijau, latar krem, dan tombol utama hijau tua.
- Tulisan utama 18 px. Tombol **A− / A+** menyediakan pilihan 18, 20, dan 22 px. Pilihan tersimpan pada browser yang sama dan berlaku saat berpindah halaman maupun masuk kembali. Jika penyimpanan browser diblokir, tombol tetap bekerja pada halaman aktif.
- Tombol aksi besar, label dan informasi pendukung lebih jelas, kolom isian lebih tinggi, serta kontrol pencarian dan filter dengan tinggi yang seragam.
- Ringkasan penjualan menempatkan pesanan terbaru bersama pekerjaan yang perlu perhatian. Grafik tetap tersedia di bawahnya.
- Formulir, daftar, detail transaksi, katalog, persediaan, jadwal produksi, serah terima, laporan, pengaturan, login, serta halaman kesalahan memakai tema yang sama untuk sembilan peran.
- Dokumen cetak dan katalog PDF menggunakan warna hijau dan teks lebih jelas. Ukuran cetak disesuaikan dengan kertas A4, terpisah dari pilihan ukuran tulisan pada aplikasi.

## Pemeriksaan

Pada 26 Desember 2026:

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
