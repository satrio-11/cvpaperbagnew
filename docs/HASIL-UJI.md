# Hasil pengujian aktual

Finalisasi [alur penyerahan barang](ALUR-PENYERAHAN-FINAL.md) diperiksa pada database pengujian terpisah.

| Pemeriksaan | Hasil |
|---|---|
| PHPUnit | 80 tes dan 1.297 asersi lulus. Termasuk penerbitan otorisasi, penolakan akses, cetak ulang dengan tanggal dan penerbit yang sama, stok tetap saat otorisasi diterbitkan, dan penolakan cetak setelah pembatalan. |
| Blade | 81 tampilan lulus kompilasi. |
| Browser E2E | Ready Stock ambil sendiri, Custom antar perusahaan setelah QC dan pelunasan, restock, pembayaran dan refund lulus. |
| Browser pengiriman | Ready Stock antar perusahaan dan jasa ekspedisi lulus. Masing-masing memakai dua surat jalan, dengan nomor yang sama antara hasil cetak dan pengeluaran. Penerimaan pertama belum menyelesaikan pesanan. |
| Tampilan | 183 pemeriksaan lintas peran lulus pada desktop dan ponsel dengan tulisan 22 px. Surat jalan antar perusahaan dan ekspedisi diperiksa pada 1366 px dan 390 px serta dirender sebagai PDF A4. |
| Pemeriksaan tambahan | 62 pemeriksaan filter, navigasi, stok dan PDF lulus setelah tinggi kontrol filter disamakan. Pemeriksaan tiga titik QC juga lulus. |
| Regresi katalog | 24 pemeriksaan lulus, termasuk impor ulang, foto lokal, penetapan harga, cetak otorisasi, ambil sendiri bertahap, dan log produksi. |
| Katalon | Pengujian penyerahan menggunakan Laravel dan browser sesuai arahan pengguna. |

Migrasi nama kurir dan lampiran pengeluaran diterapkan pada database demo lokal. Transaksi dan lampiran demo dicadangkan sebelum penerapan migrasi lampiran pengeluaran.

Pembaruan rekomendasi bahan SPK, uji konkurensi, dan proyek Katalon dicatat pada [Hasil pengujian BOM dan integrasi](HASIL-PENGUJIAN.md).

## Penerimaan pelanggan dan antarmuka operasional

Baseline sebelum perubahan lulus **55 tes dan 946 asersi**. Hasil akhir lulus **56 tes Laravel, 987 asersi, dan 61 pemeriksaan Blade**, serta pemeriksaan sintaks JavaScript. Aset frontend disajikan langsung dari `public/assets`. Proyek menyediakan `npm run check` untuk pemeriksaan JavaScript dan skrip terpisah untuk kompilasi Blade.

