# Hasil pengujian ISCP

Gunakan [pengujian manual](PANDUAN-JALANKAN-TESTING.md) untuk verifikasi lintas bagian. Ringkasan di bawah mencatat pengujian yang sudah dijalankan. [Riwayat pengujian terdahulu](riwayat/HASIL-UJI.md).

## Pemeriksaan struktur dan branch pada 28 Desember 2026

Laravel lulus 96 tes dengan 1.439 asersi dan 85 tampilan Blade berhasil dikompilasi. Sintaks JavaScript, lima skenario konkurensi, serta migrasi, rollback, dan pemulihan SQLite lulus. Preview impor mendeteksi 109 produk. Fixture baru tetap memuat data E2E. Login dan halaman kerja akun Penjualan, Produksi, dan Gudang terverifikasi melalui HTTP. Ketiga akun menerima HTTP 403 saat mencoba halaman di luar izinnya. Skrip browser headless berhenti karena sesi DevTools tidak merespons. Pembersihan ini tidak menambah migrasi atau mengubah database operasional.

## Hasil pengujian 21 Desember 2026

| Pemeriksaan | Hasil |
|---|---|
| Baseline Laravel | 56 tes, 987 asersi lulus sebelum perubahan. |
| Regresi Laravel | 59 tes, 1.034 asersi lulus. SQLite di memori. Mencakup validasi pesanan, pembayaran, alokasi, rekomendasi dan snapshot BOM, stok, produksi, QC, pengadaan, pengiriman, retur, laporan, hak akses, bukti, serta retry. |
| Aset | 64 view Blade dapat dikompilasi. Pemeriksaan sintaks aset JavaScript dan skrip browser lulus. Frontend disajikan langsung dari `public/assets`. |
| Chrome end-to-end | Empat skenario lulus. Ready Stock selesai melalui pengambilan. Custom 500 pcs melewati rekomendasi bahan, PO, lima tahap, rework, pelunasan, hingga diterima. Restock menghasilkan stok kembali 200 pcs. Bukti dan refund diverifikasi terpisah. Semua 14 pemeriksaan integritas saldo lulus. |
| Chrome pengiriman | Ekspedisi dua surat jalan lulus. Satu konfirmasi menyisakan pesanan **Dikirim**. Kedua penerimaan menyelesaikan pesanan. |
| Chrome antarmuka | 144 tampilan pada sembilan akun dan halaman login. Ukuran 1366 × 768, 1920 × 1080, dan 390 × 844. Uji tambahan 62 pemeriksaan smoke, tanpa error atau luapan layout yang terdeteksi. Rencana bahan juga diperiksa pada 1366 dan 390 px. |
| Dokumen | Chrome menghasilkan katalog PDF. Teks berkas hasil filter dapat diekstrak dan memuat nama perusahaan, kode serta nama produk. Isi nota, surat jalan dan CSV diperiksa di regresi Laravel. |
| Konkurensi | SQLite dan MySQL uji lulus tiga simulasi proses paralel. Persaingan stok menerima satu pesanan, rekomendasi pengadaan ganda menghasilkan satu pengajuan, dan penerbitan SPK paralel menghasilkan satu SPK dengan satu kebutuhan bahan. |

Artefak utama ada pada `artifacts/browser-e2e-result.json`, `browser-e2e-database.json`, `browser-shipping-result.json`, `browser-workspace-result.json`, `browser-smoke.json` serta `concurrency-mysql-result.json` dan `concurrency-sqlite-result.json`. Langkah dan hasil per fitur ada pada [matriks pengujian](MATRICS-PENGUJIAN.md). Riwayat kegagalan selama pengembangan ada pada [daftar bug](DAFTAR-BUG-DAN-PERBAIKAN.md).

## Migrasi dan data kerja

