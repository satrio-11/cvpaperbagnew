# Rancangan ISCP yang diimplementasikan

[Alur penyerahan final](ALUR-PENYERAHAN-FINAL.md) menetapkan tanda tangan per metode, cetak sebelum barang keluar, konfirmasi ambil sendiri oleh Gudang, dan unggahan bukti pengiriman per surat jalan oleh Penjualan.

Pembaruan proses 27 Desember 2026: [QC setoran finishing pelipat, setoran finishing penali, dan sebelum packing](QC-TIGA-TITIK.md) berlaku pada SPK baru. Kolom `stages.requires_qc` membedakan pencatatan hasil biasa dengan titik QC wajib.

Dokumen ini menggambarkan aplikasi aktual. File draw.io/SRS lama tidak tersedia; tidak diklaim telah diperbarui. Spesifikasi DFD berikut dapat digunakan untuk menggambar ulang secara formal. `ERD-detail.mmd` dan `schema-aktual.json` dihasilkan dari database aktual oleh `scripts/schema-docs.php` dan mencakup seluruh atribut dan foreign key.

## Kebutuhan fungsional dan penerimaan

| ID | Modul / peran | Layanan dan kriteria penerimaan |
|---|---|---|
| S-01 | Penjualan | Pelanggan dan Ready Stock multi-item; harga resmi dan snapshot alamat digunakan tanpa input master berulang. |
| S-02 | Penjualan | Custom mencatat spesifikasi (bahan, gramatur, ukuran P/L/T cm terpisah, jenis cetakan & warna terpisah, tali sesuai kategori — kotak/box otomatis `Tanpa tali`, dan finishing), jumlah, harga yang disepakati, dan target. Dropdown produk acuan opsional mengisi spesifikasi awal yang tetap dapat diedit. Tarif dasar dipakai sebagai acuan batas bawah harga. |
| S-03 | Penjualan | Referensi desain awal (opsional, multi-file JPG/PNG/PDF + catatan desain, serta contoh sintetis pada mode demo) disimpan terpisah dari desain final melalui `audit_events` dan storage privat (`order.design`). Kesepakatan versi menyimpan bukti lengkap, acuan desain final, kanal, pihak, waktu dan pencatat. |
| S-04 | Penjualan | Form pembayaran disederhanakan: nominal otomatis (Ready Stock: sisa tagihan; Custom: minimum DP lalu sisa tagihan), metode (`Transfer bank` / `Tunai`), bukti pembayaran wajib (JPG/PNG/PDF maks. 5 MB, atau `Gunakan contoh bukti` khusus mode demo/testing), dan catatan opsional. Nomor referensi dibuat otomatis (`TRF-`/`KAS-`/`RFD-`) dengan tetap menyimpan histori referensi lama. Nominal melebihi sisa tagihan ditolak. Refund dibatasi saldo penerimaan bersih. |
| S-05 | Penjualan | Ready Stock disahkan otomatis setelah subtotal produk dan ongkir lunas serta stok mencukupi. Sistem memeriksa stok, mereservasi sekali, dan mengirim notifikasi `ready_confirmed` kepada Petugas Gudang & Kepala Gudang. |
| S-06 | Penjualan | Custom disahkan otomatis setelah kesepakatan aktif dan DP minimum dari total tagihan termasuk ongkir terpenuhi (atau melalui konfirmasi manual). Kebutuhan produksi dibuat per detail dan notifikasi `custom_confirmed` dikirim ke Kepala Produksi. |
| S-07 | Penjualan | Revisi draf Custom mempertahankan bukti versi lama dan meminta kesepakatan ulang. Snapshot harga tidak mengikuti perubahan master. |
| S-08 | Penjualan | Pesanan Custom dapat direvisi sampai SPK terbit selama belum lunas. Revisi langsung menjadi versi baru, jadwal lama dibatalkan, dan pelanggan menyepakati ulang. Pembayaran dipertahankan. |
| S-09 | Penjualan | Jumlah draf Ready Stock dapat diubah atau dicatat menunggu restock; uang nyata tetap terlihat dan kelebihan dapat di-refund. |
| S-10 | Penjualan | Batal sebelum pengeluaran dan setelah dampak SPK tuntas; reservasi dilepas, refund terpisah. |
| S-11 | Penjualan | Penawaran/nota memakai transaksi dan pembayaran yang sama; tidak membuat tabel Nota. |
| S-12 | Penjualan | Transaksi dan revisi pengiriman baru menyediakan tepat dua metode: **Diambil sendiri** (`pickup`) dan **Diantar perusahaan** (`delivery`). Simpan ongkir dan ketentuan yang disepakati; revisi sebelum pengeluaran pertama mencatat persetujuan pelanggan. Arsip `expedition` lama tetap dapat dibaca dan dicetak dengan data aslinya. |
| P-01 | Kepala Produksi | SPK dari Custom/Restock: target, operator aktif, jadwal, standar, bahan dan tahap. Total target dibatasi kebutuhan tersisa. |
| P-02 | Kepala Produksi | BOM per produk mencatat pemakaian per pcs, cadangan, satuan dan catatan. Restock memakai BOM asal. Custom merekomendasikan satu BOM yang spesifikasinya cocok. Kepala Produksi menetapkan komponen dan jumlah pada SPK. |
| P-08 | Kepala Produksi / Gudang | Rencana SPK menampilkan stok setelah komitmen SPK aktif dan jumlah yang kurang. Kebutuhan yang telah disimpan menyatu dengan daftar Gudang dan rencana pengadaan. Mutasi bahan terjadi pada pengeluaran fisik. |
| P-03 | Operator | Tahap dimulai setelah seluruh bahan awal diserahkan, hanya untuk SPK sendiri dan sumber aktif. |
| P-04 | Operator | Pengajuan hasil baru dibatasi lolos tahap sebelumnya; rework dibatasi gagal asal yang belum ditangani. |
| P-05 | QC | Pemeriksaan sebagian: `lolos = diperiksa - tidak lolos`, `perlu diperbaiki = tidak lolos - usulan rusak permanen` (`usulan <= tidak lolos`), tidak melebihi sisa. Template cacat dinamis per tahap/produk (Pelipat, Penali, Kain/Spunbond, Akhir + `Lainnya.`) dan dugaan penyebab (`QcTemplates::CAUSES`), dengan alasan usulan rusak permanen diturunkan otomatis dari cacat bila tidak diisi terpisah; bukti bertanda tangan wajib untuk pemeriksaan baru, pratinjau draf A4 sebelum simpan, serta Operator menerima daftar rework & tidak memutuskan QC. |
| P-06 | QC / Kepala Produksi | Usulan dan keputusan rusak permanen terpisah; unit rusak tidak masuk stok layak. |
| P-07 | Operator / Kepala Produksi | Konsumsi/waste dicatat; tutup SPK hanya sesudah QC, penerimaan dan rekonsiliasi bahan. Kekurangan hasil tetap menjadi kebutuhan. |
| G-01 | Gudang | Master bahan/supplier, kartu stok, filter Habis/Stok rendah/Batas minimum/Aman. Kepala Gudang mengubah batas minimum dan target dengan audit. |
| G-02 | Kepala Gudang | Saran beli bahan dari stok tersedia, sisa SPK dan sisa PO. Restock produk standar memperhitungkan tersedia, target, rencana produksi terbuka dan pesanan yang memilih menunggu. |
| G-03 | Kepala Gudang, Asisten | Permintaan dari rekomendasi, SPK atau kebutuhan manual. Asisten mengambil satu keputusan dan mencatat pengiriman PO. |
| G-04 | Petugas Gudang | PO parsial mencatat lolos/ditolak. Hanya lolos menambah stok; gagal tidak menutup kewajiban. |
| G-05 | Petugas Gudang | Retur supplier dibatasi penerimaan gagal belum diretur. Pengganti melalui penerimaan baru. |
| G-06 | Gudang | Bahan diserahkan sebagian/penuh, dibatasi kebutuhan/stok; sisa diterima setelah pemeriksaan, dibatasi saldo belum direkonsiliasi. |
| G-07 | Gudang | Produksi menyatakan selesai & mengajukan jemput STH beserta bukti selesai (`bukti_serah_path`); Petugas Gudang menjemput & mengonfirmasi terima fisik maksimal sesuai STH & lolos final belum diterima, lalu melampirkan bukti terima. Custom ke detail asal, Restock menjadi stok umum. |
| G-08 | Gudang | Pengeluaran sebagian/penuh wajib lunas dan dibatasi alokasi. Surat jalan mencatat tujuan, waktu, jumlah, serta ekspedisi/resi bila relevan. |
| G-09 | Gudang | Retur pelanggan mengacu pengeluaran asal; hanya hasil lolos inspeksi menambah stok layak. |
| G-10 | Kepala Gudang | Opname memakai saldo acuan; saldo berubah atau hasil di bawah alokasi aktif ditolak. |
| G-11 | Penjualan | Konfirmasi penerimaan per surat jalan mencatat penerima aktual, tanggal penerimaan, sumber, bukti opsional, pencatat, waktu pencatatan, dan catatan opsional. Pesanan selesai setelah lunas, barang keluar lengkap, dan setiap pengiriman diterima. |
| B-01 | Pimpinan dan Asisten Pimpinan | Membaca, mencetak, dan mengekspor laporan Penjualan, Produksi, dan Gudang. |
| B-02 | Semua peran | Izin server untuk URL, perubahan ID, dokumen, lampiran; bukti pembayaran dan PII tidak ditampilkan pada Produksi/QC. |
| B-03 | Laporan | Periode dan dasar hitung eksplisit; layar/CSV/cetak menggunakan dataset yang sama. Draf/batal bukan penjualan sah. |
| B-04 | Integritas | Nomor unik, idempotensi, transaksi database, saldo nonnegatif dan jejak pengguna/waktu. |
| B-05 | Admin Sistem | Mengelola pengguna, identitas perusahaan, dan data produk standar. |
| B-06 | Asisten Pimpinan dan Pimpinan | Asisten mengajukan harga dan Pimpinan memutuskannya. Asisten menetapkan kebijakan pembayaran dan pengiriman. Perubahan, waktu berlaku, alasan, dan pelaku tersimpan. |

