# Audit finalisasi dan riwayat keputusan

## Rekomendasi kebutuhan bahan dan pengujian

- Admin Penjualan dapat menyimpan produk katalog acuan ke pesanan Custom. Spesifikasi yang disetujui tetap menjadi acuan ketika Kepala Produksi menerbitkan SPK. Restock memakai BOM produk asal. Custom tanpa acuan dapat memakai satu BOM yang cocok secara lengkap. Spesifikasi yang berbeda, standar yang belum lengkap, dan beberapa BOM yang sama-sama cocok memerlukan pilihan serta peninjauan Kepala Produksi.
- Standar bahan memakai master Gudang, pemakaian per pcs, cadangan dan catatan penggunaan. Sistem membulatkan rekomendasi lembar, buah, dan pcs ke atas. Bahan yang dapat ditimbang atau diukur menggunakan sampai tiga desimal. Entri manual lembar masih mendukung potongan. Cadangan mengubah jumlah bahan.
- Formulir SPK menampilkan stok bebas setelah komitmen SPK aktif dan jumlah yang kurang. Kepala Produksi bisa memakai ulang rekomendasi, mengganti bahan, mengubah jumlah serta cadangan, atau menambah dan menghapus komponen. SPK menyimpan standar dan keputusan terbit. Jika BOM berubah saat formulir terbuka, server meminta peninjauan ulang sebelum penyimpanan. Stok bergerak saat penyerahan fisik.
- Pengadaan membaca kebutuhan dari tabel yang sudah dipakai Gudang. Draf SPK hanya menampilkan perhitungan. Setelah terbit, kebutuhan yang disimpan masuk perhitungan pengadaan bersama minimum, target, komitmen, PO yang telah dikirim serta pengajuan aktif.
- Cadangan dan migrasi, uji integrasi dan perbaikan bug dicatat pada [Hasil pengujian](../pengujian/HASIL-PENGUJIAN.md).

## Penerimaan pelanggan dan antarmuka operasional

- Admin Penjualan mencari pesanan melalui filter **Menunggu penerimaan** atau prioritas dashboard. Modal terbuka untuk setiap surat jalan dengan nomor, rincian kuantitas, dan nama tujuan terisi. Penjualan mencatat nama aktual, tanggal diterima, dan sumber. Catatan serta bukti JPG, PNG, atau PDF hingga 5 MB bersifat opsional. Lampiran dapat diunduh oleh Penjualan melalui rute berizin.
- Petugas dan Kepala Gudang mencatat pengeluaran fisik dan pengambilan langsung. Untuk antar perusahaan dan ekspedisi, surat jalan berstatus **Dikirim** sampai Penjualan mencatat **Diterima**. Status pesanan **Selesai** membutuhkan tagihan lunas, seluruh jumlah keluar, dan seluruh surat jalan kiriman diterima. Apabila ada refund aktual ketika kiriman masih berjalan, pelunasan yang tercatat kemudian dapat menutup transaksi yang syarat fisiknya sudah terpenuhi. Retry dengan token sama memakai catatan yang sama. Token baru setelah penerimaan ditolak. Retur kiriman dapat diproses dari surat jalan yang telah diterima dan stok hanya bertambah sebesar jumlah yang lolos pemeriksaan.
- Migrasi `2026_12_21_000050_add_bukti_konfirmasi_pelanggan.php` menambah kolom opsional `sumber_konfirmasi`, `bukti_penerimaan_path`, dan `dikonfirmasi_pada` pada `shipments`. `waktu_diterima` memuat tanggal aktual untuk catatan baru, sedangkan `dikonfirmasi_pada` menyimpan jam pencatatan dari sistem. Data historis dan pencatat lama tetap terbaca. ERD dan daftar skema aktual diperbarui.
- Modal dipakai pada tambah pelanggan/supplier, pembayaran/refund, penerimaan pelanggan, batas stok, dan pembatalan. Formulir transaksi kompleks tetap dapat dibuka sebagai halaman kerja. Blade menggunakan dialog, footer, form field, badge, dan filter bersama. Filter pesanan, SPK, persediaan, pengadaan, dan pencarian barang keluar dibawa saat kembali dari detail. Daftar penyerahan di perangkat kecil menampilkan tindakan di tiap kartu.
- Notifikasi hasil penyimpanan memakai toast dari flash Laravel. Pesan sukses dan informasi muncul selama 4,5 detik. Kesalahan dapat ditutup dan rincian validasi tetap tampil di bawah input. Peringatan alokasi, stok, pelunasan, dan kebutuhan bahan tetap tampil pada pekerjaan terkait. Dashboard merangkum antrean sesuai peran. Pratinjau foto memakai JPG/PNG dan pratinjau desain memakai JPG/PNG/PDF pada rute berizin. Kolom pencarian muncul jika dropdown yang didukung memiliki lebih dari 12 opsi.