Cadangan MySQL, SQLite demo, dan lampiran privat dibuat sebelum migrasi. Dump MySQL dipulihkan dan migrasi dicoba pada salinan sebelum diterapkan ke database lokal. Data aktif sebelum dan sesudah mencakup 17 pesanan, lima SPK, enam baris BOM, 17 pembayaran, 26 mutasi stok, agregat fisik 5.548,2 dan agregat alokasi 795. SQLite demo juga berhasil dimigrasikan. Semua simulasi yang menulis transaksi memakai SQLite terpisah atau MySQL uji khusus.

Halaman login pada aplikasi kerja LAN merespons HTTP 200. URL penanda lingkungan pengujian merespons HTTP 404 pada aplikasi kerja dan tersedia pada server uji.

Migrasi `2026_12_21_000060_add_material_planning_standards.php` menambah lima atribut pada `items`, `boms`, `orders`, dan `material_requirements`. Basis BOM serta rincian penggunaan historis tetap dapat dibaca. [Schema aktual](schema-aktual.json)

## Batas cakupan

Pencocokan spesifikasi Custom menggunakan enam atribut yang dicatat Kepala Produksi. Produk dengan standar belum lengkap atau lebih dari satu kecocokan perlu ditinjau manual. Kebutuhan kertas berasal dari rasio pemakaian yang disusun berdasarkan pola potong aktual. Optimasi pola potong otomatis belum tersedia. Laporan menyediakan CSV yang bisa dibuka di Excel. Ekspor XLSX asli belum tersedia.

## Pembaruan implementasi integrasi tim — 26 Desember 2026

Katalog kini mempunyai preview/import idempotent, status verifikasi harga/opname, 109 referensi produk dan pengambilan foto lokal opt-in. Pada demo terpisah tersedia 51 foto produk; 58 URL lain adalah placeholder sumber. Harga dan saldo demo tetap simulasi.

Custom baru memakai slot tentatif yang dikonfirmasi Kepala Produksi sebelum kesepakatan; jadwal disimpan bersama versi desain dan menjadi tanggal SPK. Transfer bahan membedakan persiapan, pengeluaran dan penerimaan akun Produksi. Pengambilan pelanggan menunggu bukti; output QC final menunggu dokumen Produksi dan penerimaan Gudang sebelum stok bertambah. Log harian terhubung ke pengajuan QC agar jumlah tidak dihitung dua kali. Dokumen baru mendukung A4/PDF dan akses per peran.

Pengujian baru: 76 tes Laravel / 1.190 asersi lulus pada SQLite, 72 Blade terkompilasi, browser Edge lintas peran dan tiga ukuran layar, 14 pemeriksaan integritas E2E, lima simulasi konkurensi serta migrasi/rollback/backup-restore SQLite lulus. MySQL dan LAN fisik belum diuji ulang pada versi tersebut.

Rincian implementasi, bukti dan fitur yang masih terbatas ada di [HASIL-PENGEMBANGAN-TIM.md](riwayat/HASIL-PENGEMBANGAN-TIM.md). Skenario lintas bagian tersedia di [panduan demo](PANDUAN-DEMO.md). ERD/schema dihasilkan dari demo yang sudah dimigrasikan; Draw.io teman tidak diubah. Stock aktual, harga resmi, kapasitas dan SOP bukti tetap perlu validasi perusahaan.

## Tampilan ruang kerja dan katalog pada 27 Desember 2026

27 Desember 2026. Pemeriksaan mencakup tampilan ruang kerja, pengaturan ukuran tulisan, dan katalog demo.

| Pemeriksaan | Hasil |
|---|---|
| Laravel | 79 tes dan 1.251 asersi lulus |
| Blade | 81 tampilan lulus kompilasi dan lint |
| Tampilan utama | Halaman masuk, ringkasan, jadwal, katalog, dan pembuatan pesanan diperiksa di Edge pada desktop dan ponsel. Pengaturan huruf bekerja dari bawah formulir masuk dan dari panel navigasi, termasuk pada lebar 320 piksel. |
| Data demo lokal | 109 produk aktif, 9 pesanan, dan 4 jadwal terbaca dari database demo. |

[Langkah menjalankan pengujian](PANDUAN-JALANKAN-TESTING.md).