## Hak akses

`Access.php` menetapkan izin modul dan AppServiceProvider memeriksa akses per dokumen. Menu, dashboard, pencarian, URL langsung, dan unduhan mengikuti izin tersebut. Penjualan melihat stok melalui katalog dan progres produksi melalui pesanan asal. Kepala Produksi melihat pesanan Custom yang terkait pekerjaan. Gudang membuka dokumen terkait melalui pekerjaan pemenuhan dan hanya melihat data serah terima, kuantitas, dan kelayakan pengeluaran. Petugas Gudang melihat PO yang sudah dikirim tanpa harga pembelian. Operator mengakses SPK dan desain yang ditugaskan. Staf QC mengakses SPK, spesifikasi, dan hasil inspeksi. Pimpinan membaca laporan dan ringkasan serta memutus pengajuan harga. Admin Penjualan mengonfirmasi dana masuk dan refund. Asisten membaca riwayat pembayaran, mengajukan harga, menetapkan kebijakan, serta mengambil keputusan pengadaan.

| Peran | Tindakan |
|---|---|
| Admin Penjualan | Pelanggan, pesanan, kesepakatan, pembayaran dan refund, konfirmasi penerimaan barang pelanggan, pembatalan, penawaran/nota. |
| Pimpinan | Dashboard baca, laporan tiga modul, pembayaran/piutang dan pengadaan, serta keputusan pengajuan harga. |
| Asisten Pimpinan | Laporan tiga modul, pemantauan pembayaran, pengajuan harga, penetapan kebijakan, persetujuan pengadaan, serta pengiriman PO. |
| Admin Sistem | Pengguna, identitas perusahaan dan data produk standar. |
| Kepala Produksi | BOM, SPK, keputusan rusak, penutupan SPK. |
| Operator | Tahap/pengajuan QC/rework SPK sendiri, hambatan, realisasi bahan. |
| Staf QC | Pemeriksaan dan usulan rusak permanen. |
| Kepala Gudang | Master bahan/supplier, batas minimum dan target, tindak lanjut rekomendasi, PO, restock, opname, seluruh konfirmasi Gudang. |
| Petugas Gudang | Penerimaan/inbound QC, bahan keluar/kembali, hasil, pengeluaran dan retur. |