| Cakupan | Hasil aktual |
|---|---|
| Hak akses | Admin Penjualan mencatat penerimaan kiriman. POST ditolak untuk delapan peran lain. Bukti penerimaan privat dan tindakan tidak muncul pada halaman Gudang. Pratinjau desain memakai izin desain yang sama dengan unduhan. |
| Ready Stock dan Custom | Chrome menyelesaikan empat alur end-to-end. Ready Stock diambil pelanggan. Custom melewati SPK, lima tahap QC termasuk rework, penerimaan gudang, pelunasan, antar perusahaan, lalu konfirmasi Penjualan. Skenario restock dan bukti/refund juga lulus. Pemeriksaan database hasil simulasi lulus 14 pemeriksaan integritas. |
| Ekspedisi parsial | Chrome menerbitkan dua surat jalan. Opsi bayar langsung dan perhitungan ongkir diuji pada formulir. Surat jalan pertama saja masih menyisakan status **Dikirim**. Pesanan berstatus **Selesai** setelah surat jalan kedua dikonfirmasi oleh Penjualan. |
| Penerimaan, pembayaran dan stok | Tanggal sebelum kirim atau setelah hari ini ditolak. Upload ulang pada retry tidak menggandakan lampiran atau mutasi. Refund setelah pengiriman membuat pesanan tetap berjalan saat tagihan terbuka. Pelunasan berikutnya menutup pesanan yang seluruh syarat fisiknya sudah dipenuhi. Regresi retur tetap memeriksa jumlah layak sebelum stok bertambah. |
| Antarmuka Chrome | 144 pemeriksaan pada sembilan peran dan halaman login dengan ukuran 1366 × 768, 1920 × 1080, dan 390 × 844. Pemeriksaan smoke tambahan meliputi 62 cek tata letak, filter, katalog PDF, dan stok. Pemeriksaan visual mencakup modal yang terbuka, layar Pembayaran desktop dan Barang keluar mobile. |
| Modal, validasi dan notifikasi | Chrome menguji Escape dan fokus kembali, modal membuka ulang sesudah respons validasi, pesan di bawah input, indikator tombol menyimpan dan pemulihannya, serta toast sesudah redirect. Toast sukses hilang otomatis tanpa menggeser judul. Pesan kesalahan bisa ditutup. |
| Migrasi MySQL dan SQLite | Dump dipulihkan ke database MySQL uji sebelum migrasi MySQL aktif. Pemeriksaan sebelum/sesudah menunjukkan 15 pesanan, 15 pembayaran, empat surat jalan dan 25 mutasi. Total tagihan Rp10.425.000, nominal pembayaran Rp8.430.000, jumlah agregat saldo fisik 5.598,2 dan alokasi 795 cocok. SQLite demo berhasil dimigrasikan. Empat akun (Penjualan, Kepala Gudang, Asisten, dan Pimpinan) mencapai halaman berizin lewat localhost MySQL dengan HTTP 200. |

Cadangan ada di `storage/app/backups/penerimaan-20261221-010706/`. Bukti Chrome ada di `artifacts/browser-workspace-result.json`, `artifacts/browser-shipping-result.json`, `artifacts/browser-e2e-result.json`, `artifacts/browser-smoke.json`, dan tangkapan layar di `artifacts/`.

Pelacakan resi dan konfirmasi pelanggan menggunakan input manual. Kiriman gagal sampai sebelum pelanggan menerima belum mempunyai proses balik-ke-pengirim. Uji visual memakai Chrome headless dengan emulasi layar ponsel. Tabel lebar pada layar mobile tertentu menggunakan gulir di area tabel.

## Pengiriman dan ongkos kirim 21 Desember 2026

Baseline **51 tes dan 866 asersi** lulus. Regresi sesudah perubahan lulus **55 tes dan 946 asersi**. Kompilasi Blade lulus untuk **56 view** dan pemeriksaan sintaks JavaScript lulus. Empat alur Chrome end-to-end, 14 cek integritas, dan 60 pemeriksaan smoke lulus. Uji konkurensi stok dan duplikasi pengadaan juga lulus pada salinan MySQL dan SQLite.