Perubahan utama ada di `app/Services/Sales.php`, `app/Services/Warehouse.php`, `app/Models/{Order,Shipment}.php`, `app/Http/Controllers/{SalesController,DashboardController,MasterController}.php`, `routes/web.php`, komponen Blade, dan `public/assets/{app.css,app.js}`. Hasil uji dan batas cakupan dicatat di [Hasil Pengujian](../pengujian/HASIL-PENGUJIAN.md).

## Pengiriman dan ongkos kirim 21 Desember 2026

- Sebelumnya pilihan pengiriman terbatas pada ambil atau kirim, total hanya berisi nilai produk, dan pesanan selesai saat barang terakhir keluar. Pilihan kini mencakup antar perusahaan dan ekspedisi. Pengeluaran dan penerimaan pelanggan tercatat terpisah pada setiap surat jalan.
- Layanan antar dan ekspedisi aktif pada pengaturan awal dengan minimum Rp0. Gratis ongkir dinonaktifkan sampai ditetapkan Asisten. Saat aktif, ambang memakai subtotal produk dan berlaku pada antar/ekspedisi yang ditagih melalui perusahaan. Ekspedisi yang dibayar langsung mencatat ongkir perusahaan Rp0. Kebijakan ini menggunakan satu key JSON `settings.kebijakan_pengiriman`.
- `orders.ongkos_kirim` menyimpan ongkir perusahaan satu kali per pesanan. `total` menyimpan subtotal produk ditambah ongkir. DP Custom dihitung dari `total`. Snapshot `ketentuan_pengiriman` dan persetujuan awal tidak mengikuti perubahan kebijakan. Revisi pengiriman memakai `order_revisions` dengan alasan dan konfirmasi kesepakatan oleh Penjualan. Revisi sebelum pengeluaran pertama tidak mengubah versi desain/SPK.
- Pengambilan sendiri langsung mencatat penyerahan fisik. Untuk kiriman, Gudang mencatat surat jalan saat stok keluar. Pada rilis awal, Gudang juga mencatat penerimaan. Pada pembaruan penerimaan pelanggan, tindakan kedua beralih ke Admin Penjualan. Satu pesanan bisa memiliki beberapa surat jalan. Konfirmasi penerimaan memakai transaksi dan token idempotensi. Retur pelanggan untuk kiriman baru memakai surat jalan yang telah dikonfirmasi diterima.
- Migrasi menambah atribut pada `orders` dan `shipments`, dengan satu FK pencatat penerimaan ke pengguna. Pengiriman lama tetap memakai waktu dan referensi asal. Kolom baru yang kosong pada surat jalan lama menunjukkan bahwa waktu penerimaan aktual belum tersedia dalam histori.