## Status dan integritas

| Domain | Status disimpan | Label turunan |
|---|---|---|
| Pesanan | draft, confirmed, revision, completed, cancelled | Kesepakatan, uang neto, alokasi, Dikirim, Diterima sebagian dan Selesai. |
| Surat jalan | Waktu kirim dan waktu penerimaan | Diserahkan untuk ambil sendiri. Dikirim selama menunggu penerimaan. Diterima setelah dikonfirmasi Admin Penjualan untuk antar/ekspedisi, atau saat penyerahan ambil sendiri oleh Gudang. |
| Pembayaran | pending, verified, rejected; receipt/refund | Belum/sebagian/lunas berdasarkan verified neto. |
| SPK | materials, ready, running, closed | Bahan, antrean QC, rework, lolos final, hasil diterima. |
| QC | Jumlah diajukan, diperiksa, lolos, gagal, rusak/usulan | Menunggu/sebagian/tuntas dari sisa; rework adalah pengajuan baru dengan parent asal. |
| PO | requested, supplier, rejected, ordered, partial, completed, closed | Persetujuan Asisten, pengiriman PO, penerimaan dan penutupan. Status lama approval dan verified masuk antrean persetujuan Asisten. |
| Penyerahan | Shipment dan delivered kumulatif | Sisa pesanan dan reservasi; tidak membuat salinan status bertentangan. |

`items.stock` adalah cache jumlah ledger. `items.reserved` adalah cache reservasi aktif. Masing-masing diperbarui bersama sumbernya dalam transaksi database yang sama. Penerbitan pesanan/SPK/PO tidak membuat mutasi fisik. Trigger/constraint menjaga `stock >= reserved >= 0`. Uang integer rupiah; bahan decimal 14,3 (ledger dibulatkan tiga desimal); produk jadi integer pcs.

UUID operasi unik mengamankan retry. Token scope/pengguna sama mengembalikan hasil awal; token lintas scope/pengguna ditolak. SQLite memakai WAL dan busy_timeout 10 detik. Di PHP 8.3, mode IMMEDIATE konfigurasi Laravel tidak aktif; insert token dijalankan pertama dalam transaksi untuk memperoleh hak tulis sebelum membaca dan menghindari read-to-write lock upgrade. Uji dua proses terpisah memverifikasi satu reservasi berhasil, satu ditolak karena stok. `lockForUpdate` bukan jaminan tunggal SQLite.

## ERD terintegrasi

```mermaid
erDiagram
    customers ||--o{ orders : customer_id
    orders ||--|{ order_lines : order_id
    orders ||--o{ agreements : version
    orders ||--o{ order_revisions : order_id
    orders ||--o{ payments : order_id
    items ||--o{ order_lines : item_id
    order_lines ||--o| reservations : order_line_id
    order_lines |o--o| production_requests : order_line_id
    items ||--o{ production_requests : item_id
    production_requests ||--o{ work_orders : source
    agreements |o--o{ work_orders : agreement_id
    work_orders ||--|{ material_requirements : work_order_id
    work_orders ||--|{ stages : work_order_id
    stages ||--o{ qc_submissions : stage_id
    qc_submissions ||--o{ qc_inspections : submission_id
    qc_submissions |o--o{ qc_submissions : parent_id
    suppliers ||--o{ purchase_orders : supplier_id
    work_orders |o--o{ purchase_orders : work_order_id
    purchase_orders ||--|{ purchase_lines : purchase_order_id
    purchase_lines ||--o{ purchase_receipts : purchase_line_id
    items ||--o{ purchase_lines : item_id
    items ||--o{ stock_movements : item_id
    orders ||--o{ shipments : order_id
    shipments ||--|{ shipment_lines : shipment_id
    order_lines ||--o{ shipment_lines : order_line_id
```

`production_requests.order_line_id` nullable dan unik: terisi untuk Custom, null untuk Restock. `work_orders.agreement_id` null untuk Restock, diwajibkan layanan untuk Custom. Satu kebutuhan dapat mempunyai beberapa SPK; rencana baru dibatasi sisa kebutuhan dikurangi SPK aktif/hasil tertutup.

Detail versi lama disimpan dengan active=false, tetap dirujuk SPK/penyerahan lama. Versi Custom baru mendapat item tersendiri. Katalog hanya kind=product. `reservations.order_line_id` unik; BOM unik produk/bahan; agreement unik pesanan/versi; stage unik SPK/posisi. Nota bukan entitas tersendiri. ERD detail dan JSON schema mencatat semua atribut, nullable, PK/FK aktual.

## Diagram Konteks: delapan entitas

Satu proses **0 Sistem ISCP CV Paperbag Abadi** dengan delapan entitas eksternal berikut. Admin Penjualan, Asisten Pimpinan, dan Admin Sistem dimodelkan sebagai akun internal. Pimpinan memasukkan parameter laporan dan keputusan atas pengajuan harga. Gambar formal hitam-putih: entitas kotak, proses lingkaran/rounded, panah data berlabel.