| Cakupan | Hasil aktual |
|---|---|
| Ready Stock | Ambil sendiri menghasilkan ongkir Rp0. Untuk antar Rp20.000, tagihan Rp270.000. Penerimaan Rp250.000 belum memenuhi syarat pengesahan. |
| Custom | Subtotal Rp2.000.000 dan ongkir Rp50.000 menghasilkan tagihan Rp2.050.000. DP Rp1.000.000 dapat mengesahkan pesanan dengan bukti kesepakatan. Gudang menolak pengeluaran saat sisa Rp50.000 belum dibayar. |
| Ekspedisi dan pembayaran langsung | Nama ekspedisi dan resi tersimpan. Pilihan bayar langsung menghasilkan ongkir Rp0 dalam tagihan perusahaan. Nominal berlebih setelah revisi dapat diselesaikan melalui refund. |
| Kebijakan dan revisi | Tarif negatif, tarif antar di bawah batas, alamat kosong, layanan nonaktif, dan revisi tanpa persetujuan ditolak. Kebijakan baru tidak mengubah snapshot pesanan lama. Ambang gratis ongkir diuji pada nilai minimum yang tepat. |
| Parsial dan penerimaan | Dua surat jalan tetap memakai satu tagihan. Satu konfirmasi belum menutup pesanan ketika surat jalan kedua masih menunggu. Konfirmasi ulang dengan token sama tidak menggandakan tindakan. Konfirmasi dengan token berbeda setelah diterima ditolak. Saldo stok dan ledger tetap setelah penerimaan. |
| Pembatalan, retur, dan refund | Pembatalan sebelum pengeluaran lulus dalam regresi. Pembatalan setelah barang keluar ditolak. Retur setelah penerimaan menambah stok layak sesuai hasil pemeriksaan dan refund tercatat sebagai transaksi dana. |
| Role dan dokumen | Kebijakan hanya dapat disimpan Asisten. Pada rilis tersebut, pengeluaran dan konfirmasi penerimaan tersedia untuk Gudang. Pembagian akses terbaru ada pada bagian sebelumnya. Penawaran dan nota memuat subtotal dan ongkir, surat jalan memuat metode dan status, laporan Penjualan memuat total tagihan, subtotal dan ongkir. |
| Browser pengiriman | Form ekspedisi muat pada 1366 dan 390 px. Opsional pembayaran langsung menyembunyikan ongkir perusahaan saat dipilih. Uji membuat transaksi dengan ongkir Rp20.000, menerbitkan dua surat jalan, lalu menutupnya setelah kedua penerimaan dikonfirmasi. |
| Migrasi | MySQL lokal sebelum dan sesudah migrasi menunjukkan 14 pesanan, 14 pembayaran, tiga surat jalan, tiga baris pengiriman, dan 24 mutasi. Total tagihan Rp10.060.000, jumlah nominal pembayaran Rp8.065.000, stok fisik 5.698,2, serta alokasi 795 cocok. Snapshot SQLite demo juga berhasil dimigrasikan. |

Cadangan ada di `storage/app/backups/pengiriman-20261221-003448/`. Bukti browser tersimpan di `artifacts/browser-shipping-result.json` dan tangkapan `shipping-order-1366.png`, `shipping-order-390.png`, serta `shipping-in-transit.png`. Empat halaman peran pada localhost MySQL merespons HTTP 200. Resi dan konfirmasi penerimaan dicatat manual. Kiriman yang gagal sampai ke penerima belum memiliki alur retur khusus.

## Tindak lanjut penyerahan Ready Stock

**51 tes Laravel lulus dengan 866 asersi** dan 55 view Blade lulus pemeriksaan. Tes baru memeriksa draf yang dibayar sebagian atau lunas, pengesahan oleh Penjualan, pencarian Gudang, dan konfirmasi fisik. Pembayaran sebagian tidak memicu alokasi meskipun konfigurasi DP lama pada Ready Stock berisi 50%. Pesanan lunas baru muncul di Barang keluar setelah disahkan. Pengesahan menambah alokasi, lalu penyerahan mengurangi fisik dan alokasi. Pesanan yang sudah selesai keluar dari antrean.

Pemeriksaan baca di MySQL lokal membuka pesanan siap disahkan, pesanan dengan stok 50 dari kebutuhan 450 pcs, serta hasil pencarian Barang keluar dengan tindakan penyerahan aktif. Ketiga halaman merespons HTTP 200 untuk peran masing-masing.

## Finalisasi katalog, BOM, QC, dan penerimaan

Baseline 46 tes dan 709 asersi lulus. Setelah perubahan, regresi Laravel lulus **50 tes dengan 838 asersi**, kompilasi dan lint lulus untuk **55 view Blade**, dan sintaks JavaScript lulus. Chrome mencatat **60 pemeriksaan** tanpa respons 500, error JavaScript, atau overflow di sampel yang diperiksa. Empat skenario end-to-end dan **14 pemeriksaan integritas data** lulus di salinan SQLite. Migrasi lulus pada salinan MySQL dari cadangan, MySQL lokal, dan SQLite demo.