Perubahan source mencakup `routes/web.php`, controller `DashboardController`, `DocumentController`, `PricingController`, `SalesController`, `WarehouseController`, model `Order` dan `Shipment`, layanan `Pricing`, `Production`, `Reports`, `Sales`, `Warehouse`, helper `ShippingTerms`, dan migrasi `2026_12_21_000040_add_ongkos_dan_penerimaan_pengiriman.php`. Tampilan diperbarui di `resources/views/sales/{shipping-fields,create,show,revisions,payments}.blade.php`, `pricing.blade.php`, `warehouse/tasks.blade.php`, `documents/show.blade.php`, `components/badge.blade.php`, serta `public/assets/app.js`. Uji terkait ada di `tests/Feature/OperationalFlowTest.php` dan `scripts/browser-shipping.mjs`.

## Finalisasi katalog, BOM, QC, dan penerimaan

| Area | Audit awal | Keputusan implementasi |
|---|---|---|
| Penjualan | Tabel daftar memisahkan jenis pesanan, tombol pembayaran memakai ruang horizontal sempit, dan katalog hanya tersedia di layar. | Jenis dipindah ke ringkasan pesanan, tombol pembayaran disusun vertikal, dan katalog PDF dapat diekspor dalam tiga cakupan. Admin Sistem mengelola foto JPG/PNG dan status aktif produk. |
| BOM | Produksi memakai tampilan katalog. Nilai BOM hanya mengisi formulir sekali, tanpa menyimpan jumlah standar terpisah dari nilai awal SPK. | Menu berupa tabel kerja Produksi. Target memperbarui baris standar yang belum diedit. Server menyimpan jumlah standar dan jumlah awal secara terpisah, serta melacak produk referensi. |
| Bahan dan QC | Bahan hanya direncanakan saat SPK terbit. Rework punya asal pengajuan, tetapi unit rusak permanen mengurangi peluang mencapai target pada SPK yang sama. | Kepala Produksi meminta tambahan per bahan dan tahap. Gudang menyerahkan sebagian atau penuh. Kepala Produksi dapat membuka jumlah pengganti sesuai jumlah rusak permanen yang telah ditetapkan. Pengganti kembali ke tahap awal dan mengikuti QC. |
| Penerimaan | Nomor supplier dan catatan wajib. Penerimaan parsial sudah menambah stok layak dan menyisakan kewajiban PO. | Penerimaan memakai nomor internal berbasis ID. Bukti, catatan, dan dokumen supplier opsional. Alasan penolakan wajib ketika jumlah ditolak positif. Pengganti diperiksa lewat PO yang sama. |

- Perhitungan BOM memakai satuan master. Total standar dibulatkan ke atas sampai 0,001 satuan. Bahan yang diganti atau dihapus dari rencana awal masih dapat ditampilkan sebagai acuan. SPK lama tanpa snapshot menampilkan tanda pisah pada kolom standar dan memakai jumlah lama sebagai kebutuhan awal.
- Tahap kerusakan, hasil QC, dan catatan bahan menjadi dasar penilaian pengganti. Kepala Produksi menulis rencana atau hasil pemeriksaan komponen yang masih layak. Komponen yang dipakai ulang dalam SPK tidak dicatat lagi sebagai stok masuk. Penutupan kurang target membutuhkan konfirmasi Kepala Produksi. Kekurangan tetap tercatat untuk tindak lanjut.
- Satu permintaan aktif per bahan/SPK, dengan token tindakan dan penguncian transaksi. Pembatalan setelah penyerahan parsial mengurangi sisa kebutuhan, sementara jumlah yang sudah diserahkan tetap harus direkonsiliasi. Nomor dokumen supplier bila diisi dicek per baris PO. Penerimaan tanpa dokumen eksternal dilindungi dari retry token yang sama. Pengiriman fisik yang berbeda memakai entri baru.
- Migrasi menambah satu tabel `material_additions` dan kolom pelengkap pada `items`, `work_orders`, `material_requirements`, dan `purchase_receipts`. Foreign key mengikat tambahan ke kebutuhan, tahap, pengajuan QC opsional, dan pencatat. Nomor internal penerimaan berasal dari ID yang sudah dijamin unik.
- Akun aplikasi MySQL dibatasi untuk operasi harian. Migrasi dijalankan dengan akun pemeliharaan lokal yang berizin mengubah skema. Hak akun aplikasi tetap dibatasi setelah migrasi selesai.
- PDF dibuat dengan Dompdf lokal. Katalog menampilkan data siap dibagikan dan ilustrasi bila foto belum diunggah. Pengiriman file dilakukan pengguna melalui kanal pilihannya. BOM tidak menampilkan estimasi HPP karena sistem tidak memiliki standar biaya bahan yang ditetapkan.