| Entitas | Entitas → Sistem | Sistem → Entitas |
|---|---|---|
| Pelanggan | Identitas/spesifikasi; desain/kesepakatan; informasi pembayaran; alamat/konfirmasi penerimaan | Penawaran/nota; informasi pembayaran; status pesanan/penyerahan |
| Supplier | Informasi bahan/harga; dokumen pengiriman; data datang; tanggapan retur | PO; konfirmasi penerimaan/informasi retur |
| Pimpinan | Parameter periode dan filter, keputusan pengajuan harga | Ringkasan, laporan tiga modul, pembayaran/piutang dan pengadaan, pengajuan harga |
| Kepala Produksi | Rencana/SPK; BOM/standar QC; keputusan rusak; penutupan SPK | Kebutuhan Custom/Restock; kesiapan bahan; progres/QC; selisih hasil/bahan |
| Operator Produksi | Data pelaksanaan/hambatan; pengajuan QC/rework; realisasi bahan | Tugas/desain; informasi bahan; hasil QC/instruksi perbaikan |
| Staf QC | Hasil pemeriksaan; cacat/sebab; usulan rusak | Antrean; spesifikasi/standar; riwayat QC/rework |
| Kepala Gudang | Master persediaan/supplier; kebutuhan restock; PO; validasi koreksi/penutupan PO | Stok/minimum; kebutuhan bahan; pemenuhan PO; pengeluaran/selisih |
| Petugas Gudang | Data penerimaan/QC bahan; konfirmasi bahan keluar/kembali; hasil; pengeluaran/retur | Antrean penerimaan; permintaan bahan; hasil lolos final; pemenuhan pesanan |

## DFD Level 1 dan store

Proses: **1.0 Pengelolaan Penjualan**, **2.0 Pengelolaan Gudang dan Pengadaan**, **3.0 Pengelolaan Produksi dan QC**. Tiap proses menghasilkan laporan sesuai periode untuk Pimpinan dan Asisten Pimpinan.

| Store | Tabel aktual / cakupan |
|---|---|
| D1 Master bersama/kebijakan | `pengguna`, `pengaturan`, `pelanggan`, `pemasok`, `barang`, `standar_bahan_bom`, `riwayat_harga` |
| D2 Pesanan/kesepakatan | `pesanan`, `detail_pesanan`, `kesepakatan_custom`, `revisi_pesanan` |
| D3 Pembayaran | `pembayaran`, termasuk referensi, bukti privat, pencatat, pengonfirmasi, waktu, catatan keputusan, dan status historis. |
| D4 Persediaan/alokasi/mutasi | `barang` saldo, `alokasi_stok`, `mutasi_persediaan` |
| D5 Pengadaan/penerimaan | `pesanan_pembelian`, `detail_pembelian`, `penerimaan_pembelian` |
| D6 Kebutuhan/SPK | `kebutuhan_produksi`, `spk_produksi`, `lini_produksi`, `jadwal_produksi`, `alokasi_jadwal_produksi`, `kebutuhan_bahan_spk`, `tambahan_bahan_spk`, `pengiriman_bahan`, `detail_pengiriman_bahan`, `serah_bahan` (termasuk `material_delivery_id`), `detail_serah_bahan`, `penerimaan_serah_bahan`, `pengembalian_bahan`, `detail_pengembalian_bahan`, `penerimaan_pengembalian_bahan`, `tahap_produksi`, `log_produksi_harian`, `alokasi_log_produksi` (termasuk kolom bukti/tanda tangan `ttd_*` & `bukti_*_path`) |
| D7 QC & Serah hasil | `pengajuan_qc`, `pemeriksaan_qc` (termasuk `number`, `remaining_after`, `rework_qty`, `scrap_proposed_qty`, `scrap_reason`, `bukti_qc_path`), `serah_hasil_produksi` (`ttd_pengirim_path`, `bukti_serah_path`), `penerimaan_hasil_produksi` (`ttd_penerima_path`, `bukti_terima_path`) |
| D8 Penyerahan pelanggan | `penyerahan`, `detail_penyerahan` (termasuk `ttd_gudang_path`, `ttd_penerima_path`, `bukti_keluar_path`, `bukti_penerimaan_path`) |
| D9 Audit/idempotensi/notifikasi | `jejak_audit`, `token_operasi`, `notifikasi_antardivisi` |

Store adalah pengelompokan logis, bukan database berbeda. Items pada D1/D4 adalah tabel yang sama dengan peran master/saldo; gunakan penanda duplikat yang konsisten. D9 adalah store teknis dan boleh diletakkan pada diagram teknis terpisah.

| Arah | Nama aliran |
|---|---|
| 1.0 → 3.0 | Kebutuhan Custom sah dan versi spesifikasi |
| 3.0 → 1.0 | Informasi SPK, progres, QC dan kekurangan |
| 1.0 → 2.0 | Data pemenuhan, alamat dan kelayakan pembayaran |
| 2.0 → 1.0 | Informasi ketersediaan, alokasi dan penyerahan |
| 3.0 → 2.0 | Kebutuhan bahan dan informasi hasil lolos final |
| 2.0 → 3.0 | Data penyerahan/kembali bahan, penerimaan hasil, kebutuhan Restock |

Balancing eksternal: Pelanggan berhubungan 1.0; Supplier dan kedua peran Gudang berhubungan 2.0; tiga peran Produksi/QC berhubungan 3.0. Admin Penjualan mengonfirmasi pembayaran pada proses 1.0. Asisten mengajukan harga dan menetapkan kebijakan di proses 1.0 serta keputusan pengadaan di proses 2.0. Pimpinan memutus pengajuan harga di proses 1.0 dan menerima laporan dari semua proses. Tidak ada entitas langsung ke store atau store langsung ke store.

## DFD Level 2

