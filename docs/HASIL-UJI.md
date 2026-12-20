# Hasil pengujian aktual

## Rekomendasi pembelian, batas stok, dan antarmuka 20 Desember 2026

| Pemeriksaan | Hasil |
|---|---|
| Baseline | 43 tes Laravel lulus dengan 625 asersi sebelum perubahan. |
| Regresi Laravel | 46 tes lulus dengan 709 asersi. Kasus A–F mencakup batas 0, stok rendah dan tepat minimum, stok aman dengan kekurangan SPK, PO terlambat dan ditutup, permintaan ditolak, penerimaan parsial, retur, serta restock produk. Hak akses, presisi, audit, dan pengajuan ulang diuji di server. |
| Blade dan JavaScript | 51 view lulus kompilasi dan lint. Pemeriksaan sintaks skrip aplikasi dan browser lulus. |
| Chrome smoke | 51 pemeriksaan pada sembilan peran. Sampel mencakup login, dashboard, Penjualan, QC, detail SPK, laporan persediaan, pengadaan, daftar stok rendah, kartu stok, dan formulir rekomendasi. Layar Gudang diperiksa pada 1366 × 768, 768 × 1024, 320 × 720, 360 × 780, dan 390 × 844. Tidak ditemukan error JavaScript, respons HTTP 500, filter tidak sejajar, atau halaman melebar. |
| Chrome end-to-end | Empat alur lulus pada salinan SQLite. Alur mencakup Ready Stock, Custom dengan PO parsial dan QC ulang, Restock, serta pembayaran sementara dan refund oleh Admin Penjualan. |
| Verifikasi saldo | 14 pemeriksaan lulus. Saldo akhir bahan 30 lembar, sisa PO 10 lembar, hasil QC final unik 500 pcs, Ready Stock kembali 200 pcs, saldo ledger dan alokasi cocok. |
| Konkurensi MySQL dan SQLite | Dua proses mencoba pengajuan terpisah dari saran 220 lembar yang sama. Satu permintaan tersimpan dan satu ditolak pada masing-masing database. Stok fisik bahan tetap 80. Uji alokasi juga lulus dengan satu konfirmasi dari dua pesanan terhadap stok fisik 200 pcs. |

Cadangan SQL, snapshot SQLite, dan lampiran privat tersimpan di `storage/app/backups/pengadaan-20261220-132110/`. Pengujian menulis ke salinan SQLite dan MySQL yang terpisah. Pembaruan tidak memerlukan migrasi. Screenshot pembanding dari regresi sebelumnya tersedia di `artifacts/pengadaan-before/`; tangkapan terbaru ada di `artifacts/`. Halaman rekomendasi dan filter stok rendah merupakan tampilan baru. Pemeriksaan memakai Chrome lokal, dan belum mencakup uji beban produksi, perangkat fisik kedua, atau LAN.

## Penyederhanaan pembayaran 20 Desember 2026

| Pemeriksaan | Hasil |
|---|---|
| Baseline sebelum perubahan | 41 tes lulus, 585 asersi. |
| Regresi Laravel | 43 tes lulus, 625 asersi. Termasuk bukti sementara, pembayaran kurang, referensi ganda, retry, stok habis saat catat & sahkan, serta refund setelah penyerahan parsial. |
| Blade dan JavaScript | 51 view Blade lulus pemeriksaan. Sintaks JavaScript aplikasi dan skrip browser lulus. |
| Chrome end-to-end | Empat skenario lulus. Ready Stock dicatat dan disahkan oleh Penjualan. DP dan pelunasan Custom dicatat langsung. Restock dan persetujuan PO tetap berjalan. Bukti sementara dikonfirmasi Penjualan dan refund dicatat terpisah. |
| Verifikasi database browser | 14 pemeriksaan lulus, termasuk rekonsiliasi bahan, QC final 500 pcs, ledger, reservasi, refund aktual, dan pembayaran lama yang tetap tertunda. |
| Chrome desktop dan seluler | 34 pemeriksaan lulus pada sembilan peran. Pemeriksaan mencakup menu pembayaran, filter, fokus dan tata letak hingga 320 px. |
| Salinan MySQL dari cadangan | Delapan pemeriksaan lulus, termasuk penolakan tindakan pembayaran Asisten, idempotensi, referensi ganda, saldo setelah refund, dan kesamaan seluruh baris pembayaran lama di salinan. |
| Konkurensi MySQL dan SQLite | Pada kedua database, dari stok fisik 200 pcs hanya satu dari dua transaksi memperoleh alokasi 150 pcs. Tersedia 50 pcs. |
| Pemeriksaan MySQL localhost | Dasbor dan laporan Pimpinan, riwayat baca Asisten, serta tindakan konfirmasi Penjualan dapat dibuka sesuai peran. Satu pembayaran tertunda dan tujuh pembayaran sah tetap sama seperti sebelum perubahan. |