Perubahan source mencakup route `routes/web.php`; controller `DashboardController`, `MasterController`, `SalesController`, `ProductionController`, dan `WarehouseController`; model `Bom`, `Item`, `MaterialAddition`, `MaterialRequirement`, `PurchaseReceipt`, dan `WorkOrder`; layanan `Production`, `Sales`, `Warehouse` dan helper `Access`, `CatalogPdf`; migrasi `2026_12_20_000030_finalize_material_and_catalog_workflows.php`; serta dependensi di `composer.json` dan `composer.lock`.

Tampilan terkait berada di `resources/views/master/{bom-index,bom,catalog,form}.blade.php`, `production/{create,show,material-additions}.blade.php`, `warehouse/{tasks,purchase-show,material-issue}.blade.php`, `sales/{index,show,payment-form}.blade.php`, `documents/catalog.blade.php`, `components/bag.blade.php`, dan `layouts/app.blade.php`. Aset bersama berada di `public/assets/app.css` dan `app.js`. Pengujian terotomasi diperbarui di `tests/Feature/OperationalFlowTest.php`, `scripts/browser-client.mjs`, `browser-e2e.mjs`, dan `browser-smoke.mjs`.

## Rekomendasi pembelian dan tampilan 20 Desember 2026

- Master bahan sebelumnya sudah menyimpan minimum, target, supplier utama opsional, dan satuan. Persediaan kini memiliki filter empat kondisi stok dan pengaturan minimum serta target dengan audit. Kepala Gudang mengubah batas stok. Petugas Gudang membaca; Pimpinan dan Asisten memantau melalui laporan. Produk standar memakai jumlah bulat dan bahan hingga tiga desimal. Satuan item yang tersimpan dipertahankan.
- `MaterialPurchasePlan` membaca stok tersedia (S), sisa kebutuhan SPK yang dapat menerima bahan (D), sisa PO yang sudah dikirim (P), dan jumlah pengajuan aktif sebelum PO dikirim (Q). D memakai jumlah dibutuhkan dikurangi diserahkan, sehingga penyerahan yang sudah mengurangi stok fisik tidak dihitung dua kali. PO ditolak, ditutup, selesai, dan batal keluar dari rencana.
- Proyeksi akhir = S + P − D. Ketika proyeksi di bawah minimum atau negatif, kebutuhan pengisian = maksimum dari 0 dan target dikurangi proyeksi. Saran pengajuan baru mengurangi Q, dengan batas bawah nol. Proyeksi tepat di batas minimum menghasilkan saran nol. Target nol memakai kebutuhan nyata dan minimum yang tercatat. Status stok memakai S dan tetap terlihat selama menunggu penerimaan.
- Sisa PO memakai jumlah dipesan dikurangi jumlah yang diterima layak. PO terlambat tetap terlihat sebagai kewajiban terbuka dalam proyeksi akhir. Proyeksi tenggat per SPK mengabaikan PO lewat jadwal atau dijadwalkan setelah kebutuhan; pengguna melihat peringatan untuk menindaklanjuti supplier. Saran dibuka pada formulir pengadaan yang sudah ada. Saat diajukan, server mengunci item, menghitung ulang pasokan, dan meminta alasan jika permintaan tambahan melampaui saran ketika masih ada pengajuan/PO aktif. Token yang sama mengembalikan dokumen yang sama.
- Palet bersama di `public/assets/app.css` dan label di komponen badge dipakai lintas modul. Form pencarian, filter, dan navigasi yang sudah ada dipakai kembali. Audit kode mencakup model stok/pasokan, layanan Gudang dan laporan, halaman dashboard/Persediaan/SPK/pengadaan, serta tes Laravel, Chrome dan konkurensi.
- MySQL, SQLite dan lampiran dicadangkan sebelum implementasi. Perhitungan memakai tabel yang ada, sehingga ERD dan skema tidak memerlukan perubahan. Alur pembayaran Admin Penjualan dan satu keputusan pengadaan oleh Asisten berlanjut.