| Proses | Input / sumber | Store | Keluaran / tujuan |
|---|---|---|---|
| 1.1 Kelola pelanggan, katalog/harga | Identitas pelanggan, produk dan foto aktif, harga yang disetujui Pimpinan, saldo stok | D1, baca D4 | Data pelanggan dan katalog/harga ke 1.2. Katalog PDF ke Penjualan untuk dibagikan kepada Pelanggan. |
| 1.2 Catat pesanan/penawaran | Pesanan, spesifikasi/desain, katalog | D1,D2 | Draf/penawaran ke Pelanggan, revisi versi ke 1.3 |
| 1.3 Kesepakatan, pembayaran/pengesahan | Kesepakatan, bukti pelanggan, penerimaan/refund yang dikonfirmasi Penjualan, kebijakan pembayaran | D2,D3,D4 | Saldo pembayaran bersih. Custom sah ke 3.1. Alokasi dan kelayakan pemenuhan ke 2.5. |
| 1.4 Pemenuhan/laporan Penjualan | Progres 3.0, penyerahan 2.0, periode | D2,D3,D8 | Status/nota ke Pelanggan; laporan ke Pimpinan dan Asisten Pimpinan |
| 2.1 Master/persediaan | Master bahan/supplier, perubahan minimum dan target, opname/validasi | D1,D4 | Indikator dan kartu stok ke Gudang, saldo dan batas stok ke 2.2 |
| 2.2 Kebutuhan/pengadaan | Saldo tersedia dan batas dari 2.1, bahan belum diserahkan per SPK dari 3.2, sisa PO/penerimaan dari 2.3, permintaan Gudang dan keputusan Asisten | D1,D4,D5,D6 | Saran beli, status pasokan, dan peringatan tenggat ke Gudang dan Produksi. PO ke Supplier. Restock ke 3.1. |
| 2.3 Penerimaan/QC bahan/retur | PO, jumlah lolos/ditolak, alasan penolakan, dokumen Supplier opsional | D5,D4 | Bukti penerimaan bernomor internal, retur, sisa kewajiban supplier, dan stok layak ke 2.1 |
| 2.4 Bahan/hasil produksi | Kebutuhan awal/tambahan SPK, data fisik, lolos final 3.4 | D4,D6,baca D7 | Penyerahan parsial/penuh, sisa bahan, dan penerimaan hasil ke 3.0 |
| 2.5 Pemenuhan/laporan Gudang | Pesanan/alokasi/kelayakan 1.3, metode dan alamat, data penyerahan fisik dan retur | D2,D3,D4,D8,baca D5 | Barang keluar dan surat jalan ke 1.4. Penjualan mencatat konfirmasi pelanggan pada 1.4. Laporan ke Pimpinan dan Asisten Pimpinan. |
| 3.1 Kebutuhan/SPK | Custom 1.3, Restock 2.2, rencana Kepala Produksi | D1,D2,D6 | Tugas/SPK; kebutuhan bahan ke 2.4 |
| 3.2 Bahan/pelaksanaan | BOM, target, keputusan rusak permanen 3.3, penyerahan 2.4 dan rencana pasokan 2.2 | D6 | Kebutuhan awal dan tambahan ke 2.2/2.4. Pengajuan hasil awal, perbaikan, dan pengganti ke 3.3. |
| 3.3 QC/rework | Pengajuan, spesifikasi/standar, keputusan QC/rusak, rework | D6,D7 | Hasil/instruksi perbaikan; final ke 3.4 |
| 3.4 Hasil/rekonsiliasi/laporan | Final, penerimaan Gudang, konsumsi/waste/kembali, penutupan | D6,D7,baca D4 | Hasil final ke 2.4; progres/kekurangan ke 1.4; laporan ke Pimpinan dan Asisten Pimpinan |

Laporan mempunyai sumber transaksi dan parameter periode. Tidak ada proses beroutput tanpa input. Nama aliran adalah dokumen, informasi, atau keputusan, bukan perpindahan barang atau daftar klik.

## DFD Level 3: 3.3 QC/rework

| Nomor | Proses | Input → keluaran |
|---|---|---|
| 3.3.1 | Validasi pengajuan | Data Operator + kapasitas lolos sebelumnya D6/D7 → antrean sah D7 |
| 3.3.2 | Pemeriksaan sebagian | Antrean D7 + spesifikasi/standar D2/D6 + keputusan Staf QC → hasil/sisa D7 |
| 3.3.3 | Perbaikan/QC ulang | Gagal D7 + tindakan Operator → pengajuan ber-parent D7 → 3.3.2 |
| 3.3.4 | Keputusan rusak permanen | Usulan QC + keputusan Kepala Produksi → jumlah rusak/alasan D7, jejak D9 |
| 3.3.5 | Hasil tahap/final | Pemeriksaan dan keputusan D7 → kapasitas tahap berikut D6; final ke 3.4 |

Balancing: pengajuan, standar/spesifikasi, keputusan pemeriksa dan tindakan rework masuk melalui batas 3.3; hasil lolos/gagal/rework/rusak dan final keluar melalui batas yang sama dengan Level 2. Store berulang diberi kode sama dan tanda duplikat. Gunakan garis horizontal/vertikal/siku-siku dengan persilangan minimal.
## Revisi kebutuhan dan batas kewenangan

Matriks ini merangkum kemampuan yang dicakup KF-01 sampai KF-21 pada [laporan sistem](LAPORAN-SISTEM-ISCP.md). Kebutuhan pada bagian selanjutnya merinci aturan per modul.