| Skenario | Hasil yang diharapkan | Hasil aktual | Status |
|---|---|---|---|
| 1–4 · Antarmuka | Daftar pesanan muat di 1366 × 768. Aksi pembayaran dan layar tiap peran dapat digunakan. | Chrome menampilkan daftar tanpa scroll horizontal pada 1366 px. Seluruh tombol pembayaran berada di dalam panel pada 1366, 768, dan 390 px. Detail SPK, daftar kebutuhan, BOM, dan dashboard sembilan peran terbuka. Sampel Gudang juga diperiksa pada 320 dan 360 px. | Lulus |
| 5–8 · Katalog PDF | Ketiga cakupan dapat diunduh, produk aktif tersaring, gambar dan isi utuh pada A4. | Ketiga respons menghasilkan lampiran PDF bernama dan berukuran A4. Sampel tujuh produk terbuka sebagai dua halaman di Chrome. Foto PNG uji tertanam, ilustrasi tampil pada produk tanpa foto, dan teks harga/spesifikasi terbaca melalui ekstraksi PDF. Produk nonaktif diabaikan dan akses di luar Penjualan ditolak. | Lulus |
| 9–12 · BOM dan SPK | Produksi menyimpan BOM; Restock memakai standar; Custom dapat menyesuaikan; snapshot lama tetap. | BOM 1,04 × 200 mengisi 208 lembar, lalu SPK menyimpan standar 208 dan awal 210. Setelah BOM menjadi 1,08, SPK lama tetap 208. Custom 30 pcs memakai standar 32,4 dan menyimpan 36 lembar awal dengan BOM master tetap 1,08. | Lulus |
| 13–15 · Pemenuhan dan realisasi | Gudang menyerahkan sesuai saldo, kekurangan masuk rencana pengadaan, dan pemakaian terlihat terpisah. | Penyerahan tidak terjadi saat SPK terbit. Kasus stok kosong ditolak saat penyerahan dan menambah saran pengadaan. Realisasi memperlihatkan 195 terpakai dari 200 diserahkan serta selisih −15 terhadap kebutuhan awal 210. | Lulus |
| 16, 22 · Rework | Barang perbaikan diajukan ulang dan hasil baik dihitung sekali. | Alur Custom di Chrome mengubah 480 lolos dan 20 gagal menjadi 500 lolos setelah perbaikan. Verifikasi basis data menyatakan hasil final unik 500. | Lulus |
| 17–21, 23 · Tambahan dan pengganti | Tambahan terlacak, pengganti mengikuti tahap, target 200 tetap, penutupan hanya setelah tuntas. | Penyerahan tambahan 2 + 3 memperbarui status dan saldo. Pengganti ditolak saat bahan masih kurang dan sebelum tahap sebelumnya lulus. Setelah lima pengganti melewati QC, 195 + 5 diterima dan SPK 200 ditutup sesudah rekonsiliasi. Permintaan kedua untuk kebutuhan aktif dan otorisasi pengganti yang berlebih ditolak. | Lulus |
| 24–26 · Penerimaan supplier | Nomor supplier opsional, pemeriksaan 1.198 lembar, dan penggantian melalui PO yang sama. | Diterima 1.000 dan ditolak 198 tanpa nomor supplier. Penerimaan memiliki nomor PB. Pengiriman pengganti 100 + 98 menutup PO asal. Total stok bertambah hanya 1.198 lembar yang lolos. Alasan kosong saat ada penolakan ditolak. | Lulus |
| 27–29 · Kontrol dan otorisasi | Saldo tidak negatif, klik ulang sekali tercatat, dan peran dipisah. | Stok kosong tidak dapat diserahkan. Pengulangan token tidak membuat tambahan atau penerimaan ganda. Operator tidak bisa mengajukan tambahan. Penjualan tidak bisa menerima PO atau membaca buktinya. | Lulus |
| Migrasi data lama | Jumlah dan saldo operasional dipertahankan. | MySQL lokal sebelum/seusai migrasi berisi 9 pengguna, 13 pesanan, 13 pembayaran, 5 SPK, 5 kebutuhan bahan, 17 inspeksi QC, 4 PO, 3 penerimaan, dan 23 mutasi. Ringkasan saldo fisik dan alokasi per basis data tetap sama. | Lulus |