## Penyederhanaan pembayaran 20 Desember 2026

Sebelumnya, satu penerimaan rutin dari Penjualan melewati Asisten dan operator kembali ke Penjualan untuk pengesahan atau kelanjutan transaksi. Sekarang satu Admin Penjualan mencatat penerimaan yang sudah diperiksa, atau mengonfirmasi bukti sementara jika diperlukan. Alur Ready Stock menyediakan tindakan **Catat & sahkan** dengan dua transaksi terpisah agar penerimaan aktual tetap tersimpan saat pengesahan terhambat stok.

Asisten memantau riwayat pembayaran, mengajukan harga, menetapkan kebijakan, serta memutuskan pengadaan. Pimpinan membuka dashboard dan laporan serta memutus pengajuan harga. Pembayaran lama dipertahankan dengan identitas pemeriksa dan waktu asal. Status pending tidak diperbarui massal. Kode memakai tabel dan kolom yang sudah ada, termasuk penanda internal `verified`, `verified_by` dan `verified_at`.

Asumsi operasionalnya, Admin Penjualan memperoleh penugasan untuk memeriksa kas atau mutasi rekening melalui akses yang sah. Refund dicatat setelah dana benar-benar keluar, dengan alasan, referensi, dan maksimum saldo bersih. Perusahaan perlu mengonfirmasi penugasan itu untuk pemakaian operasional. Nilai DP simulasi dan aturan lunas sebelum penyerahan mengikuti kebijakan yang sudah disetujui untuk demo.

## Konsistensi antarmuka 20 Desember 2026

Audit dimulai dari input pencarian Pembayaran yang masih memakai gaya bawaan browser. Pembayaran, Pesanan, Katalog, data master, SPK, Persediaan, Pengadaan dan Laporan kini memakai baris filter yang sama. Kontrol sejajar pada desktop, membungkus di layar sempit, mempertahankan filter ketika berpindah halaman, dan menyediakan Reset untuk filter aktif.

Pencarian global memakai komponen input yang sama, dengan tombol akses di ponsel. Status pembayaran dan jumlah hasil diberi label yang bisa dibaca. Tombol daftar Pesanan dan Pengadaan diselaraskan, penanda aktif navigasi riwayat SPK dan retur diperbaiki, dan ringkasan dashboard langsung menampilkan pekerjaan tanpa banner promosi.

Skema database dan ketentuan transaksi tetap mengikuti finalisasi 19 Desember. Penamaan fisik database dalam lampiran UI/UX merupakan pekerjaan terpisah dari pembaruan antarmuka ini.

## Finalisasi 19 Desember 2026

Repo awal perubahan berada pada commit `0233fe9` dan baseline lulus 38 tes dengan 526 asersi. Harga dan pengadaan masih mengandalkan tindakan Pimpinan. Penjualan masih dapat memverifikasi pembayaran. Pengeluaran pesanan sudah dipisahkan dari penutupan SPK dan dipertahankan.

Perubahan final memindahkan verifikasi, harga, dan satu persetujuan pengadaan ke Asisten Pimpinan. Pada versi sekarang harga diajukan Asisten dan diputus Pimpinan, sedangkan akses Pimpinan lainnya hanya baca. Alur harga lama disimpan sebagai histori. Permintaan pengadaan lama yang masih menunggu tindakan masuk antrean Asisten. Status PO yang sudah disetujui atau dikirim tetap berlaku.