| KF lama | Perlakuan | Kemampuan sistem hasil finalisasi |
|---|---|---|
| KF-01–KF-04 | Dipertahankan | Autentikasi, master per peran, katalog, dan transaksi dengan snapshot harga serta alamat. |
| KF-03 | Ekspor katalog PDF | Penjualan mengunduh produk aktif seluruhnya, hasil filter, atau pilihan item. |
| KF-05 | Disederhanakan | Menyimpan satu bukti kesepakatan Custom per versi dan acuan desain. Berkas desain terpisah tersedia bila diperlukan. |
| KF-06 | Disederhanakan | Mencatat dan mengonfirmasi penerimaan serta refund aktual oleh Penjualan, menyimpan bukti tertunda dan riwayat keputusan. |
| KF-07–KF-08 | Integrasi standar bahan | Mengesahkan dan mereservasi pesanan, menangani revisi/pembatalan, dan menerbitkan SPK dari kebutuhan sah dengan acuan BOM bila tersedia. |
| KF-09 | Rencana, tambahan, dan realisasi | Simpan standar dan awal secara terpisah. Minta serta serahkan tambahan per tahap dan bandingkan pemakaian aktual, retur, dan selisih. |
| KF-10–KF-13 | QC dan pengganti | Operator menjalankan tahap dan mengajukan hasil. QC menentukan hasil dan Kepala Produksi menindaklanjuti rusak permanen. Pengganti melalui tahap/QC pada SPK yang sama dengan target awal. Gudang menerima hasil lolos final. |
| KF-14 | Pengeluaran dan penerimaan pengiriman | Menampilkan kelayakan pengeluaran, mencatat kirim/ambil, menerbitkan surat jalan dan memungkinkan Admin Penjualan mengonfirmasi penerimaan sebelum menyelesaikan pesanan. Retur merujuk surat jalan. |
| KF-15 | Pengajuan pembelian dan satu keputusan Asisten | Isi awal formulir berasal dari rekomendasi atau kebutuhan manual. Validasi ulang pasokan saat pengajuan, catat alasan tambahan dan keputusan Asisten dalam riwayat. |
| KF-16 | Menyatu dengan PO | Menghasilkan PO dari data permintaan, mencatat pengiriman ke supplier serta menyediakan catatan komunikasi opsional. |
| KF-17 | Penerimaan, inspeksi dan retur supplier | Nomor internal otomatis, dokumen supplier opsional, alasan wajib bila ditolak. Jumlah lolos mengurangi sisa PO dan menambah stok, termasuk saat penggantian pada PO yang sama. |
| KF-18 | Persediaan dan pengisian stok | Kepala Gudang menetapkan minimum dan target. Sistem menandai bahan/produk habis atau rendah, menyarankan pembelian bahan dan restock produk, serta mendukung kartu stok dan opname. |
| KF-19 | Harga, pembayaran, dan pengiriman | Asisten mengatur layanan, minimum antar, gratis ongkir, dan pembayaran langsung ke ekspedisi selain kebijakan DP. Harga diajukan Asisten dan diputus Pimpinan. Ketentuan pengiriman disalin ke pesanan saat disepakati. |
| KF-20 | Diperluas untuk pengawasan | Menyediakan laporan berfilter, cetak dan CSV untuk Pimpinan dengan izin baca. |
| KF-21 | Dipertahankan | Memvalidasi kuantitas dan izin, mencatat jejak perubahan dan mencegah pengiriman ulang. |

| Aksi tulis | Peran yang berwenang |
|---|---|
| Catat dan konfirmasi pembayaran/refund, kesepakatan, serta pengesahan | Admin Penjualan |
| Konfirmasi penerimaan barang pelanggan per surat jalan | Admin Penjualan |
| Ajukan harga atau tetapkan kebijakan pembayaran | Asisten Pimpinan |
| Setujui atau tolak pengajuan harga | Pimpinan |
| Ajukan barang, restock atau opname | Kepala Gudang |
| Putuskan permintaan dan konfirmasi PO ke supplier | Asisten Pimpinan |
| Rencanakan dan tutup SPK, putuskan rusak permanen | Kepala Produksi |
| Mulai tahap, kirim hasil, rework, dan catat pemakaian bahan | Operator yang ditugaskan |
| Periksa hasil tahap dan ajukan rusak permanen | Staf QC |
| Konfirmasi pergerakan fisik | Petugas Gudang dan Kepala Gudang |
| Kelola akun dan identitas perusahaan | Admin Sistem |

Pimpinan mempunyai akses dashboard, laporan, keputusan harga, dan pengelolaan sesi. Asisten memantau riwayat pembayaran. Gate yang sama diperiksa pada formulir, URL langsung, tindakan penyimpanan dan unduhan.

## ERD terintegrasi

> Pemetaan lengkap nama fisik baru di phpMyAdmin terhadap entitas ERD final serta Kamus Data berformat caption SKPL (`Nama Entitas (nama_tabel)`) tersedia pada [Kamus Data & Pemetaan Tabel](KAMUS-DATA-DAN-PEMETAAN-TABEL.md). Tata letak ERD final pada Draw.io tetap dipertahankan.

```mermaid
erDiagram
    pelanggan ||--o{ pesanan : memesan
    pesanan ||--o{ detail_pesanan : berisi
    pesanan ||--o{ kesepakatan_custom : memiliki_versi
    pesanan ||--o{ pembayaran : mencatat
    pesanan ||--o{ penyerahan : memenuhi
    penyerahan ||--o{ detail_penyerahan : menyerahkan
    detail_pesanan ||--o| alokasi_stok : dialokasikan
    detail_pesanan |o--o| kebutuhan_produksi : memicu_custom
    barang ||--o{ kebutuhan_produksi : meminta_produk
    kebutuhan_produksi ||--o{ spk_produksi : direncanakan
    spk_produksi ||--o{ kebutuhan_bahan_spk : memakai_bahan
    spk_produksi ||--o{ tahap_produksi : memiliki_tahap
    tahap_produksi ||--o{ pengajuan_qc : mengajukan
    pengajuan_qc ||--o{ pemeriksaan_qc : diperiksa
    spk_produksi |o--o{ pesanan_pembelian : kebutuhan_bahan
    pemasok ||--o{ pesanan_pembelian : memasok
    pesanan_pembelian ||--o{ detail_pembelian : merinci
    detail_pembelian ||--o{ penerimaan_pembelian : diterima
    barang ||--o{ mutasi_persediaan : berubah
    barang |o--o{ riwayat_harga : memiliki_riwayat
    riwayat_harga |o--o{ riwayat_harga : ditindaklanjuti
```

Riwayat harga (`riwayat_harga`) menyimpan pengajuan harga beserta keputusan Pimpinan dan riwayat lama dalam tabel yang sama. `source_proposal_id` dapat menghubungkan pengajuan dengan usulan lama. `pesanan.official_unit_price` menyimpan tarif acuan Custom untuk penawaran baru. `pembayaran.decision_note` menyimpan catatan verifikasi pembayaran. Diagram detail (`ERD-detail.mmd`) menampilkan kolom dan relasi fisik per tabel.

## Pembaruan implementasi tim — 26 Desember 2026

