# Hasil pengujian BOM dan integrasi ISCP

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
| Proyek Katalon | Validasi struktur 16 test case, 14 suite, satu koleksi, dua profil dan delapan objek lulus. Parser Groovy memproses 18 berkas. Eksekusi suite di Katalon Studio/KRE **Blocked**, aplikasi belum ditemukan pada pemeriksaan instalasi. |

Artefak utama ada pada `artifacts/browser-e2e-result.json`, `browser-e2e-database.json`, `browser-shipping-result.json`, `browser-workspace-result.json`, `browser-smoke.json` serta `concurrency-mysql-result.json` dan `concurrency-sqlite-result.json`. Langkah dan hasil per fitur ada pada [matriks pengujian](MATRICS-PENGUJIAN.md). Riwayat kegagalan selama pengembangan ada pada [daftar bug](DAFTAR-BUG-DAN-PERBAIKAN.md).

## Migrasi dan data kerja

Cadangan MySQL, SQLite demo, dan lampiran privat dibuat di `storage/app/backups/bom-katalon-20261221-131701/`. Dump MySQL dipulihkan dan migrasi dicoba pada salinan sebelum diterapkan ke database lokal. Data aktif sebelum dan sesudah mencakup 17 pesanan, lima SPK, enam baris BOM, 17 pembayaran, 26 mutasi stok, agregat fisik 5.548,2 dan agregat alokasi 795. SQLite demo juga berhasil dimigrasikan. Semua simulasi yang menulis transaksi memakai SQLite terpisah atau MySQL uji khusus.

Halaman login pada aplikasi kerja LAN merespons HTTP 200. URL penanda lingkungan pengujian merespons HTTP 404 pada aplikasi kerja dan tersedia pada server uji.

Migrasi `2026_12_21_000060_add_material_planning_standards.php` menambah lima atribut pada `items`, `boms`, `orders`, dan `material_requirements`. Basis BOM serta rincian penggunaan historis tetap dapat dibaca. [Schema aktual](schema-aktual.json)

## Batas cakupan

Pencocokan spesifikasi Custom menggunakan enam atribut yang dicatat Kepala Produksi. Produk dengan standar belum lengkap atau lebih dari satu kecocokan perlu ditinjau manual. Kebutuhan kertas berasal dari rasio pemakaian yang disusun berdasarkan pola potong aktual. Optimasi pola potong otomatis belum tersedia. Laporan menyediakan CSV yang bisa dibuka di Excel. Ekspor XLSX asli belum tersedia. Suite Katalon melalui LAN fisik belum dijalankan.
