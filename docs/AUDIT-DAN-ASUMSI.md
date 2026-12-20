# Audit finalisasi dan riwayat keputusan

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

Asisten memantau riwayat pembayaran, menetapkan harga dan kebijakan, serta memutuskan pengadaan. Pimpinan membuka dashboard dan laporan. Pembayaran lama dipertahankan dengan identitas pemeriksa dan waktu asal. Status pending tidak diperbarui massal. Kode memakai tabel dan kolom yang sudah ada, termasuk penanda internal `verified`, `verified_by` dan `verified_at`.

Asumsi operasionalnya, Admin Penjualan memperoleh penugasan untuk memeriksa kas atau mutasi rekening melalui akses yang sah. Refund dicatat setelah dana benar-benar keluar, dengan alasan, referensi, dan maksimum saldo bersih. Perusahaan perlu mengonfirmasi penugasan itu untuk pemakaian operasional. Nilai DP simulasi dan aturan lunas sebelum penyerahan mengikuti kebijakan yang sudah disetujui untuk demo.

## Konsistensi antarmuka 20 Desember 2026

Audit dimulai dari input pencarian Pembayaran yang masih memakai gaya bawaan browser. Pembayaran, Pesanan, Katalog, data master, SPK, Persediaan, Pengadaan dan Laporan kini memakai baris filter yang sama. Kontrol sejajar pada desktop, membungkus di layar sempit, mempertahankan filter ketika berpindah halaman, dan menyediakan Reset untuk filter aktif.

Pencarian global memakai komponen input yang sama, dengan tombol akses di ponsel. Status pembayaran dan jumlah hasil diberi label yang bisa dibaca. Tombol daftar Pesanan dan Pengadaan diselaraskan, penanda aktif navigasi riwayat SPK dan retur diperbaiki, dan ringkasan dashboard langsung menampilkan pekerjaan tanpa banner promosi.

Skema database dan ketentuan transaksi tetap mengikuti finalisasi 19 Desember. Penamaan fisik database dalam lampiran UI/UX merupakan pekerjaan terpisah dari pembaruan antarmuka ini.

## Finalisasi 19 Desember 2026

Repo awal perubahan berada pada commit `0233fe9` dan baseline lulus 38 tes dengan 526 asersi. Harga dan pengadaan masih mengandalkan tindakan Pimpinan. Penjualan masih dapat memverifikasi pembayaran. Pengeluaran pesanan sudah dipisahkan dari penutupan SPK dan dipertahankan.

Perubahan final memindahkan verifikasi, harga, dan satu persetujuan pengadaan ke Asisten Pimpinan. Akses Pimpinan dibatasi pada fungsi baca. Alur harga lama disimpan sebagai histori. Permintaan pengadaan lama yang masih menunggu tindakan masuk antrean Asisten. Status PO yang sudah disetujui atau dikirim tetap berlaku.

Cadangan SQL MySQL dibuat sebelum perubahan schema. Migrasi diperiksa terlebih dahulu pada hasil restore terpisah. Jumlah pesanan, pembayaran, PO, SPK, pengajuan QC, mutasi dan pengguna sama sebelum dan sesudah migrasi. Uji alokasi bersamaan lulus pada MySQL dan SQLite terisolasi.

Harga efektif pada saat pencatatan. Pembayaran tunai atau transfer dapat diverifikasi berdasarkan bukti atau referensi yang dapat diperiksa. Komunikasi dengan supplier dicatat setelah berlangsung melalui kanal perusahaan. Delapan entitas eksternal dipertahankan sesuai dokumen finalisasi. Kedudukan Asisten pada diagram konteks formal menunggu konfirmasi perusahaan atau dosen.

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
| Revisi berjalan | Hentikan pekerjaan baru dan pengeluaran; nilai dampak dan tutup SPK lama sebelum menerima versi baru. Hasil versi lama tetap pada item Custom lama, tidak menjadi stok umum. Kesepakatan ulang dan pengesahan ulang wajib; pembayaran lama dipertahankan. |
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

SQLite ditujukan untuk demo/LAN kecil. Uji dua proses tercatat; hasilnya bukan bukti kesiapan beban produksi. MySQL tersedia pada konfigurasi Laravel tetapi belum diuji pada lingkungan ini dan memerlukan peninjauan locking serta migrasi sebelum penggunaan nyata.