Katalog kini mempunyai preview/import idempotent, status verifikasi harga/opname, 109 referensi produk dan pengambilan foto lokal opt-in. Pada demo terpisah tersedia 51 foto produk; 58 URL lain adalah placeholder sumber. Harga dan saldo demo tetap simulasi.

Sejak penyederhanaan 28–29 Desember 2026, `Jadwal produksi` (`/jadwal-produksi`) dikelola penuh oleh **Kepala Produksi** berbasis **kapasitas produksi harian** (`schedule_allocations`, 1.000 pcs/hari + lembur opsional +200 pcs, lintas kategori pada satu lini, minimal 3 hari kerja khusus Custom, dan kalender kapasitas via tombol `Ubah jadwal` pada form SPK). Admin Penjualan tidak membuka menu `/jadwal-produksi` (`403`) dan cukup melihat ringkasan antrean serta estimasi/peringatan pada pesanan Custom; kesepakatan dan pengesahan Custom berjalan tanpa blokir slot pra-SPK. Transfer bahan membedakan persiapan, pengeluaran dan penerimaan akun Produksi; STH diterbitkan Kepala Produksi dan diterima fisik Petugas Gudang; Operator mencatat hasil & mengajukan QC dalam satu transaksi atomik; antrean QC hanya menampilkan hasil yang sudah diajukan Operator dengan tahap QC adaptif sesuai kategori produk. Dokumen mendukung A4/PDF dan akses per peran.

Pengujian integrasi awal (26 Desember) tercatat sebagai arsip di [HASIL-PENGUJIAN.md](../pengujian/HASIL-PENGUJIAN.md); status verifikasi penuh pasca-pembaruan finalisasi mencakup **SQLite + MySQL + browser 3 ukuran layar + LAN**.

Rincian implementasi, bukti dan fitur yang masih terbatas ada di [HASIL-PENGEMBANGAN-TIM.md](HASIL-PENGEMBANGAN-TIM.md). Cara menjalankan dan skenario terbaru ada di [PANDUAN-DEMO.md](PANDUAN-DEMO.md). ERD/schema teks dihasilkan otomatis dari migrasi aktual (**44 tabel bisnis/otorisasi** pada `schema-aktual.json` & `ERD-detail.mmd`); perbarui berkas Draw.io kelompok mengikuti daftar sinkronisasi di bawah.

## Pembaruan finalisasi sistem — 28 Desember 2026

- **Penyelesaian & proteksi selisih transit STB:** `resolveDiscrepancy` oleh Kepala Produksi atau Kepala Gudang (`waste` atau `shortage` transit) menutup status in-transit pada dokumen STB dengan alasan wajib, bukti opsional, cetakan A4/`?pdf=1`, tanpa menambah stok Gudang secara otomatis; `WorkOrder::hasInitialMaterials()` tetap menahan status SPK di `materials` jika fisik layak diterima masih kurang dari `initial_quantity` hingga bahan tambahan (`reason = transit`) diserahkan dan diterima fisik.
- **Pengembalian sisa material dua pihak (SRB):** Menambahkan `material_returns`, `material_return_lines`, dan `material_return_receipts`. Mutasi stok masuk Gudang baru tercipta saat Gudang mengonfirmasi penerimaan fisik; mendukung cetak A4 & `?pdf=1`.
- **Slot jadwal Restock & Reschedule terkontrol:** SPK Restock baru konsisten terdaftar ke `schedule_slots`, dan Kepala Produksi dapat mengubah jadwal (`Reschedule`) dengan alasan wajib, penguncian antrean eksklusif, serta proteksi progres berjalan.
- **Tanda tangan digital & pembersihan Expo:** Canvas tanda tangan dua pihak + pratinjau bukti dua kolom di STB, STH, SRB, dan Surat Jalan; tampilan dan seeder bersih dari kata demo/simulasi/latihan.
- **Pelacakan pesanan end-to-end, notifikasi antardivisi, tenggat & Efisiensi Produksi:** Panel kronologi 5 langkah transaksi aktual di detail pesanan, tabel `interdivision_notifications` dengan bel header & dialog lintas peran, badge terlambat/`<= 2 hari` pada Pesanan/SPK/PO/dashboard, serta tab laporan `efficiency` (FPY, rework, rusak, BOM vs aktual + `transit_loss`, ketepatan jadwal).
- **Penyederhanaan alur jadwal, harga Custom & UI/UX 4 tab SPK:** `schedule.request` dibatasi hanya untuk `production`; `sales` hanya memantau jadwal (*read-only*, `POST 403`). Kesepakatan & pengesahan Custom berjalan tanpa slot pra-SPK; jadwal langsung `confirmed` ditetapkan melalui modal **+ Tetapkan jadwal** atau langsung pada penerbitan SPK (Custom & Restock). Tarif Custom menjaga batas bawah diskon tanpa batas atas. Detail SPK diringkas menjadi 4 tab (`1. Kerja & Tahap`, `2. Bahan & Gudang`, `3. Mutu (QC) & Hasil Jadi (STH)`, `4. Desain, Rekonsiliasi & Tutup SPK`) dengan banner **Langkah Berikutnya**, modal `<dialog>` 2 kolom + signature pad `120px`, kontainer lebar penuh, serta stepper pelacakan pesanan 8 langkah (4×2 / 8×1).
- **Skema tabel `qc_inspections` & dokumen QC:** Migrasi additive `2026_12_29_000050_add_document_fields_to_qc_inspections.php` menambah kolom `number` (`QC-YYMM-XXXX`), `remaining_after`, `rework_qty`, `scrap_proposed_qty`, dan `scrap_reason` pada `qc_inspections` (**44 tabel bisnis/otorisasi** di `schema-aktual.json` & `ERD-detail.mmd`). Lembar Hasil Pemeriksaan QC (`/dokumen/qc/{id}` dan pratinjau pra-simpan `/produksi/qc/{submission}/lembar-preview`) memakai kop surat putih beraksen hijau tua dan tanda tangan Staf QC pemeriksa, sementara unggahan bukti bertanda tangan (`bukti_qc_path`) diwajibkan untuk pemeriksaan baru dan riwayat lama tanpa bukti tetap dipertahankan.
- **Ringkasan 9 peran tersinkronisasi:** `DashboardController` dan tampilan Ringkasan (`dashboard.blade.php`, `management-dashboard.blade.php`, `admin-dashboard.blade.php`) diselaraskan per peran berdasarkan transaksi aktual: Staf QC (4 kartu yang memisahkan jumlah pengajuan vs pcs + antrean aktif), Admin Penjualan (`Custom dalam produksi` & pesanan siap/dikirim), Kepala Produksi (kapasitas harian `DailyCapacity` & filter status terarah), Operator Produksi (terbatas SPK sendiri + akses terima bahan), Kepala Gudang (membedakan perjalanan pengiriman kolektif `MaterialDelivery`, jumlah SPK dalam pengiriman, dan kebutuhan bahan belum dijadwalkan), Petugas Gudang (pengiriman yang ditugaskan & tab masuk/keluar aktual), Asisten Pimpinan, Pimpinan (KPI terpadu sinkron dengan `Reports`), dan Admin Sistem.