Cadangan SQL MySQL, snapshot SQLite demo, dan lampiran privat disimpan lokal sebelum implementasi. Pembaruan memakai skema yang sudah ada. Pengujian transaksi memakai database terpisah. LAN antarpiranti fisik dan kesiapan beban produksi belum diuji.

## Konsistensi antarmuka 20 Desember 2026

| Pemeriksaan | Hasil |
|---|---|
| `php artisan test --compact` | 41 tes lulus dengan 585 asersi. |
| `php scripts/lint-views.php` | 50 view Blade lulus pemeriksaan. |
| `node --check public/assets/app.js` | Lulus. |
| `node scripts/browser-smoke.mjs` | 34 pemeriksaan pada sembilan peran dengan database demo SQLite. Termasuk tinggi kontrol filter, fokus pintasan pencarian, Reset pembayaran, pencarian ponsel, dan tata letak hingga 320 px. Pemeriksaan tidak menemukan overflow, kontrol yang tidak sejajar, error JavaScript, atau respons HTTP 500. |

Sampel visual Pembayaran diperiksa pada desktop dan ponsel. Screenshot pengujian berada di folder lokal `artifacts/`.

## Finalisasi 19 Desember 2026

| Pemeriksaan | Hasil |
|---|---|
| Baseline sebelum perubahan | 38 tes lulus, 526 asersi. |
| `php artisan test --compact` | **41 tes lulus, 585 asersi** pada SQLite terisolasi. Termasuk izin Pimpinan dan Asisten, usulan harga historis, kebijakan untuk pesanan baru, satu persetujuan pada permintaan pengadaan lama, bukti kesepakatan tunggal, QC ulang final dan verifikasi pembayaran. |
| Aset lokal dan Blade | Pemeriksaan sintaks JavaScript lulus. 48 view Blade lulus kompilasi dan lint. Frontend memakai aset statis dan Blade. |
| Migrasi SQLite | `demo:setup` menambah kolom finalisasi pada demo yang sudah ada. Seeder mendeteksi data lama dan mempertahankan transaksi. |
| Migrasi MySQL dari skema lama | SQL hasil cadangan dipulihkan ke database uji. Migrasi lulus sebelum diterapkan di localhost. Jumlah sebelum/sesudah tetap 10 pesanan, 8 pembayaran, 2 PO, 4 SPK, 7 pengajuan QC, 18 mutasi dan 9 pengguna. |
| Uji konkurensi | Lulus di SQLite dan pada salinan MySQL. Dari stok 200, satu permintaan mengalokasikan 150, satu ditolak. Fisik 200, alokasi 150, tersedia 50. |
| `node scripts/browser-e2e.mjs` | Ready Stock, Custom, dan Restock lulus di database demo terisolasi menggunakan Chrome headless. Peran pencatat dan pemeriksa berbeda. PO diputuskan Asisten dan pengiriman menunggu pelunasan. |
| `php scripts/verify-browser-e2e.php` | 11 pemeriksaan basis data lulus. Custom 500 pcs diserahkan dengan pembayaran Rp2.000.000, sisa kewajiban PO 10 lembar, saldo akhir bahan 30 lembar, dan Ready Stock 200 tanpa alokasi. Semua saldo cocok dengan ledger dan reservasi. |
| `node scripts/browser-smoke.mjs` | 23 pemeriksaan mencakup sembilan akun, viewport desktop dan seluler, menu seluler serta cetak laporan PDF. Error JavaScript, respons 500 dan overflow halaman tidak ditemukan di sampel yang diuji. |
| HTTP localhost dengan MySQL aktif | Dashboard Pimpinan, pembayaran dan harga Asisten, pengadaan, antrean Barang Masuk/Keluar/Retur serta riwayat QC berhasil dibuka sesuai akun. |