Cadangan SQL MySQL dibuat sebelum perubahan schema. Migrasi diperiksa terlebih dahulu pada hasil restore terpisah. Jumlah pesanan, pembayaran, PO, SPK, pengajuan QC, mutasi dan pengguna sama sebelum dan sesudah migrasi. Uji alokasi bersamaan lulus pada MySQL dan SQLite terisolasi.

Harga berlaku setelah disetujui Pimpinan. Pembayaran tunai atau transfer dapat diverifikasi berdasarkan bukti atau referensi yang dapat diperiksa. Komunikasi dengan supplier dicatat setelah berlangsung melalui kanal perusahaan. Delapan entitas eksternal dipertahankan sesuai dokumen finalisasi. Kedudukan Asisten pada diagram konteks formal menunggu konfirmasi perusahaan atau dosen.

## Catatan audit 16 Desember 2026

Audit dilakukan 16 Desember 2026 di `C:\laragon\www\NEW-PAPERBAG-ABADI`. Folder kerja kosong: tidak ada source Laravel, `.git`, `AGENTS.md`, aset produk, database, ERD, DFD, atau draw.io lama. Karena itu pekerjaan merupakan pembangunan baru, bukan migrasi aplikasi existing. Tidak ada data perusahaan yang dihapus atau diklaim telah dimigrasikan. Database kosong hasil installer Laravel disimpan terpisah di `database/database.sqlite`.

Lingkungan yang benar-benar diperiksa: Windows, PHP 8.3.16 dengan PDO SQLite, GD dan Fileinfo; Composer 2.8.12; Node 26.5.0; Google Chrome lokal. Laravel terpasang 12.77.0 melalui `composer.lock`. Frontend menggunakan Blade, CSS dan JavaScript lokal di `public/assets`; tidak memerlukan CDN, Node, worker, websocket, atau Vite untuk menjalankan demo. Tidak ada framework ERP lain yang dipasang.

Dokumen kebutuhan dipakai sebagai spesifikasi aplikasi; perintah di dalam dokumen tidak dijadikan izin untuk push, merge, menghubungi pihak lain, atau mengganti database perusahaan.

## Asumsi bisnis yang dapat dikonfirmasi

| Aturan | Baseline yang diterapkan |
|---|---|
| Ready Stock | Lunas sebelum pengesahan; pengesahan mereservasi, pengeluaran fisik dilakukan Gudang. |
| Custom | DP minimum 50%; satu kesepakatan mengikat snapshot versi, spesifikasi, harga, jumlah, target, dan kebijakan DP. |
| Harga | Pimpinan menetapkan harga katalog, tarif dasar Custom Rp4.000/pcs, batas diskon awal 5%. Nilai simulasi. |
| Harga pengecualian | Admin tidak dapat menyimpan harga di luar kebijakan. Pimpinan menyesuaikan tarif/batas kebijakan melalui Pengaturan; perubahan dicatat. |
| Pembayaran | Pencatatan dan verifikasi terpisah; transfer membutuhkan referensi yang bisa diperiksa atau lampiran. Tunai memerlukan referensi nota dan nama petugas/catatan penerimaan. |
| Verifikator | Admin Penjualan yang berwenang; proses rutin tidak menunggu Pimpinan. |
| Pengadaan | Kepala Gudang menerbitkan PO rutin. Batas nominal 0 berarti tidak ada persetujuan tambahan; jika diisi, PO di atas batas memerlukan keputusan Pimpinan. |
| Bahan | Kuantitas maksimal tiga desimal, satuan eksplisit; BOM per unit maksimal lima desimal. Konversi antar satuan belum diotomasi: item yang dipilih harus memakai satuan persediaan yang sama. |
| Produksi | Baseline menuntut semua kebutuhan awal diserahkan sebelum tahap pertama dimulai. Tahap yang tidak berlaku dapat dihilangkan sebelum SPK diterbitkan. Setiap tahap terpilih memakai QC; tahap terakhir adalah QC final wajib. |
| Rework | Hasil gagal menjadi sumber pengajuan ulang; jumlah yang sudah diajukan ulang/diputuskan rusak tidak dapat dipakai lagi. |
| Revisi berjalan | Custom dapat direvisi sampai SPK terbit selama belum lunas. Revisi langsung menjadi versi baru dan memerlukan kesepakatan serta pengesahan ulang. Setelah SPK terbit, pesanan tidak dapat direvisi. |
| Penyerahan | Boleh sebagian; setiap pengeluaran dibatasi sisa pesanan dan alokasi, serta selalu wajib lunas. |
| Retur | Hanya kuantitas retur lolos inspeksi yang menambah stok layak. Unit ditolak/ditahan dilacak dalam penerimaan/retur dan audit; bukan saldo stok siap jual. |
| Penomoran | Prefix tetap SO, KEB/RST, SPK, PO, SJ, OPN; periode tahun/bulan dan sufiks acak unik. Tidak menjanjikan nomor berurutan tanpa celah. |
| Portal | Pelanggan dan Supplier berkomunikasi di luar aplikasi; admin internal mencatat datanya. Tidak disediakan akun portal. |
| Akuntansi | Tidak ada jurnal akuntansi, pajak elektronik, rekonsiliasi bank otomatis, atau prediksi AI. |