## Checklist Sinkronisasi DFD & ERD Draw.io Kelompok

Gunakan daftar ini untuk menyelaraskan diagram Draw.io (`docs/diagram/ISCP-Kelompok.drawio`) dengan implementasi finalisasi sistem aktual (44 tabel bisnis):

1. **Entitas/Tabel Baru pada ERD:**
   - **SRB (Pengembalian Sisa Bahan Dua Pihak):** Tambahkan `material_returns` (FK `work_order_id`, `created_by`, `cancelled_by`, `ttd_pengirim_path`), `material_return_lines` (FK `material_return_id`, `material_requirement_id`, kolom `quantity`, `received`), dan `material_return_receipts` (FK `material_return_line_id`, `received_by`, kolom `quantity`, `ttd_penerima_path`, `bukti_terima_path`). Relasi: `work_orders ||--o{ material_returns`, `material_returns ||--o{ material_return_lines`, `material_return_lines ||--o{ material_return_receipts`.
   - **Kapasitas Produksi Harian:** Tambahkan `schedule_allocations` (FK `schedule_slot_id`, `work_order_id`, `schedule_resource_id`, kolom `work_date`, `quantity`, `used_load`, `is_overtime`). Relasi: `schedule_slots ||--o{ schedule_allocations`, `work_orders ||--o{ schedule_allocations`, `schedule_resources ||--o{ schedule_allocations`.
   - **Pengiriman Bahan Kolektif:** Tambahkan `material_deliveries` (`number` `KRM-YYMM-XXXX`, `scheduled_date`, `scheduled_time`, `delivery_type`, `reason`, `assigned_to`, `dispatched_by`, `dispatched_at`, `bukti_keluar_path`, `cancelled_at`) dan `material_delivery_items` (FK `material_delivery_id`, `work_order_id`, `material_requirement_id`, `material_addition_id`, `planned_quantity`, `dispatched_quantity`). Relasi: `material_deliveries ||--o{ material_delivery_items`, `material_deliveries |o--o{ material_transfers`.
   - **Notifikasi Antardivisi:** Tambahkan `interdivision_notifications` (FK `user_id`, `actor_id`, kolom `event_key`, `title`, `message`, `url`, `subject_type`, `subject_id`, `read_at`) terhubung ke `users`.
2. **Perluasan Kolom Penting di ERD:**
   - `orders`: `due_date` nullable (opsional untuk Ready Stock ambil sendiri).
   - `schedule_resources`: tambah `daily_capacity`, `overtime_limit`, `work_days`, `category_capacities`.
   - `material_transfers`: tambah `material_delivery_id` (FK nullable ke `material_deliveries`) dan `bukti_keluar_path`.
   - `material_transfer_lines`: tambah `discrepancy_quantity`, `discrepancy_disposition`, `discrepancy_reason`, `discrepancy_proof_path`, `discrepancy_resolved_by`, `discrepancy_resolved_at`.
   - `material_requirements`: tambah `transit_loss`, `initial_quantity`, `standard_quantity`, `dasar_perhitungan`.
   - `schedule_slots`: tambah `rescheduled_by`, `rescheduled_at`, `reschedule_reason`.
   - `qc_inspections`: tambah `number` (`QC-YYMM-XXXX`), `remaining_after`, `rework_qty`, `scrap_proposed_qty`, `scrap_reason`, `bukti_qc_path`.
   - `shipments`, `material_transfers`, `material_transfer_receipts`, `output_handovers` (`bukti_serah_path`), `output_receipts`, `material_returns`, `material_return_receipts`: tambah kolom bukti/tanda tangan (`ttd_gudang_path`, `ttd_penerima_path`, `ttd_pengirim_path`, `bukti_keluar_path`, `bukti_penerimaan_path`, `bukti_terima_path`).
3. **Pembaruan Aliran Data di DFD Level 0, 1, dan 2:**
   - **Proses 2.4 ↔ 3.2/3.4 (STB & SRB):** Tambahkan aliran *Usulan & bukti selisih transit STB* (`waste`/`shortage`) dan *Dokumen pengajuan SRB → Konfirmasi fisik SRB* (mutasi ke `D4 stock_movements` hanya terjadi setelah konfirmasi Gudang).
   - **Proses 3.1 (Reschedule & Slot Restock):** Aliran *Kebutuhan Restock (2.2) → Slot Jadwal (3.1)* serta *Perubahan & alasan Reschedule (3.1 → D6/D9)*.
   - **Proses 1.4 / 2.4 / 2.5 / 3.3 / 3.4 (Notifikasi & Pelacakan Lintas Divisi):** Tambahkan aliran *Sinyal peristiwa & tautan kerja (`D9 interdivision_notifications`)* antar Penjualan (1.0), Gudang (2.0), dan Produksi/QC (3.0), serta aliran agregat **Pelacakan End-to-End Pesanan (1.4)** dan **Laporan Efisiensi Produksi (3.4 → Pimpinan/Asisten)**.