Uji browser berjalan melalui aplikasi lokal dengan database terisolasi. Akses dari ponsel dan laptop fisik kedua melalui jaringan LAN serta uji beban produksi masih perlu dilakukan di lokasi demo.

## Riwayat pengujian 16 Desember 2026

Lingkungan: Windows, PHP 8.3.16, Laravel 12.77.0, SQLite lokal/WAL, Google Chrome headless. Tidak dilakukan pengujian beban produksi atau koneksi antara dua laptop fisik.

| Pemeriksaan | Hasil akhir |
|---|---|
| `php artisan test --compact` | **32 tes lulus, 170 assertions**. Database test `:memory:`, terpisah dari demo/operasional. |
| `php scripts/lint-views.php` | **44 Blade view dikompilasi dan lolos PHP syntax check**. |
| `node --check public/assets/app.js` | Lulus. |
| `composer validate --no-check-publish` | Manifest valid. |
| `php scripts/concurrency-check.php` | **Lulus, dua proses PHP terpisah**: satu alokasi berhasil, satu ditolak karena stok. Fisik 200, alokasi 150, tersedia 50; tidak ada saldo negatif. |
| `node scripts/browser-smoke.mjs` | **13 pemeriksaan lulus**, tujuh role masuk, halaman operasional/form tersedia, mobile menu bekerja; tidak ada error JavaScript/HTTP 500 atau overflow halaman pada viewport yang diperiksa. |
| `node scripts/browser-e2e.mjs` | **A, B, C selesai lewat formulir browser**, berganti akun sesuai kewenangan; database salinan khusus pengujian. |
| `php scripts/verify-browser-e2e.php` | **11 invariant database lulus** setelah A/B/C, termasuk saldo ledger dan reservasi seluruh item. |
| Cetak PDF | Chrome berhasil membentuk `artifacts/laporan-demo.pdf` dan `artifacts/nota-demo.pdf` dari halaman cetak aktual. |
| `php artisan demo:setup` diulang | Data demo lama tidak direset/digandakan; seeder tambahan contoh rusak permanen juga memakai marker terpisah. |
| Backup/restore | Snapshot `VACUUM INTO` + lampiran + checksum; restore ke database/lampiran baru berhasil dan SQLite integrity_check menghasilkan `ok`. Database aktif tidak diganti. |

## Cakupan tes otomatis

Ready Stock: belum dibayar, pembayaran pending/ditolak, stok cukup/kurang, dua pesanan berebut stok, idempotensi pengesahan/pengeluaran, pembatalan dan pelepasan alokasi, refund/kelebihan uang, pengeluaran di atas alokasi, baris pesanan milik transaksi lain, revisi jumlah dan pilihan menunggu.

Custom: bukti tidak lengkap, kesepakatan aktif, DP kurang, pengesahan berulang, revisi draf dan berjalan, snapshot harga/alamat, penciptaan kebutuhan dan SPK, pemisahan stok Custom, penyerahan sebelum pelunasan, seluruh alur sampai selesai.

Produksi: kekurangan bahan, penyerahan parsial, QC sebagian/melebihi antrean, kapasitas tahap berikutnya, rework dan pengajuan ulang ganda, usulan/keputusan rusak, sisa kebutuhan setelah SPK kurang target, hasil belum QC final/diterima ulang, realisasi dan pengembalian bahan, Restock tanpa pelanggan, bahan pecahan tiga desimal.

Gudang: PO parsial, inbound QC gagal, retur supplier, pengganti, pengecualian nominal, retur pelanggan dan hasil inspeksi, opname dengan saldo berubah/di bawah alokasi, constraint stok nonnegatif, konsistensi ledger dan reservasi.

Akses/data: URL terlarang, akses SPK/desain Operator lain, bukti pembayaran/kesepakatan privat, data pribadi tidak tampil pada QC, unggahan PHP ditolak, jumlah produk pecahan ditolak, token lintas scope ditolak, laporan layar/CSV/nota konsisten dengan dataset.