Pemeriksaan Chrome terarah pada salinan terpisah juga lulus. Mengubah target menjadi 10 pcs mengisi 10,4 lembar dengan standar 1,04. Isian manual 11 tetap saat target berubah lagi. Kepala Produksi mengajukan satu lembar, Gudang menyerahkan 0,5, dan detail SPK menampilkan status Terpenuhi sebagian. Pada localhost dengan MySQL aktif, daftar pesanan, katalog dan PDF, daftar BOM/SPK, pengadaan, serta Barang keluar merespons HTTP 200 dengan peran masing-masing.

Cadangan dan lampiran sebelum migrasi berada di `storage/app/backups/finalisasi-20261220-170913/`. Artefak uji lokal berada di `artifacts/`, termasuk `orders-final-1366.png`, `order-payment-390.png`, `bom-desktop.png`, `spk-additional-material.png`, dan PDF katalog. Uji katalog menggunakan produk demo dan foto uji; foto produksi perlu diunggah oleh pengguna berwenang. Uji beban katalog besar dan akses LAN dari perangkat fisik lain belum dilakukan.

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

Pada server uji yang sama, atur `BROWSER_BASE_URL` ke URL server tersebut sebelum menjalankan `node scripts/browser-workspace.mjs` dan `node scripts/browser-shipping.mjs`. Jalankan pemeriksaan smoke dengan `BROWSER_STOCK_FIXTURE=1` setelah E2E selesai untuk memeriksa status bahan pada saldo hasil simulasi.

## Pembaruan implementasi branch affa — 26 Desember 2026

Katalog kini mempunyai preview/import idempotent, status verifikasi harga/opname, 109 referensi produk dan pengambilan foto lokal opt-in. Pada demo terpisah tersedia 51 foto produk; 58 URL lain adalah placeholder sumber. Harga dan saldo demo tetap simulasi.

Custom baru memakai slot tentatif yang dikonfirmasi Kepala Produksi sebelum kesepakatan; jadwal disimpan bersama versi desain dan menjadi tanggal SPK. Transfer bahan membedakan persiapan, pengeluaran dan penerimaan akun Produksi. Pengambilan pelanggan menunggu bukti; output QC final menunggu dokumen Produksi dan penerimaan Gudang sebelum stok bertambah. Log harian terhubung ke pengajuan QC agar jumlah tidak dihitung dua kali. Dokumen baru mendukung A4/PDF dan akses per peran.

Pengujian baru: 76 tes Laravel / 1.190 asersi lulus pada SQLite, 72 Blade terkompilasi, browser Edge lintas peran dan tiga ukuran layar, 14 pemeriksaan integritas E2E, lima simulasi konkurensi serta migrasi/rollback/backup-restore SQLite lulus. MySQL, LAN fisik dan eksekusi Katalon belum diuji ulang. Keyword Katalon disesuaikan; hasil lama bukan hasil baru.

Rincian implementasi, bukti dan fitur yang masih terbatas ada di [AFFA-HASIL-PENGEMBANGAN.md](AFFA-HASIL-PENGEMBANGAN.md). Cara menjalankan dan skenario terbaru ada di [AFFA-PANDUAN-JALANKAN.md](AFFA-PANDUAN-JALANKAN.md). ERD/schema dihasilkan dari demo yang sudah dimigrasikan; Draw.io teman tidak diubah. Stock aktual, harga resmi, kapasitas dan SOP bukti tetap perlu validasi perusahaan.
