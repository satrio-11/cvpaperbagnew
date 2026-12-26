# Contoh satu halaman: Ringkasan Penjualan

Pratinjau: `http://127.0.0.1:8000/contoh-tampilan`. Halaman dapat dibuka tanpa login dan memakai data ilustrasi tetap. Formulir contoh hanya menampilkan ringkasan di browser; tidak mencatat transaksi.

Desain ini berdiri sendiri. Layout, stylesheet, halaman dashboard dan proses bisnis aplikasi existing tidak diganti. Hanya satu route GET serta aset khusus pratinjau ditambahkan.

Pilihan desain:

- Latar krem dan permukaan putih dengan hijau tua sebagai warna utama; kartu ringkasan diberi aksen biru, kuning hangat dan hijau lembut. Judul panel serta jadwal memakai warna senada dan ungu lembut; teks tetap gelap agar mudah dibedakan.
- Teks utama 18 px dengan tombol pembesar hingga 22 px; browser tetap dapat melakukan zoom.
- Tombol utama minimal 50 px, label tertulis, jarak antaraksi dan fokus keyboard yang jelas.
- Tiga ringkasan sederhana, daftar pesanan, pencarian dan tindak lanjut yang dapat dipahami tanpa grafik.
- Status memakai kata-kata, bukan mengandalkan warna. Dialog bisa ditutup dengan Escape dan fokus kembali ke tombol pembuka.
- Menu ponsel dan susunan kartu menyesuaikan ruang layar.

Acuan: [W3C WAI: kebutuhan pengguna lanjut usia](https://www.w3.org/WAI/older-users/) dan [ukuran sasaran interaksi](https://www.w3.org/WAI/WCAG22/Understanding/target-size-minimum.html). Ini arah desain awal, bukan klaim audit atau sertifikasi aksesibilitas penuh; kenyamanannya tetap perlu dinilai pengguna.

Pemeriksaan aktual: view berhasil dikompilasi, URL merespons HTTP 200, serta 16 pemeriksaan browser Edge lulus. Ukuran layar: 1366x900, 1366x768, 1920x1080, 768x1024 dan 390x844. Pencarian, filter, pembesaran teks, menu, detail dan formulir contoh bekerja; tidak ada luapan halaman, error JavaScript atau permintaan POST.

[Screenshot desktop](affa-screenshots/comfort-preview-1366x900.png) · [hasil pemeriksaan](affa-test-results/comfort-preview.json).

Perubahan ke halaman lain menunggu penilaian atas contoh ini.