Tidak ditemukan akun Asisten Pimpinan historis. Tidak dibuat akun Asisten dengan hak Pimpinan. Akun Pimpinan tidak otomatis boleh mengoperasikan QC, memverifikasi pembayaran, atau mengonfirmasi Gudang.

## Penyederhanaan terhadap rancangan yang disebut dokumen

Tidak tersedia kode lama untuk dibandingkan per file. Pemetaan berikut membandingkan konsep yang disebut dalam spesifikasi, bukan mengklaim menghapus fitur dari repo lama.

| Konsep sebelumnya | Implementasi |
|---|---|
| Banyak menu transaksi Ready Stock/Custom | Satu Pesanan dengan filter jenis dan satu detail transaksi. |
| Approval penawaran rutin oleh Pimpinan | Dihapus sebagai kebutuhan rutin; tarif/batas kewenangan terpusat. |
| PR → Asisten → persetujuan → PO wajib | PO langsung Kepala Gudang; pengecualian nominal hanya jika kebijakan diisi. |
| Upload bukti desain dan harga terpisah | Satu bukti kesepakatan lengkap, ditambah file desain final. |
| Menu rework terpisah | Terintegrasi dalam detail tahap dan QC. |
| Stok terpisah milik Penjualan | Dihapus; katalog membaca item Gudang. |
| Nota sebagai transaksi baru | Dokumen dari pesanan dan pembayaran yang sama. |
| Persetujuan stok/hasil hanya lewat status | Mutasi fisik dikonfirmasi Gudang dan dicatat pada ledger. |
| Banyak dashboard dekoratif | Empat indikator relevan, pekerjaan berikutnya, dokumen, riwayat. |