## End-to-end browser dan saldo akhir

Pengujian memakai database `artifacts/browser-e2e-20261216173538.sqlite`; database demo utama tidak dipakai sebagai tempat transaksi pengujian ini. Data awal disalin konsisten dan diberi item produk/bahan khusus E2E.

1. **A**: pesanan 100 × Rp2.500. Pengesahan tanpa pembayaran ditolak. Pembayaran/verifikasi → sah → Gudang menyerahkan 100 → selesai.
2. **B**: Custom 500 × Rp4.000. Upload bukti/desain, DP Rp1.000.000, verifikasi, sah, terbitkan SPK 520 lembar. PO 250 diterima 240 lolos/10 ditolak; retur 10 gagal tidak menambah stok. Serahkan 520. Lima tahap QC dijalankan; tahap pertama 480 lolos/20 gagal, rework 20 dan QC ulang lolos. Lolos unik = 500, pengajuan termasuk ulang = 520. Gudang menerima 500 dan mengembalikan bahan 15; konsumsi 505. Penyerahan sebelum lunas ditolak. Pelunasan Rp1.000.000 → Gudang menyerahkan 500 → selesai.
3. **C**: Restock produk standar 100 dari stok 100, tanpa pelanggan. Bahan restock 104 dibeli/diterima tersendiri. Lima tahap QC, hasil 100 diterima, bahan direkonsiliasi, SPK ditutup.

| Invariant akhir | Nilai |
|---|---|
| Pesanan Ready Stock A | Selesai, diterima Rp250.000, diserahkan 100 pcs |
| Pesanan Custom B | Selesai, diterima Rp2.000.000, sisa tagihan Rp0, diserahkan 500 pcs |
| Item Custom B | Fisik 0, alokasi 0 |
| Tahap pertama B | Lolos unik 500; 520 pengajuan termasuk rework |
| Bahan B | Fisik akhir 35 lembar; keluar 520 = konsumsi 505 + kembali 15 |
| PO B | Sisa kewajiban 10 lembar; 10 ditolak sudah diretur |
| SPK Restock C | Closed, diterima 100, order_line_id null |
| Produk standar A/C | Fisik 200, alokasi 0 |
| Semua item | Saldo fisik = jumlah mutasi; alokasi cache = jumlah reservasi |

## Masalah yang ditemukan dan diselesaikan

- Pembaruan ringkasan harga pernah memakai selector data yang bertabrakan dengan elemen formulir; ditemukan melalui browser, diperbaiki, dan seluruh alur UI diuji ulang sampai selesai.
- Konflik read-to-write SQLite pada dua proses PHP 8.3 diperbaiki dengan pernyataan tulis idempotensi sebagai operasi pertama transaksi. Uji dua proses diulang dan lulus.
- Akumulasi kuantitas pecahan bahan dibulatkan tiga desimal pada kebutuhan/penerimaan. Perbandingan ledger mengikuti presisi bisnis tiga desimal, bukan kesamaan representasi floating point biner SQLite.
- Directive Blade berdampingan diperjelas dengan pemisahan baris; seluruh view dikompilasi/lint.
- Urutan import/bootstrap pada skrip verifikasi setelah formatter diperbaiki dan skrip database/concurrency/schema dijalankan ulang hingga lulus.

## Artefak dan reproduksi

`artifacts/browser-smoke.json`, `browser-e2e-result.json`, `browser-e2e-database.json`, `concurrency-result.json`, screenshot desktop/mobile, dan PDF menyimpan hasil pemeriksaan. Folder artifacts diabaikan Git karena mengandung database/sesi uji lokal.

Untuk mengulang browser E2E: jalankan `php scripts/prepare-browser-e2e.php`, baca path database dari `artifacts/browser-fixture.json`, jalankan server port 8001 dengan `DB_DATABASE` path itu dan `SESSION_COOKIE=paperbag_e2e_session`, lalu `node scripts/browser-e2e.mjs` dan `php scripts/verify-browser-e2e.php`. Tutup server uji setelah selesai. Gunakan Chrome lokal; jalur dapat diubah lewat CHROME_PATH. Skrip mengoperasikan formulir nyata dan menyetujui dialog konfirmasi hanya di browser/database uji.
