# Hasil pengujian ISCP

Hasil terbaru untuk revisi satrio ada di [Perubahan Satrio](PERUBAHAN-SATRIO.md#temuan-teknis-dan-hasil-aktual). Catatan uji penyerahan sebelumnya ada di [riwayat pengujian](riwayat/HASIL-UJI.md). Angka di halaman ini berasal dari versi terdahulu.

## Hasil aktual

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
| Proyek Katalon | Proyek ISCP dibuka di Katalon Studio 11.8.0. Studio mengindeks 39 entitas yang terdiri dari 16 test case, 14 suite, satu koleksi dan delapan objek. Kedua profil terbaca dan keyword dikompilasi oleh Studio. Eksekusi GUI memakai Chrome dan profil Lokal. Rincian eksekusi ada di bawah. |

Artefak utama ada pada `artifacts/browser-e2e-result.json`, `browser-e2e-database.json`, `browser-shipping-result.json`, `browser-workspace-result.json`, `browser-smoke.json` serta `concurrency-mysql-result.json` dan `concurrency-sqlite-result.json`. Langkah dan hasil per fitur ada pada [matriks pengujian](MATRICS-PENGUJIAN.md). Riwayat kegagalan selama pengembangan ada pada [daftar bug](DAFTAR-BUG-DAN-PERBAIKAN.md).

## Eksekusi GUI Katalon Studio 11.8.0

Executable Studio ditemukan melalui Start Menu dan proses Windows di `%USERPROFILE%\.katalon\packages\KS-11.8.0\katalon.exe`. Studio menunjukkan Trial Enterprise aktif. Percobaan console dengan `katalonc.exe` keluar dengan kode 2 sebelum eksekusi case karena aktivasi KRE memerlukan kredensial online atau lisensi offline. GUI Studio menjadi jalur yang dipakai. [Lisensi Runtime Engine](https://docs.katalon.com/katalon-studio/execute-tests/katalon-runtime-engine/get-started-with-katalon-runtime-engine)

| Putaran | Cakupan | Hasil aktual | Bukti lokal |
|---|---|---|---|
| TS01 awal | Login gagal, login berhasil, logout, dan akses sembilan peran | 1 Passed | JUnit TS01 (`katalon/Reports/20261221_192648/TS01_Autentikasi_dan_Hak_Akses/20261221_192649/JUnit_Report.xml`) |
| Koleksi pertama | 14 suite, 16 kasus unik, 20 eksekusi termasuk pengulangan pada suite regresi | 13 Passed, 3 Failed, 4 Error, 0 Incomplete, 0 Skipped | Laporan koleksi (`katalon/Reports/20261221_193538/Koleksi_ISCP_Lokal/20261221_193538/index.html`) |
| Uji ulang sebelum refresh | 8 eksekusi. Studio masih memakai hasil kompilasi keyword sebelum perbaikan | 2 Passed, 2 Failed, 4 Error | JUnit sebelum refresh (`katalon/Reports/20261221_195504/TS00_Verifikasi_Katalon_11_8/20261221_195504/JUnit_Report.xml`) |
| Uji ulang setelah refresh | 7 kasus dari eksekusi yang bermasalah dan 1 regresi penutupan SPK Restock | **7 Passed**, 1 Error pada logout sebelum tahap produksi Restock kedua | JUnit uji ulang pertama (`katalon/Reports/20261221_200845/TS00_Verifikasi_Katalon_11_8/20261221_200845/JUnit_Report.xml`) |
| Uji ulang logout dan Restock | Akses sembilan peran, mutasi dan penutupan SPK, serta Restock berikutnya pada fixture yang sama | **3 Passed**, 0 Failed, 0 Error | JUnit uji ulang akhir (`katalon/Reports/20261221_235627/TS00_Verifikasi_Restock_11_8/20261221_235627/JUnit_Report.xml`) |

**Hasil gabungan** 16 dari 16 kasus unik memiliki hasil Passed. Angka ini menggabungkan koleksi pertama dan uji ulang setelah refresh. Laporan koleksi pertama tetap menunjukkan kegagalan awal. Suite uji ulang dibuat sementara untuk mendiagnosis hasil tanpa mengubah koleksi utama.

Pengujian memakai profil **Lokal** dengan penanda `ISCP_AUTOMATED_TEST` pada `http://127.0.0.1:8010/__iscp-test`. Putaran koleksi dan pengujian ulang memakai fixture SQLite terpisah yang dibuat launcher. Runtime GUI tidak menggunakan database kerja MySQL. Profil **LAN** terbaca di Studio dan disediakan untuk server uji pada jaringan lokal.

Pemeriksaan ulang pada SQLite uji menemukan SPK `SPK-2612-LDNGP` dan `SPK-2612-LE4VR` berstatus selesai. Gudang menerima 8 pcs pada masing-masing SPK dan saldo produk `KS-RESTOCK` mencapai 16 pcs. Laporan JUnit dan HTML tersimpan lokal di `katalon/Reports/`.

## Migrasi dan data kerja

Cadangan MySQL, SQLite demo, dan lampiran privat dibuat di `storage/app/backups/bom-katalon-20261221-131701/`. Dump MySQL dipulihkan dan migrasi dicoba pada salinan sebelum diterapkan ke database lokal. Data aktif sebelum dan sesudah mencakup 17 pesanan, lima SPK, enam baris BOM, 17 pembayaran, 26 mutasi stok, agregat fisik 5.548,2 dan agregat alokasi 795. SQLite demo juga berhasil dimigrasikan. Semua simulasi yang menulis transaksi memakai SQLite terpisah atau MySQL uji khusus.

Halaman login pada aplikasi kerja LAN merespons HTTP 200. URL penanda lingkungan pengujian merespons HTTP 404 pada aplikasi kerja dan tersedia pada server uji.

Migrasi `2026_12_21_000060_add_material_planning_standards.php` menambah lima atribut pada `items`, `boms`, `orders`, dan `material_requirements`. Basis BOM serta rincian penggunaan historis tetap dapat dibaca. [Schema aktual](schema-aktual.json)

## Batas cakupan

Pencocokan spesifikasi Custom menggunakan enam atribut yang dicatat Kepala Produksi. Produk dengan standar belum lengkap atau lebih dari satu kecocokan perlu ditinjau manual. Kebutuhan kertas berasal dari rasio pemakaian yang disusun berdasarkan pola potong aktual. Optimasi pola potong otomatis belum tersedia. Laporan menyediakan CSV yang bisa dibuka di Excel. Ekspor XLSX asli belum tersedia. Suite Katalon melalui LAN fisik belum dijalankan.

## Pembaruan implementasi branch affa — 26 Desember 2026

Katalog kini mempunyai preview/import idempotent, status verifikasi harga/opname, 109 referensi produk dan pengambilan foto lokal opt-in. Pada demo terpisah tersedia 51 foto produk; 58 URL lain adalah placeholder sumber. Harga dan saldo demo tetap simulasi.

Custom baru memakai slot tentatif yang dikonfirmasi Kepala Produksi sebelum kesepakatan; jadwal disimpan bersama versi desain dan menjadi tanggal SPK. Transfer bahan membedakan persiapan, pengeluaran dan penerimaan akun Produksi. Pengambilan pelanggan menunggu bukti; output QC final menunggu dokumen Produksi dan penerimaan Gudang sebelum stok bertambah. Log harian terhubung ke pengajuan QC agar jumlah tidak dihitung dua kali. Dokumen baru mendukung A4/PDF dan akses per peran.

Pengujian baru: 76 tes Laravel / 1.190 asersi lulus pada SQLite, 72 Blade terkompilasi, browser Edge lintas peran dan tiga ukuran layar, 14 pemeriksaan integritas E2E, lima simulasi konkurensi serta migrasi/rollback/backup-restore SQLite lulus. MySQL, LAN fisik dan eksekusi Katalon belum diuji ulang. Keyword Katalon disesuaikan; hasil lama bukan hasil baru.

Rincian implementasi, bukti dan fitur yang masih terbatas ada di [AFFA-HASIL-PENGEMBANGAN.md](riwayat/AFFA-HASIL-PENGEMBANGAN.md). Cara menjalankan dan skenario terbaru ada di [AFFA-PANDUAN-JALANKAN.md](AFFA-PANDUAN-JALANKAN.md). ERD/schema dihasilkan dari demo yang sudah dimigrasikan; Draw.io teman tidak diubah. Stock aktual, harga resmi, kapasitas dan SOP bukti tetap perlu validasi perusahaan.

## Tampilan ruang kerja dan katalog pada 27 Desember 2026

27 Desember 2026. Pemeriksaan mencakup tampilan ruang kerja, pengaturan ukuran tulisan, dan katalog demo.

| Pemeriksaan | Hasil |
|---|---|
| Laravel | 79 tes dan 1.251 asersi lulus |
| Blade | 81 tampilan lulus kompilasi dan lint |
| Tampilan utama | Halaman masuk, ringkasan, jadwal, katalog, dan pembuatan pesanan diperiksa di Edge pada desktop dan ponsel. Pengaturan huruf bekerja dari bawah formulir masuk dan dari panel navigasi, termasuk pada lebar 320 piksel. |
| Data demo lokal | 109 produk aktif, 9 pesanan, dan 4 jadwal terbaca dari database demo. |

[Langkah menjalankan pengujian](PANDUAN-JALANKAN-TESTING.md).