Referensi konsep: [Laravel 12](https://laravel.com/docs/12.x/installation), [ERPNext Work Order](https://docs.frappe.io/erpnext/work-order), [ERPNext Stock Ledger](https://docs.frappe.io/erpnext/stock-ledger). Halaman Odoo yang disebut spesifikasi tidak dapat diakses pada saat pemeriksaan; ringkasan proses dari dokumen dipakai sebagai acuan.

## Batas implementasi yang perlu diketahui

Dokumen menyediakan halaman cetak berformat A4 dengan fasilitas browser **Simpan sebagai PDF**; tidak memakai layanan PDF atau paket server tambahan. Desain katalog adalah ilustrasi lokal, diberi label dan tidak diklaim foto produk asli. Tidak ada mesin optimasi jadwal, peta lokasi gudang, atau stok karantina terpisah per lokasi; jumlah ditahan tetap ada pada rincian pemeriksaan dan audit.

SQLite ditujukan untuk fixture uji/lingkungan ringan, sedangkan Laragon MySQL (`cvpaperbagnew_main` & `cvpaperbagnew_verify`) telah diuji menjalankan seluruh 21 migrasi dan 15 skenario kritis PHPUnit beserta simulasi server LAN. Uji beban produksi skala besar berada di luar cakupan pengujian lokal ini.

## Pembaruan implementasi tim & finalisasi — 26–30 Desember 2026

Katalog kini mempunyai preview/import idempotent, status verifikasi harga/opname, 109 referensi produk terhubung ke 46 master bahan baku Gudang, dan foto produk/ilustrasi lokal tanpa watermark demo.

Penjadwalan produksi menggunakan **kapasitas produksi harian** (`schedule_allocations`, 1.000 pcs/hari + lembur opsional +200 pcs, lintas kategori pada satu lini, hari libur Minggu, minimal 3 hari kerja khusus Custom, dan kalender kapasitas via tombol `Ubah jadwal` saat menerbitkan SPK) tanpa slot tentatif pra-SPK; pengelolaan jadwal khusus **Kepala Produksi** sementara Penjualan mendapat ringkasan antrean & peringatan target. Pengiriman bahan ke Produksi mendukung **pengiriman kolektif terjadwal** (`material_deliveries`, `KRM-YYMM-XXXX`) dengan STB terpisah per SPK, persiapan, pengeluaran, penerimaan akun Produksi, dan penyelesaian selisih transit STB; pengembalian sisa bahan memakai SRB dua pihak; serah hasil STH diterbitkan Produksi dengan bukti selesai/jemput (`output_handovers.bukti_serah_path`) dan diterima fisik **Petugas Gudang** (`warehouse.execute`/`sales.ship` khusus `clerk`, Kepala Gudang baca-saja). Operator mencatat hasil & mengajukan QC dalam satu tindakan atomik; Staf QC menerima antrean hanya dari hasil yang diajukan dengan kalkulasi lolos/rework/tingkat kelulusan otomatis, pilihan cacat dinamis (`QcTemplates`), Lembar Hasil Pemeriksaan QC (`QC-YYMM-XXXX`) + pratinjau pra-simpan, bukti bertanda tangan wajib, dan tahap QC adaptif sesuai kategori produk (Box tanpa penalian, QC final wajib). Seluruh tampilan **Ringkasan 9 peran** (`dashboard`, `management-dashboard`, `admin-dashboard`) diselaraskan dengan transaksi aktual.

Pengujian terbaru (30 Desember 2026): **44 tabel bisnis/otorisasi** (`schema-aktual.json` & `ERD-detail.mmd`), **99/99 view Blade** terkompilasi tanpa error, `node --check public/assets/app.js` lulus, serta `php artisan test` menjalankan **170 tes (`3.198` asersi): 167 lulus, 3 gagal** pada kasus drift tampilan/escaping lama (`FinalPolishWorkflowTest:570`, `MaterialHandoverProofTest:174`, `OperationalFlowTest:880`). Riwayat verifikasi MySQL (`15 tes kritis`) dan smoke LAN 9 akun terdokumentasi di [HASIL-PENGUJIAN.md](../pengujian/HASIL-PENGUJIAN.md).

Rincian implementasi, bukti dan fitur yang masih terbatas ada di [HASIL-PENGEMBANGAN-TIM.md](HASIL-PENGEMBANGAN-TIM.md). Cara menjalankan dan skenario terbaru ada di [PANDUAN-DEMO.md](PANDUAN-DEMO.md). ERD/schema dihasilkan otomatis (`schema-aktual.json` & `ERD-detail.mmd`); Draw.io terpisah tidak diubah. Stock aktual, harga resmi, kapasitas dan SOP bukti tetap perlu validasi perusahaan.
