# Pemetaan Tabel Database, Penelusuran Alur Gudang, dan Kamus Data SKPL

Pembaruan 1 Januari 2027 · Branch `satrio` · Skema aktual MySQL (`cvpaperbagnew`) dan SQLite demo (`database/demo.sqlite`).

Dokumen ini menyelaraskan seluruh nama fisik tabel bisnis pada phpMyAdmin dengan entitas bisnis pada **ERD final** (`docs/diagram/ISCP-Kelompok.drawio`: halaman *ERD Terintegrasi*, *ERD Penjualan*, *ERD Gudang*, dan *ERD Produksi*) tanpa mengubah tata letak ERD final yang telah disetujui dan tanpa menghapus data transaksi yang sudah ada.

## 1. Penelusuran Fungsi Tabel Baru dan Perbedaan Entitas Gudang

### Perbedaan `Penyerahan`, `Pengiriman Bahan`, dan `Serah Bahan`

| Konsep / Entitas ERD | Tabel fisik akhir | Yang menyerahkan | Yang menerima | Transaksi yang dicatat |
|---|---|---|---|---|
| **Penyerahan** | `penyerahan`, `detail_penyerahan` | Petugas Gudang | Pelanggan (konfirmasi penerimaan dicatat Petugas Gudang untuk ambil sendiri, atau Admin Penjualan untuk antar/ekspedisi) | Pengeluaran barang jadi kepada pelanggan (`SJ-...` / bukti pengambilan), mengurangi `reserved` dan `stock` barang jadi pada `mutasi_persediaan`. |
| **Pengiriman Bahan** | `pengiriman_bahan`, `detail_pengiriman_bahan` | Kepala Gudang menjadwalkan (`created_by`) dan menugaskan Petugas Gudang (`assigned_to`) untuk mengeluarkan bahan (`dispatched_by`) | Dikelompokkan untuk pengambilan fisik Gudang lalu diterbitkan menjadi dokumen `serah_bahan` (STB) per SPK | Jadwal pengiriman bahan kolektif (`KRM-YYMM-XXXX`) yang menggabungkan kebutuhan beberapa SPK agar Petugas Gudang mengambil bahan sekaligus tanpa menggandakan pengurangan stok. |
| **Serah Bahan** | `serah_bahan`, `detail_serah_bahan`, `penerimaan_serah_bahan` | Petugas Gudang (`issued_by`, `bukti_keluar_path`, `ttd_pengirim_path`) | Operator Produksi yang ditugaskan pada SPK (`received_by`, `bukti_terima_path`) | Dokumen Serah Terima Bahan (`STB-...`) per satu SPK, rincian kuantitas bahan, penyelesaian selisih transit, dan penerimaan fisik bertahap di area Produksi. |

### Fungsi Tiga Tabel Baru pada phpMyAdmin

1. **`pengiriman_bahan`** (sebelumnya `material_deliveries`): Tabel induk jadwal pengiriman bahan kolektif (`KRM-YYMM-XXXX`) yang memisahkan perencana (Kepala Gudang) dan petugas pelaksana lapangan (Petugas Gudang), menyimpan tanggal/jam rencana, bukti pengeluaran gabungan, serta status pembatalan/keberangkatan.
2. **`detail_pengiriman_bahan`** (sebelumnya `material_delivery_items`): Tabel rincian yang menghubungkan `pengiriman_bahan` ke `spk_produksi`, `kebutuhan_bahan_spk`, dan `tambahan_bahan_spk` (opsional) dengan kolom `planned_quantity` dan `dispatched_quantity` untuk mencegah alokasi ganda atas stok bebas yang sama.
3. **`alokasi_jadwal_produksi`** (sebelumnya `schedule_allocations`): Tabel rincian jadwal kapasitas harian per tanggal kerja (`work_date`), kategori produk, kuantitas normal, kuantitas lembur (`overtime_qty`), dan realisasi selesai (`completed_qty`) milik `jadwal_produksi` / `spk_produksi` agar kapasitas 1 lini produksi terbagi akurat lintas kategori.

## 2. Tabel Pemetaan Final (44 Tabel Bisnis/Otorisasi + 8 Tabel Infrastruktur)

| Nama lama | Entitas ERD | Nama akhir di phpMyAdmin | Alasan |
|---|---|---|---|
| `customers` | Pelanggan | `pelanggan` | Sesuai entitas Pelanggan pada ERD Terintegrasi & ERD Penjualan. |
| `orders` | Pesanan | `pesanan` | Sesuai entitas Pesanan pada ERD Terintegrasi & ERD Penjualan. |
| `order_lines` | Detail Pesanan | `detail_pesanan` | Sesuai entitas Detail Pesanan pada ERD Terintegrasi, Penjualan, Gudang, dan Produksi. |
| `agreements` | Kesepakatan Custom | `kesepakatan_custom` | Sesuai entitas Kesepakatan Custom pada ERD (versi kesepakatan, snapshot harga/spesifikasi, bukti, dan desain final). |
| `order_revisions` | Revisi Pesanan | `revisi_pesanan` | Sesuai entitas Revisi Pesanan pada ERD Penjualan. |
| `payments` | Pembayaran | `pembayaran` | Sesuai entitas Pembayaran pada ERD Terintegrasi & Penjualan (penerimaan dan refund). |
| `reservations` | Alokasi Stok | `alokasi_stok` | Sesuai entitas Alokasi Stok pada ERD Terintegrasi, Penjualan, dan Gudang. |
| `shipments` | Penyerahan | `penyerahan` | Sesuai entitas Penyerahan pada ERD Terintegrasi & Penjualan (pengeluaran produk jadi oleh Petugas Gudang ke Pelanggan beserta surat jalan dan bukti terima). |
| `shipment_lines` | Detail Penyerahan | `detail_penyerahan` | Sesuai entitas Detail Penyerahan pada ERD Penjualan (rincian barang keluar dan retur per surat jalan). |
| `items` | Barang | `barang` | Sesuai entitas Barang pada keempat halaman ERD (produk standar, bahan baku, custom, dan template BOM). |
| `boms` | Standar Bahan (BOM) | `standar_bahan_bom` | Sesuai entitas Standar Bahan (BOM) pada ERD dengan mempertahankan istilah `bom`. |
| `price_proposals` | Riwayat Harga | `riwayat_harga` | Sesuai entitas Riwayat Harga pada ERD Penjualan (penetapan dan riwayat usulan harga). |
| `production_requests` | Kebutuhan Produksi | `kebutuhan_produksi` | Sesuai entitas Kebutuhan Produksi pada keempat halaman ERD (kebutuhan Custom dan Restock). |
| `work_orders` | SPK Produksi | `spk_produksi` | Sesuai entitas SPK Produksi pada keempat halaman ERD dengan mempertahankan istilah `spk`. |
| `schedule_slots` | Jadwal Produksi | `jadwal_produksi` | Sesuai entitas Jadwal Produksi pada ERD Produksi. |
| `schedule_resources` | Pendukung Jadwal Produksi (tidak digambar sebagai kotak terpisah di ERD) | `lini_produksi` | Tabel pendukung parameter lini produksi dan kapasitas harian (kapasitas normal, batas lembur, hari kerja, kapasitas kategori) acuan `jadwal_produksi`. |
| `schedule_allocations` | Rincian Jadwal Produksi (belum ada kotak terpisah di ERD) | `alokasi_jadwal_produksi` | Tabel rincian pembagian kapasitas harian per tanggal kerja untuk tiap `jadwal_produksi` dan `spk_produksi` guna mencegah bentrok/kelebihan kapasitas. |
| `stages` | Tahap Produksi | `tahap_produksi` | Sesuai entitas Tahap Produksi pada ERD Terintegrasi & Produksi. |
| `production_daily_logs` | Pendukung Tahap Produksi (tidak digambar terpisah di ERD) | `log_produksi_harian` | Tabel pendukung catatan realisasi harian operator per `tahap_produksi` (target, jumlah hasil, jam mulai/selesai, kendala). |
| `production_log_allocations` | Pendukung Tahap Produksi & Pengajuan QC (tidak digambar terpisah di ERD) | `alokasi_log_produksi` | Tabel penghubung alokasi kuantitas dari `log_produksi_harian` ke `pengajuan_qc` agar hasil tidak terhitung ganda. |
| `qc_submissions` | Pengajuan QC | `pengajuan_qc` | Sesuai entitas Pengajuan QC pada ERD Terintegrasi & Produksi dengan mempertahankan istilah `qc`. |
| `qc_inspections` | Pemeriksaan QC | `pemeriksaan_qc` | Sesuai entitas Pemeriksaan QC pada ERD Terintegrasi & Produksi (nomor QC, lolos/gagal, cacat, rework, usulan rusak, bukti QC). |
| `material_requirements` | Kebutuhan Bahan SPK | `kebutuhan_bahan_spk` | Sesuai entitas Kebutuhan Bahan SPK pada ERD Terintegrasi, Gudang, dan Produksi. |
| `material_additions` | Tambahan Bahan SPK | `tambahan_bahan_spk` | Sesuai entitas Tambahan Bahan SPK pada ERD Produksi. |
| `material_deliveries` | Pengiriman Bahan | `pengiriman_bahan` | Sesuai entitas Pengiriman Bahan pada ERD Gudang (jadwal ambil bahan kolektif `KRM` dari Kepala Gudang ke Petugas Gudang lintas SPK). |
| `material_delivery_items` | Rincian Pengiriman Bahan (turunan Pengiriman Bahan) | `detail_pengiriman_bahan` | Tabel rincian item SPK, `kebutuhan_bahan_spk`, dan `tambahan_bahan_spk` yang dijadwalkan dalam satu dokumen `pengiriman_bahan`. |
| `material_transfers` | Serah Bahan | `serah_bahan` | Sesuai entitas Serah Bahan pada ERD Gudang (dokumen STB per SPK dari Petugas Gudang ke Operator Produksi). |
| `material_transfer_lines` | Rincian Serah Bahan (turunan Serah Bahan) | `detail_serah_bahan` | Tabel rincian baris bahan yang diserahkan beserta catatan penyelesaian selisih transit pada dokumen STB (`serah_bahan`). |
| `material_transfer_receipts` | Penerimaan Serah Bahan (turunan Serah Bahan) | `penerimaan_serah_bahan` | Tabel konfirmasi penerimaan fisik bahan secara parsial/penuh oleh Operator Produksi atas `detail_serah_bahan`. |
| `material_returns` | Pendukung Kebutuhan Bahan SPK / Retur Sisa Bahan (tidak digambar terpisah di ERD) | `pengembalian_bahan` | Tabel induk dokumen SRB pengembalian sisa bahan layak pakai dari Produksi kembali ke Gudang. |
| `material_return_lines` | Rincian Pengembalian Bahan (turunan Pengembalian Bahan) | `detail_pengembalian_bahan` | Tabel rincian bahan dan kuantitas pengembalian pada dokumen SRB (`pengembalian_bahan`). |
| `material_return_receipts` | Penerimaan Pengembalian Bahan (turunan Pengembalian Bahan) | `penerimaan_pengembalian_bahan` | Tabel konfirmasi penerimaan fisik sisa bahan oleh Petugas Gudang yang menambah stok persediaan. |
| `output_handovers` | Serah Hasil Produksi | `serah_hasil_produksi` | Sesuai entitas Serah Hasil Produksi pada ERD Produksi (dokumen STH hasil lolos QC final siap dijemput Gudang). |
| `output_receipts` | Penerimaan Serah Hasil Produksi (turunan Serah Hasil Produksi) | `penerimaan_hasil_produksi` | Tabel konfirmasi penerimaan fisik barang jadi hasil produksi oleh Petugas Gudang atas `serah_hasil_produksi`. |
| `suppliers` | Pemasok | `pemasok` | Sesuai entitas Pemasok pada ERD Terintegrasi & ERD Gudang. |
| `purchase_orders` | Pesanan Pembelian | `pesanan_pembelian` | Sesuai entitas Pesanan Pembelian pada ERD Terintegrasi, Gudang, dan Produksi. |
| `purchase_lines` | Detail Pembelian | `detail_pembelian` | Sesuai entitas Detail Pembelian pada ERD Terintegrasi & ERD Gudang. |
| `purchase_receipts` | Penerimaan Pembelian | `penerimaan_pembelian` | Sesuai entitas Penerimaan Pembelian pada ERD Terintegrasi & ERD Gudang. |
| `stock_movements` | Mutasi Persediaan | `mutasi_persediaan` | Sesuai entitas Mutasi Persediaan pada ERD Terintegrasi & ERD Gudang. |
| `users` | Pengguna | `pengguna` | Sesuai entitas Pengguna pada ERD Penjualan, Gudang, dan Produksi (menyimpan akun, peran, dan status aktif). |
| `settings` | Tabel pendukung kebijakan & identitas (tidak digambar di ERD) | `pengaturan` | Menyimpan konfigurasi bisnis (harga dasar Custom, persen DP, batas negosiasi, ongkir, identitas perusahaan). |
| `interdivision_notifications` | Tabel pendukung notifikasi lintas peran (tidak digambar di ERD) | `notifikasi_antardivisi` | Menyimpan notifikasi alur kerja lintas peran (SPK terbit, STB dikirim, hasil QC, STH siap jemput, siap kirim). |
| `audit_events` | Tabel pendukung audit & lampiran awal (tidak digambar di ERD) | `jejak_audit` | Mencatat log audit tindakan pengguna dan referensi desain awal pesanan. |
| `operations` | Tabel pendukung teknis idempotensi (tidak digambar di ERD) | `token_operasi` | Menyimpan token UUID idempotensi untuk mencegah eksekusi transaksi ganda saat retry/klik ulang. |

### Tabel Infrastruktur Laravel yang Dipertahankan (8 Tabel)

| Nama tabel di phpMyAdmin | Fungsi teknis Laravel |
|---|---|
| `migrations` | Riwayat versi migrasi skema database Laravel (dipertahankan agar instalasi dengan transaksi lama tetap dapat dimutakhirkan). |
| `cache` | Penyimpanan cache aplikasi Laravel. |
| `cache_locks` | Kunci pengaman konkurensi cache driver database. |
| `jobs` | Antrean pekerjaan latar belakang Laravel. |
| `job_batches` | Pelacakan kelompok job antrean Laravel. |
| `failed_jobs` | Catatan job antrean Laravel yang gagal. |
| `sessions` | Penyimpanan sesi autentikasi pengguna aplikasi web. |
| `password_reset_tokens` | Token reset kata sandi bawaan Laravel. |

## 3. Kamus Data Skema Akhir (Format Caption SKPL)

Seluruh tabel dan atribut di bawah dihasilkan langsung dari skema fisik akhir MySQL `cvpaperbagnew` ([schema-aktual.json](../data/schema-aktual.json)) dan menggunakan format caption SKPL *Nama Entitas (`nama_tabel`)*.

### Pelanggan (`pelanggan`)

| Kolom | Tipe data | Wajib | Default | Kunci / Referensi | Indeks |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | Ya | - | PK | - |
| `name` | `varchar(255)` | Ya | - | - | - |
| `phone` | `varchar(255)` | Tidak | - | - | - |
| `address` | `text` | Tidak | - | - | - |
| `notes` | `text` | Tidak | - | - | - |
| `created_at` | `timestamp` | Tidak | - | - | - |
| `updated_at` | `timestamp` | Tidak | - | - | - |

### Pesanan (`pesanan`)

| Kolom | Tipe data | Wajib | Default | Kunci / Referensi | Indeks |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | Ya | - | PK | - |
| `number` | `varchar(255)` | Ya | - | - | UNIQUE (number) |
| `type` | `varchar(255)` | Ya | - | - | INDEX (type) |
| `customer_id` | `bigint unsigned` | Ya | - | FK -> `pelanggan.id` | INDEX (customer_id) |
| `customer_name` | `varchar(255)` | Ya | - | - | - |
| `address` | `text` | Ya | - | - | - |
| `delivery_method` | `varchar(255)` | Ya | - | - | - |
| `title` | `varchar(255)` | Ya | - | - | - |
| `status` | `varchar(255)` | Ya | `draft` | - | INDEX (status) |
| `due_date` | `date` | Tidak | - | - | - |
| `total` | `bigint unsigned` | Ya | - | - | - |
| `deposit_percent` | `tinyint unsigned` | Ya | `50` | - | - |
| `specification` | `json` | Tidak | - | - | - |
| `version` | `int unsigned` | Ya | `1` | - | - |
| `notes` | `text` | Tidak | - | - | - |
| `confirmed_at` | `timestamp` | Tidak | - | - | - |
| `created_by` | `bigint unsigned` | Ya | - | FK -> `pengguna.id` | INDEX (created_by) |
| `created_at` | `timestamp` | Tidak | - | - | - |
| `updated_at` | `timestamp` | Tidak | - | - | - |
| `waiting_stock` | `tinyint(1)` | Ya | `0` | - | - |
| `official_unit_price` | `bigint unsigned` | Tidak | - | - | - |
| `ongkos_kirim` | `bigint unsigned` | Ya | `0` | - | - |
| `ketentuan_pengiriman` | `json` | Tidak | - | - | - |
| `produk_acuan_id` | `bigint unsigned` | Tidak | - | FK -> `barang.id` | INDEX (produk_acuan_id) |
| `draft_design_path` | `varchar(255)` | Tidak | - | - | - |
| `requires_schedule` | `tinyint(1)` | Ya | `0` | - | - |

### Detail Pesanan (`detail_pesanan`)

| Kolom | Tipe data | Wajib | Default | Kunci / Referensi | Indeks |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | Ya | - | PK | - |
| `order_id` | `bigint unsigned` | Ya | - | FK -> `pesanan.id` | INDEX (order_id) |
| `item_id` | `bigint unsigned` | Ya | - | FK -> `barang.id` | INDEX (item_id) |
| `name` | `varchar(255)` | Ya | - | - | - |
| `quantity` | `int unsigned` | Ya | - | - | - |
| `unit_price` | `bigint unsigned` | Ya | - | - | - |
| `delivered` | `int unsigned` | Ya | `0` | - | - |
| `created_at` | `timestamp` | Tidak | - | - | - |
| `updated_at` | `timestamp` | Tidak | - | - | - |
| `active` | `tinyint(1)` | Ya | `1` | - | INDEX (active) |

### Kesepakatan Custom (`kesepakatan_custom`)

| Kolom | Tipe data | Wajib | Default | Kunci / Referensi | Indeks |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | Ya | - | PK | - |
| `order_id` | `bigint unsigned` | Ya | - | FK -> `pesanan.id` | UNIQUE (order_id, version) |
| `version` | `int unsigned` | Ya | - | - | UNIQUE (order_id, version) |
| `snapshot` | `json` | Ya | - | - | - |
| `channel` | `varchar(255)` | Ya | - | - | - |
| `contact` | `varchar(255)` | Ya | - | - | - |
| `agreed_at` | `timestamp` | Ya | - | - | - |
| `proof_path` | `varchar(255)` | Ya | - | - | - |
| `design_path` | `varchar(255)` | Ya | - | - | - |
| `created_by` | `bigint unsigned` | Ya | - | FK -> `pengguna.id` | INDEX (created_by) |
| `created_at` | `timestamp` | Tidak | - | - | - |
| `updated_at` | `timestamp` | Tidak | - | - | - |

### Revisi Pesanan (`revisi_pesanan`)

| Kolom | Tipe data | Wajib | Default | Kunci / Referensi | Indeks |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | Ya | - | PK | - |
| `order_id` | `bigint unsigned` | Ya | - | FK -> `pesanan.id` | INDEX (order_id) |
| `proposal` | `json` | Ya | - | - | - |
| `reason` | `text` | Ya | - | - | - |
| `status` | `varchar(255)` | Ya | `pending` | - | - |
| `decision_reason` | `text` | Tidak | - | - | - |
| `requested_by` | `bigint unsigned` | Ya | - | FK -> `pengguna.id` | INDEX (requested_by) |
| `decided_by` | `bigint unsigned` | Tidak | - | FK -> `pengguna.id` | INDEX (decided_by) |
| `decided_at` | `timestamp` | Tidak | - | - | - |
| `created_at` | `timestamp` | Tidak | - | - | - |
| `updated_at` | `timestamp` | Tidak | - | - | - |

### Pembayaran (`pembayaran`)

| Kolom | Tipe data | Wajib | Default | Kunci / Referensi | Indeks |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | Ya | - | PK | - |
| `order_id` | `bigint unsigned` | Ya | - | FK -> `pesanan.id` | INDEX (order_id) |
| `kind` | `varchar(255)` | Ya | `receipt` | - | - |
| `amount` | `bigint unsigned` | Ya | - | - | - |
| `method` | `varchar(255)` | Ya | - | - | - |
| `reference` | `varchar(255)` | Ya | - | - | - |
| `proof_path` | `varchar(255)` | Tidak | - | - | - |
| `status` | `varchar(255)` | Ya | `pending` | - | INDEX (status) |
| `notes` | `text` | Tidak | - | - | - |
| `created_by` | `bigint unsigned` | Ya | - | FK -> `pengguna.id` | INDEX (created_by) |
| `verified_by` | `bigint unsigned` | Tidak | - | FK -> `pengguna.id` | INDEX (verified_by) |
| `verified_at` | `timestamp` | Tidak | - | - | - |
| `created_at` | `timestamp` | Tidak | - | - | - |
| `updated_at` | `timestamp` | Tidak | - | - | - |
| `decision_note` | `text` | Tidak | - | - | - |

### Alokasi Stok (`alokasi_stok`)

| Kolom | Tipe data | Wajib | Default | Kunci / Referensi | Indeks |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | Ya | - | PK | - |
| `order_line_id` | `bigint unsigned` | Ya | - | FK -> `detail_pesanan.id` | UNIQUE (order_line_id) |
| `item_id` | `bigint unsigned` | Ya | - | FK -> `barang.id` | INDEX (item_id) |
| `quantity` | `decimal(14,3)` | Ya | - | - | - |
| `created_at` | `timestamp` | Tidak | - | - | - |
| `updated_at` | `timestamp` | Tidak | - | - | - |

### Penyerahan (`penyerahan`)

| Kolom | Tipe data | Wajib | Default | Kunci / Referensi | Indeks |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | Ya | - | PK | - |
| `number` | `varchar(255)` | Ya | - | - | UNIQUE (number) |
| `order_id` | `bigint unsigned` | Ya | - | FK -> `pesanan.id` | INDEX (order_id) |
| `recipient` | `varchar(255)` | Ya | - | - | - |
| `reference` | `varchar(255)` | Tidak | - | - | - |
| `notes` | `text` | Tidak | - | - | - |
| `created_by` | `bigint unsigned` | Ya | - | FK -> `pengguna.id` | INDEX (created_by) |
| `created_at` | `timestamp` | Tidak | - | - | - |
| `updated_at` | `timestamp` | Tidak | - | - | - |
| `nama_ekspedisi` | `varchar(150)` | Tidak | - | - | - |
| `waktu_kirim` | `timestamp` | Tidak | - | - | - |
| `waktu_diterima` | `timestamp` | Tidak | - | - | - |
| `diterima_oleh` | `varchar(150)` | Tidak | - | - | - |
| `dikonfirmasi_oleh` | `bigint unsigned` | Tidak | - | FK -> `pengguna.id` | INDEX (dikonfirmasi_oleh) |
| `catatan_penerimaan` | `text` | Tidak | - | - | - |
| `sumber_konfirmasi` | `varchar(24)` | Tidak | - | - | - |
| `bukti_penerimaan_path` | `varchar(255)` | Tidak | - | - | - |
| `dikonfirmasi_pada` | `timestamp` | Tidak | - | - | - |
| `requires_receipt` | `tinyint(1)` | Ya | `0` | - | - |
| `nama_kurir` | `varchar(150)` | Tidak | - | - | - |
| `bukti_keluar_path` | `varchar(255)` | Tidak | - | - | - |
| `ttd_gudang_path` | `varchar(255)` | Tidak | - | - | - |
| `ttd_penerima_path` | `varchar(255)` | Tidak | - | - | - |

### Detail Penyerahan (`detail_penyerahan`)

| Kolom | Tipe data | Wajib | Default | Kunci / Referensi | Indeks |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | Ya | - | PK | - |
| `shipment_id` | `bigint unsigned` | Ya | - | FK -> `penyerahan.id` | INDEX (shipment_id) |
| `order_line_id` | `bigint unsigned` | Ya | - | FK -> `detail_pesanan.id` | INDEX (order_line_id) |
| `quantity` | `int unsigned` | Ya | - | - | - |
| `returned` | `int unsigned` | Ya | `0` | - | - |

### Barang (`barang`)

| Kolom | Tipe data | Wajib | Default | Kunci / Referensi | Indeks |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | Ya | - | PK | - |
| `code` | `varchar(255)` | Ya | - | - | UNIQUE (code) |
| `name` | `varchar(255)` | Ya | - | - | - |
| `kind` | `varchar(255)` | Ya | - | - | INDEX (kind) |
| `unit` | `varchar(255)` | Ya | `pcs` | - | - |
| `material` | `varchar(255)` | Tidak | - | - | - |
| `dimensions` | `varchar(255)` | Tidak | - | - | - |
| `color` | `varchar(255)` | Ya | `kraft` | - | - |
| `price` | `bigint unsigned` | Ya | `0` | - | - |
| `stock` | `decimal(14,3)` | Ya | `0.000` | - | - |
| `reserved` | `decimal(14,3)` | Ya | `0.000` | - | - |
| `minimum` | `decimal(14,3)` | Ya | `0.000` | - | - |
| `target` | `decimal(14,3)` | Ya | `0.000` | - | - |
| `location` | `varchar(255)` | Ya | `Gudang utama` | - | - |
| `supplier_id` | `bigint unsigned` | Tidak | - | FK -> `pemasok.id` | INDEX (supplier_id) |
| `created_at` | `timestamp` | Tidak | - | - | - |
| `updated_at` | `timestamp` | Tidak | - | - | - |
| `active` | `tinyint(1)` | Ya | `1` | - | - |
| `photo_path` | `varchar(255)` | Tidak | - | - | - |
| `bom_updated_at` | `timestamp` | Tidak | - | - | - |
| `spesifikasi_bom` | `json` | Tidak | - | - | - |
| `catalog_source_id` | `varchar(255)` | Tidak | - | - | UNIQUE (catalog_source_id) |
| `catalog_metadata` | `json` | Tidak | - | - | - |
| `catalog_price` | `bigint unsigned` | Tidak | - | - | - |
| `stock_verified_at` | `timestamp` | Tidak | - | - | - |
| `price_verified_at` | `timestamp` | Tidak | - | - | - |

### Standar Bahan BOM (`standar_bahan_bom`)

| Kolom | Tipe data | Wajib | Default | Kunci / Referensi | Indeks |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | Ya | - | PK | - |
| `item_id` | `bigint unsigned` | Ya | - | FK -> `barang.id` | UNIQUE (item_id, material_id) |
| `material_id` | `bigint unsigned` | Ya | - | FK -> `barang.id` | UNIQUE (item_id, material_id); INDEX (material_id) |
| `per_unit` | `decimal(12,5)` | Ya | - | - | - |
| `cadangan_persen` | `decimal(5,2)` | Ya | `0.00` | - | - |
| `catatan` | `text` | Tidak | - | - | - |

### Riwayat Harga (`riwayat_harga`)

| Kolom | Tipe data | Wajib | Default | Kunci / Referensi | Indeks |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | Ya | - | PK | - |
| `item_id` | `bigint unsigned` | Tidak | - | FK -> `barang.id` | INDEX (item_id) |
| `previous_price` | `bigint unsigned` | Ya | - | - | - |
| `proposed_price` | `bigint unsigned` | Ya | - | - | - |
| `reason` | `text` | Ya | - | - | - |
| `status` | `varchar(255)` | Ya | `pending` | - | INDEX (status) |
| `created_by` | `bigint unsigned` | Ya | - | FK -> `pengguna.id` | INDEX (created_by) |
| `decided_by` | `bigint unsigned` | Tidak | - | FK -> `pengguna.id` | INDEX (decided_by) |
| `decision_note` | `text` | Tidak | - | - | - |
| `decided_at` | `timestamp` | Tidak | - | - | - |
| `created_at` | `timestamp` | Tidak | - | - | - |
| `updated_at` | `timestamp` | Tidak | - | - | - |
| `source_proposal_id` | `bigint unsigned` | Tidak | - | FK -> `riwayat_harga.id` | INDEX (source_proposal_id) |

### Kebutuhan Produksi (`kebutuhan_produksi`)

| Kolom | Tipe data | Wajib | Default | Kunci / Referensi | Indeks |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | Ya | - | PK | - |
| `number` | `varchar(255)` | Ya | - | - | UNIQUE (number) |
| `type` | `varchar(255)` | Ya | - | - | - |
| `order_line_id` | `bigint unsigned` | Tidak | - | FK -> `detail_pesanan.id` | UNIQUE (order_line_id) |
| `item_id` | `bigint unsigned` | Ya | - | FK -> `barang.id` | INDEX (item_id) |
| `quantity` | `int unsigned` | Ya | - | - | - |
| `due_date` | `date` | Ya | - | - | - |
| `reason` | `text` | Tidak | - | - | - |
| `created_at` | `timestamp` | Tidak | - | - | - |
| `updated_at` | `timestamp` | Tidak | - | - | - |

### SPK Produksi (`spk_produksi`)

| Kolom | Tipe data | Wajib | Default | Kunci / Referensi | Indeks |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | Ya | - | PK | - |
| `number` | `varchar(255)` | Ya | - | - | UNIQUE (number) |
| `production_request_id` | `bigint unsigned` | Ya | - | FK -> `kebutuhan_produksi.id` | INDEX (production_request_id) |
| `agreement_id` | `bigint unsigned` | Tidak | - | FK -> `kesepakatan_custom.id` | INDEX (agreement_id) |
| `quantity` | `int unsigned` | Ya | - | - | - |
| `operator_id` | `bigint unsigned` | Ya | - | FK -> `pengguna.id` | INDEX (operator_id) |
| `start_date` | `date` | Ya | - | - | - |
| `due_date` | `date` | Ya | - | - | - |
| `status` | `varchar(255)` | Ya | `materials` | - | INDEX (status) |
| `priority` | `varchar(255)` | Ya | `normal` | - | - |
| `quality_standard` | `text` | Ya | - | - | - |
| `received` | `int unsigned` | Ya | `0` | - | - |
| `closing_reason` | `text` | Tidak | - | - | - |
| `created_by` | `bigint unsigned` | Ya | - | FK -> `pengguna.id` | INDEX (created_by) |
| `created_at` | `timestamp` | Tidak | - | - | - |
| `updated_at` | `timestamp` | Tidak | - | - | - |
| `bom_item_id` | `bigint unsigned` | Tidak | - | FK -> `barang.id` | INDEX (bom_item_id) |
| `replacement_quantity` | `int unsigned` | Ya | `0` | - | - |
| `requires_material_receipt` | `tinyint(1)` | Ya | `0` | - | - |

### Jadwal Produksi (`jadwal_produksi`)

| Kolom | Tipe data | Wajib | Default | Kunci / Referensi | Indeks |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | Ya | - | PK | - |
| `schedule_resource_id` | `bigint unsigned` | Ya | - | FK -> `lini_produksi.id` | INDEX (schedule_resource_id, start_date, end_date) |
| `order_id` | `bigint unsigned` | Tidak | - | FK -> `pesanan.id` | INDEX (order_id) |
| `order_version` | `int unsigned` | Tidak | - | - | - |
| `production_request_id` | `bigint unsigned` | Tidak | - | FK -> `kebutuhan_produksi.id` | INDEX (production_request_id) |
| `work_order_id` | `bigint unsigned` | Tidak | - | FK -> `spk_produksi.id` | UNIQUE (work_order_id) |
| `start_date` | `date` | Ya | - | - | INDEX (schedule_resource_id, start_date, end_date) |
| `end_date` | `date` | Ya | - | - | INDEX (schedule_resource_id, start_date, end_date) |
| `material_due_date` | `date` | Ya | - | - | - |
| `status` | `varchar(255)` | Ya | `tentative` | - | - |
| `expires_at` | `timestamp` | Tidak | - | - | - |
| `created_by` | `bigint unsigned` | Ya | - | FK -> `pengguna.id` | INDEX (created_by) |
| `confirmed_by` | `bigint unsigned` | Tidak | - | FK -> `pengguna.id` | INDEX (confirmed_by) |
| `reason` | `text` | Ya | - | - | - |
| `created_at` | `timestamp` | Tidak | - | - | - |
| `updated_at` | `timestamp` | Tidak | - | - | - |
| `rescheduled_by` | `bigint unsigned` | Tidak | - | FK -> `pengguna.id` | INDEX (rescheduled_by) |
| `rescheduled_at` | `timestamp` | Tidak | - | - | - |
| `reschedule_count` | `int unsigned` | Ya | `0` | - | - |

### Lini Produksi (`lini_produksi`)

| Kolom | Tipe data | Wajib | Default | Kunci / Referensi | Indeks |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | Ya | - | PK | - |
| `name` | `varchar(255)` | Ya | - | - | UNIQUE (name) |
| `notes` | `text` | Ya | - | - | - |
| `daily_capacity` | `int unsigned` | Ya | `1000` | - | - |
| `overtime_limit` | `int unsigned` | Ya | `200` | - | - |
| `work_days` | `json` | Tidak | - | - | - |
| `category_capacities` | `json` | Tidak | - | - | - |
| `active` | `tinyint(1)` | Ya | `1` | - | - |
| `created_at` | `timestamp` | Tidak | - | - | - |
| `updated_at` | `timestamp` | Tidak | - | - | - |

### Alokasi Jadwal Produksi (`alokasi_jadwal_produksi`)

| Kolom | Tipe data | Wajib | Default | Kunci / Referensi | Indeks |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | Ya | - | PK | - |
| `schedule_slot_id` | `bigint unsigned` | Ya | - | FK -> `jadwal_produksi.id` | UNIQUE (schedule_slot_id, work_date) |
| `work_order_id` | `bigint unsigned` | Tidak | - | FK -> `spk_produksi.id` | INDEX (work_order_id) |
| `work_date` | `date` | Ya | - | - | UNIQUE (schedule_slot_id, work_date); INDEX (work_date) |
| `category` | `varchar(32)` | Ya | `paperbag` | - | - |
| `normal_qty` | `int unsigned` | Ya | `0` | - | - |
| `overtime_qty` | `int unsigned` | Ya | `0` | - | - |
| `quantity` | `int unsigned` | Ya | `0` | - | - |
| `completed_qty` | `int unsigned` | Ya | `0` | - | - |
| `notes` | `varchar(255)` | Tidak | - | - | - |
| `created_at` | `timestamp` | Tidak | - | - | - |
| `updated_at` | `timestamp` | Tidak | - | - | - |

### Tahap Produksi (`tahap_produksi`)

| Kolom | Tipe data | Wajib | Default | Kunci / Referensi | Indeks |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | Ya | - | PK | - |
| `work_order_id` | `bigint unsigned` | Ya | - | FK -> `spk_produksi.id` | UNIQUE (work_order_id, position) |
| `name` | `varchar(255)` | Ya | - | - | - |
| `position` | `int unsigned` | Ya | - | - | UNIQUE (work_order_id, position) |
| `is_final` | `tinyint(1)` | Ya | `0` | - | - |
| `started_at` | `timestamp` | Tidak | - | - | - |
| `obstacle` | `text` | Tidak | - | - | - |
| `created_at` | `timestamp` | Tidak | - | - | - |
| `updated_at` | `timestamp` | Tidak | - | - | - |
| `requires_qc` | `tinyint(1)` | Ya | `1` | - | - |

### Log Produksi Harian (`log_produksi_harian`)

| Kolom | Tipe data | Wajib | Default | Kunci / Referensi | Indeks |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | Ya | - | PK | - |
| `stage_id` | `bigint unsigned` | Ya | - | FK -> `tahap_produksi.id` | INDEX (stage_id) |
| `operator_id` | `bigint unsigned` | Ya | - | FK -> `pengguna.id` | INDEX (operator_id) |
| `work_date` | `date` | Ya | - | - | - |
| `target` | `int unsigned` | Ya | - | - | - |
| `quantity` | `int unsigned` | Ya | - | - | - |
| `started_at` | `timestamp` | Ya | - | - | - |
| `finished_at` | `timestamp` | Ya | - | - | - |
| `notes` | `text` | Ya | - | - | - |
| `created_at` | `timestamp` | Tidak | - | - | - |
| `updated_at` | `timestamp` | Tidak | - | - | - |

### Alokasi Log Produksi (`alokasi_log_produksi`)

| Kolom | Tipe data | Wajib | Default | Kunci / Referensi | Indeks |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | Ya | - | PK | - |
| `production_daily_log_id` | `bigint unsigned` | Ya | - | FK -> `log_produksi_harian.id` | UNIQUE (production_daily_log_id, qc_submission_id) |
| `qc_submission_id` | `bigint unsigned` | Ya | - | FK -> `pengajuan_qc.id` | UNIQUE (production_daily_log_id, qc_submission_id); INDEX (qc_submission_id) |
| `quantity` | `int unsigned` | Ya | - | - | - |

### Pengajuan QC (`pengajuan_qc`)

| Kolom | Tipe data | Wajib | Default | Kunci / Referensi | Indeks |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | Ya | - | PK | - |
| `stage_id` | `bigint unsigned` | Ya | - | FK -> `tahap_produksi.id` | INDEX (stage_id) |
| `parent_id` | `bigint unsigned` | Tidak | - | FK -> `pengajuan_qc.id` | INDEX (parent_id) |
| `quantity` | `int unsigned` | Ya | - | - | - |
| `reviewed` | `int unsigned` | Ya | `0` | - | - |
| `passed` | `int unsigned` | Ya | `0` | - | - |
| `failed` | `int unsigned` | Ya | `0` | - | - |
| `scrapped` | `int unsigned` | Ya | `0` | - | - |
| `scrap_proposed` | `int unsigned` | Ya | `0` | - | - |
| `notes` | `text` | Tidak | - | - | - |
| `submitted_by` | `bigint unsigned` | Ya | - | FK -> `pengguna.id` | INDEX (submitted_by) |
| `created_at` | `timestamp` | Tidak | - | - | - |
| `updated_at` | `timestamp` | Tidak | - | - | - |
| `bukti_pengajuan_path` | `varchar(255)` | Tidak | - | - | - |

### Pemeriksaan QC (`pemeriksaan_qc`)

| Kolom | Tipe data | Wajib | Default | Kunci / Referensi | Indeks |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | Ya | - | PK | - |
| `number` | `varchar(255)` | Tidak | - | - | UNIQUE (number) |
| `qc_submission_id` | `bigint unsigned` | Ya | - | FK -> `pengajuan_qc.id` | INDEX (qc_submission_id) |
| `passed` | `int unsigned` | Ya | - | - | - |
| `failed` | `int unsigned` | Ya | - | - | - |
| `remaining_after` | `int unsigned` | Tidak | - | - | - |
| `defect` | `varchar(255)` | Tidak | - | - | - |
| `cause` | `varchar(255)` | Tidak | - | - | - |
| `notes` | `text` | Tidak | - | - | - |
| `rework_qty` | `int unsigned` | Ya | `0` | - | - |
| `scrap_proposed_qty` | `int unsigned` | Ya | `0` | - | - |
| `scrap_reason` | `text` | Tidak | - | - | - |
| `bukti_qc_path` | `varchar(255)` | Tidak | - | - | - |
| `inspected_by` | `bigint unsigned` | Ya | - | FK -> `pengguna.id` | INDEX (inspected_by) |
| `created_at` | `timestamp` | Tidak | - | - | - |
| `updated_at` | `timestamp` | Tidak | - | - | - |

### Kebutuhan Bahan SPK (`kebutuhan_bahan_spk`)

| Kolom | Tipe data | Wajib | Default | Kunci / Referensi | Indeks |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | Ya | - | PK | - |
| `work_order_id` | `bigint unsigned` | Ya | - | FK -> `spk_produksi.id` | UNIQUE (work_order_id, item_id) |
| `item_id` | `bigint unsigned` | Ya | - | FK -> `barang.id` | INDEX (item_id); UNIQUE (work_order_id, item_id) |
| `quantity` | `decimal(14,3)` | Ya | - | - | - |
| `issued` | `decimal(14,3)` | Ya | `0.000` | - | - |
| `returned` | `decimal(14,3)` | Ya | `0.000` | - | - |
| `consumed` | `decimal(14,3)` | Ya | `0.000` | - | - |
| `waste` | `decimal(14,3)` | Ya | `0.000` | - | - |
| `created_at` | `timestamp` | Tidak | - | - | - |
| `updated_at` | `timestamp` | Tidak | - | - | - |
| `initial_quantity` | `decimal(14,3)` | Tidak | - | - | - |
| `standard_quantity` | `decimal(14,3)` | Tidak | - | - | - |
| `dasar_perhitungan` | `json` | Tidak | - | - | - |
| `transit_loss` | `decimal(14,3)` | Ya | `0.000` | - | - |

### Tambahan Bahan SPK (`tambahan_bahan_spk`)

| Kolom | Tipe data | Wajib | Default | Kunci / Referensi | Indeks |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | Ya | - | PK | - |
| `material_requirement_id` | `bigint unsigned` | Ya | - | FK -> `kebutuhan_bahan_spk.id` | INDEX (material_requirement_id) |
| `stage_id` | `bigint unsigned` | Ya | - | FK -> `tahap_produksi.id` | INDEX (stage_id) |
| `qc_submission_id` | `bigint unsigned` | Tidak | - | FK -> `pengajuan_qc.id` | INDEX (qc_submission_id) |
| `quantity` | `decimal(14,3)` | Ya | - | - | - |
| `issued` | `decimal(14,3)` | Ya | `0.000` | - | - |
| `reason` | `varchar(40)` | Ya | - | - | - |
| `notes` | `text` | Tidak | - | - | - |
| `created_by` | `bigint unsigned` | Ya | - | FK -> `pengguna.id` | INDEX (created_by) |
| `cancelled_at` | `timestamp` | Tidak | - | - | - |
| `created_at` | `timestamp` | Tidak | - | - | - |
| `updated_at` | `timestamp` | Tidak | - | - | - |

### Pengiriman Bahan (`pengiriman_bahan`)

| Kolom | Tipe data | Wajib | Default | Kunci / Referensi | Indeks |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | Ya | - | PK | - |
| `number` | `varchar(255)` | Ya | - | - | UNIQUE (number) |
| `scheduled_date` | `date` | Ya | - | - | - |
| `scheduled_time` | `varchar(10)` | Ya | `08:00` | - | - |
| `is_additional` | `tinyint(1)` | Ya | `0` | - | - |
| `additional_reason` | `text` | Tidak | - | - | - |
| `assigned_to` | `bigint unsigned` | Ya | - | FK -> `pengguna.id` | INDEX (assigned_to) |
| `created_by` | `bigint unsigned` | Ya | - | FK -> `pengguna.id` | INDEX (created_by) |
| `dispatched_by` | `bigint unsigned` | Tidak | - | FK -> `pengguna.id` | INDEX (dispatched_by) |
| `dispatched_at` | `timestamp` | Tidak | - | - | - |
| `cancelled_by` | `bigint unsigned` | Tidak | - | FK -> `pengguna.id` | INDEX (cancelled_by) |
| `cancelled_at` | `timestamp` | Tidak | - | - | - |
| `cancel_reason` | `text` | Tidak | - | - | - |
| `notes` | `text` | Tidak | - | - | - |
| `bukti_keluar_path` | `varchar(255)` | Tidak | - | - | - |
| `ttd_pengirim_path` | `varchar(255)` | Tidak | - | - | - |
| `created_at` | `timestamp` | Tidak | - | - | - |
| `updated_at` | `timestamp` | Tidak | - | - | - |

### Detail Pengiriman Bahan (`detail_pengiriman_bahan`)

| Kolom | Tipe data | Wajib | Default | Kunci / Referensi | Indeks |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | Ya | - | PK | - |
| `material_delivery_id` | `bigint unsigned` | Ya | - | FK -> `pengiriman_bahan.id` | INDEX (material_delivery_id) |
| `work_order_id` | `bigint unsigned` | Ya | - | FK -> `spk_produksi.id` | INDEX (work_order_id) |
| `material_requirement_id` | `bigint unsigned` | Ya | - | FK -> `kebutuhan_bahan_spk.id` | INDEX (material_requirement_id) |
| `material_addition_id` | `bigint unsigned` | Tidak | - | FK -> `tambahan_bahan_spk.id` | INDEX (material_addition_id) |
| `planned_quantity` | `decimal(14,3)` | Ya | - | - | - |
| `dispatched_quantity` | `decimal(14,3)` | Tidak | - | - | - |
| `created_at` | `timestamp` | Tidak | - | - | - |
| `updated_at` | `timestamp` | Tidak | - | - | - |

### Serah Bahan (`serah_bahan`)

| Kolom | Tipe data | Wajib | Default | Kunci / Referensi | Indeks |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | Ya | - | PK | - |
| `number` | `varchar(255)` | Ya | - | - | UNIQUE (number) |
| `work_order_id` | `bigint unsigned` | Ya | - | FK -> `spk_produksi.id` | INDEX (work_order_id) |
| `material_delivery_id` | `bigint unsigned` | Tidak | - | FK -> `pengiriman_bahan.id` | INDEX (material_delivery_id) |
| `created_by` | `bigint unsigned` | Ya | - | FK -> `pengguna.id` | INDEX (created_by) |
| `issued_by` | `bigint unsigned` | Tidak | - | FK -> `pengguna.id` | INDEX (issued_by) |
| `issued_at` | `timestamp` | Tidak | - | - | - |
| `notes` | `text` | Tidak | - | - | - |
| `created_at` | `timestamp` | Tidak | - | - | - |
| `updated_at` | `timestamp` | Tidak | - | - | - |
| `cancelled_at` | `timestamp` | Tidak | - | - | - |
| `cancelled_by` | `bigint unsigned` | Tidak | - | FK -> `pengguna.id` | INDEX (cancelled_by) |
| `ttd_pengirim_path` | `varchar(255)` | Tidak | - | - | - |
| `bukti_keluar_path` | `varchar(255)` | Tidak | - | - | - |

### Detail Serah Bahan (`detail_serah_bahan`)

| Kolom | Tipe data | Wajib | Default | Kunci / Referensi | Indeks |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | Ya | - | PK | - |
| `material_transfer_id` | `bigint unsigned` | Ya | - | FK -> `serah_bahan.id` | INDEX (material_transfer_id) |
| `material_requirement_id` | `bigint unsigned` | Ya | - | FK -> `kebutuhan_bahan_spk.id` | INDEX (material_requirement_id) |
| `material_addition_id` | `bigint unsigned` | Tidak | - | FK -> `tambahan_bahan_spk.id` | INDEX (material_addition_id) |
| `quantity` | `decimal(14,3)` | Ya | - | - | - |
| `created_at` | `timestamp` | Tidak | - | - | - |
| `updated_at` | `timestamp` | Tidak | - | - | - |
| `discrepancy_quantity` | `decimal(14,3)` | Ya | `0.000` | - | - |
| `discrepancy_disposition` | `varchar(32)` | Tidak | - | - | - |
| `discrepancy_reason` | `text` | Tidak | - | - | - |
| `discrepancy_proof_path` | `varchar(255)` | Tidak | - | - | - |
| `discrepancy_resolved_by` | `bigint unsigned` | Tidak | - | FK -> `pengguna.id` | INDEX (discrepancy_resolved_by) |
| `discrepancy_resolved_at` | `timestamp` | Tidak | - | - | - |

### Penerimaan Serah Bahan (`penerimaan_serah_bahan`)

| Kolom | Tipe data | Wajib | Default | Kunci / Referensi | Indeks |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | Ya | - | PK | - |
| `material_transfer_line_id` | `bigint unsigned` | Ya | - | FK -> `detail_serah_bahan.id` | INDEX (material_transfer_line_id) |
| `quantity` | `decimal(14,3)` | Ya | - | - | - |
| `received_by` | `bigint unsigned` | Ya | - | FK -> `pengguna.id` | INDEX (received_by) |
| `notes` | `text` | Ya | - | - | - |
| `created_at` | `timestamp` | Tidak | - | - | - |
| `updated_at` | `timestamp` | Tidak | - | - | - |
| `ttd_penerima_path` | `varchar(255)` | Tidak | - | - | - |
| `bukti_terima_path` | `varchar(255)` | Tidak | - | - | - |

### Pengembalian Bahan (`pengembalian_bahan`)

| Kolom | Tipe data | Wajib | Default | Kunci / Referensi | Indeks |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | Ya | - | PK | - |
| `number` | `varchar(255)` | Ya | - | - | UNIQUE (number) |
| `work_order_id` | `bigint unsigned` | Ya | - | FK -> `spk_produksi.id` | INDEX (work_order_id) |
| `notes` | `text` | Ya | - | - | - |
| `created_by` | `bigint unsigned` | Ya | - | FK -> `pengguna.id` | INDEX (created_by) |
| `cancelled_at` | `timestamp` | Tidak | - | - | - |
| `cancelled_by` | `bigint unsigned` | Tidak | - | FK -> `pengguna.id` | INDEX (cancelled_by) |
| `created_at` | `timestamp` | Tidak | - | - | - |
| `updated_at` | `timestamp` | Tidak | - | - | - |
| `ttd_pengirim_path` | `varchar(255)` | Tidak | - | - | - |

### Detail Pengembalian Bahan (`detail_pengembalian_bahan`)

| Kolom | Tipe data | Wajib | Default | Kunci / Referensi | Indeks |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | Ya | - | PK | - |
| `material_return_id` | `bigint unsigned` | Ya | - | FK -> `pengembalian_bahan.id` | INDEX (material_return_id) |
| `material_requirement_id` | `bigint unsigned` | Ya | - | FK -> `kebutuhan_bahan_spk.id` | INDEX (material_requirement_id) |
| `quantity` | `decimal(14,3)` | Ya | - | - | - |
| `received` | `decimal(14,3)` | Ya | `0.000` | - | - |
| `created_at` | `timestamp` | Tidak | - | - | - |
| `updated_at` | `timestamp` | Tidak | - | - | - |

### Penerimaan Pengembalian Bahan (`penerimaan_pengembalian_bahan`)

| Kolom | Tipe data | Wajib | Default | Kunci / Referensi | Indeks |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | Ya | - | PK | - |
| `material_return_line_id` | `bigint unsigned` | Ya | - | FK -> `detail_pengembalian_bahan.id` | INDEX (material_return_line_id) |
| `quantity` | `decimal(14,3)` | Ya | - | - | - |
| `notes` | `text` | Ya | - | - | - |
| `received_by` | `bigint unsigned` | Ya | - | FK -> `pengguna.id` | INDEX (received_by) |
| `created_at` | `timestamp` | Tidak | - | - | - |
| `updated_at` | `timestamp` | Tidak | - | - | - |
| `ttd_penerima_path` | `varchar(255)` | Tidak | - | - | - |
| `bukti_terima_path` | `varchar(255)` | Tidak | - | - | - |

### Serah Hasil Produksi (`serah_hasil_produksi`)

| Kolom | Tipe data | Wajib | Default | Kunci / Referensi | Indeks |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | Ya | - | PK | - |
| `number` | `varchar(255)` | Ya | - | - | UNIQUE (number) |
| `work_order_id` | `bigint unsigned` | Ya | - | FK -> `spk_produksi.id` | INDEX (work_order_id) |
| `quantity` | `int unsigned` | Ya | - | - | - |
| `created_by` | `bigint unsigned` | Ya | - | FK -> `pengguna.id` | INDEX (created_by) |
| `notes` | `text` | Ya | - | - | - |
| `created_at` | `timestamp` | Tidak | - | - | - |
| `updated_at` | `timestamp` | Tidak | - | - | - |
| `ttd_pengirim_path` | `varchar(255)` | Tidak | - | - | - |
| `bukti_serah_path` | `varchar(255)` | Tidak | - | - | - |

### Penerimaan Hasil Produksi (`penerimaan_hasil_produksi`)

| Kolom | Tipe data | Wajib | Default | Kunci / Referensi | Indeks |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | Ya | - | PK | - |
| `output_handover_id` | `bigint unsigned` | Ya | - | FK -> `serah_hasil_produksi.id` | INDEX (output_handover_id) |
| `quantity` | `int unsigned` | Ya | - | - | - |
| `received_by` | `bigint unsigned` | Ya | - | FK -> `pengguna.id` | INDEX (received_by) |
| `notes` | `text` | Ya | - | - | - |
| `created_at` | `timestamp` | Tidak | - | - | - |
| `updated_at` | `timestamp` | Tidak | - | - | - |
| `ttd_penerima_path` | `varchar(255)` | Tidak | - | - | - |
| `bukti_terima_path` | `varchar(255)` | Tidak | - | - | - |

### Pemasok (`pemasok`)

| Kolom | Tipe data | Wajib | Default | Kunci / Referensi | Indeks |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | Ya | - | PK | - |
| `name` | `varchar(255)` | Ya | - | - | - |
| `phone` | `varchar(255)` | Tidak | - | - | - |
| `address` | `text` | Tidak | - | - | - |
| `notes` | `text` | Tidak | - | - | - |
| `created_at` | `timestamp` | Tidak | - | - | - |
| `updated_at` | `timestamp` | Tidak | - | - | - |

### Pesanan Pembelian (`pesanan_pembelian`)

| Kolom | Tipe data | Wajib | Default | Kunci / Referensi | Indeks |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | Ya | - | PK | - |
| `number` | `varchar(255)` | Ya | - | - | UNIQUE (number) |
| `supplier_id` | `bigint unsigned` | Ya | - | FK -> `pemasok.id` | INDEX (supplier_id) |
| `work_order_id` | `bigint unsigned` | Tidak | - | FK -> `spk_produksi.id` | INDEX (work_order_id) |
| `expected_date` | `date` | Ya | - | - | - |
| `status` | `varchar(255)` | Ya | `ordered` | - | - |
| `total` | `bigint unsigned` | Ya | - | - | - |
| `reason` | `text` | Ya | - | - | - |
| `closing_reason` | `text` | Tidak | - | - | - |
| `channel` | `varchar(255)` | Ya | `WhatsApp` | - | - |
| `sent_at` | `timestamp` | Tidak | - | - | - |
| `created_by` | `bigint unsigned` | Ya | - | FK -> `pengguna.id` | INDEX (created_by) |
| `approved_by` | `bigint unsigned` | Tidak | - | FK -> `pengguna.id` | INDEX (approved_by) |
| `created_at` | `timestamp` | Tidak | - | - | - |
| `updated_at` | `timestamp` | Tidak | - | - | - |

### Detail Pembelian (`detail_pembelian`)

| Kolom | Tipe data | Wajib | Default | Kunci / Referensi | Indeks |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | Ya | - | PK | - |
| `purchase_order_id` | `bigint unsigned` | Ya | - | FK -> `pesanan_pembelian.id` | INDEX (purchase_order_id) |
| `item_id` | `bigint unsigned` | Ya | - | FK -> `barang.id` | INDEX (item_id) |
| `quantity` | `decimal(14,3)` | Ya | - | - | - |
| `unit_price` | `bigint unsigned` | Ya | - | - | - |
| `accepted` | `decimal(14,3)` | Ya | `0.000` | - | - |
| `created_at` | `timestamp` | Tidak | - | - | - |
| `updated_at` | `timestamp` | Tidak | - | - | - |

### Penerimaan Pembelian (`penerimaan_pembelian`)

| Kolom | Tipe data | Wajib | Default | Kunci / Referensi | Indeks |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | Ya | - | PK | - |
| `purchase_line_id` | `bigint unsigned` | Ya | - | FK -> `detail_pembelian.id` | INDEX (purchase_line_id) |
| `reference` | `varchar(255)` | Tidak | - | - | - |
| `accepted` | `decimal(14,3)` | Ya | - | - | - |
| `rejected` | `decimal(14,3)` | Ya | - | - | - |
| `returned` | `decimal(14,3)` | Ya | `0.000` | - | - |
| `notes` | `text` | Tidak | - | - | - |
| `received_by` | `bigint unsigned` | Ya | - | FK -> `pengguna.id` | INDEX (received_by) |
| `created_at` | `timestamp` | Tidak | - | - | - |
| `updated_at` | `timestamp` | Tidak | - | - | - |
| `rejection_reason` | `text` | Tidak | - | - | - |
| `proof_path` | `varchar(255)` | Tidak | - | - | - |

### Mutasi Persediaan (`mutasi_persediaan`)

| Kolom | Tipe data | Wajib | Default | Kunci / Referensi | Indeks |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | Ya | - | PK | - |
| `item_id` | `bigint unsigned` | Ya | - | FK -> `barang.id` | INDEX (item_id) |
| `quantity` | `decimal(14,3)` | Ya | - | - | - |
| `balance_after` | `decimal(14,3)` | Ya | - | - | - |
| `type` | `varchar(255)` | Ya | - | - | INDEX (type) |
| `reference` | `varchar(255)` | Ya | - | - | - |
| `operation_key` | `varchar(255)` | Ya | - | - | UNIQUE (operation_key) |
| `notes` | `text` | Tidak | - | - | - |
| `created_by` | `bigint unsigned` | Ya | - | FK -> `pengguna.id` | INDEX (created_by) |
| `created_at` | `timestamp` | Tidak | - | - | - |
| `updated_at` | `timestamp` | Tidak | - | - | - |

### Pengguna (`pengguna`)

| Kolom | Tipe data | Wajib | Default | Kunci / Referensi | Indeks |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | Ya | - | PK | - |
| `name` | `varchar(255)` | Ya | - | - | - |
| `email` | `varchar(255)` | Ya | - | - | UNIQUE (email) |
| `email_verified_at` | `timestamp` | Tidak | - | - | - |
| `password` | `varchar(255)` | Ya | - | - | - |
| `remember_token` | `varchar(100)` | Tidak | - | - | - |
| `created_at` | `timestamp` | Tidak | - | - | - |
| `updated_at` | `timestamp` | Tidak | - | - | - |
| `role` | `varchar(255)` | Ya | `sales` | - | INDEX (role) |
| `active` | `tinyint(1)` | Ya | `1` | - | - |

### Pengaturan (`pengaturan`)

| Kolom | Tipe data | Wajib | Default | Kunci / Referensi | Indeks |
|---|---|---|---|---|---|
| `key` | `varchar(255)` | Ya | - | PK | - |
| `value` | `text` | Ya | - | - | - |

### Notifikasi Antardivisi (`notifikasi_antardivisi`)

| Kolom | Tipe data | Wajib | Default | Kunci / Referensi | Indeks |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | Ya | - | PK | INDEX (user_id, read_at, id) |
| `user_id` | `bigint unsigned` | Ya | - | FK -> `pengguna.id` | INDEX (user_id, read_at, id) |
| `event_key` | `varchar(60)` | Ya | - | - | - |
| `title` | `varchar(160)` | Ya | - | - | - |
| `message` | `varchar(500)` | Ya | - | - | - |
| `url` | `varchar(255)` | Ya | - | - | - |
| `subject_type` | `varchar(40)` | Ya | - | - | - |
| `subject_id` | `bigint unsigned` | Ya | - | - | - |
| `actor_id` | `bigint unsigned` | Tidak | - | FK -> `pengguna.id` | INDEX (actor_id) |
| `read_at` | `timestamp` | Tidak | - | - | INDEX (user_id, read_at, id) |
| `created_at` | `timestamp` | Tidak | - | - | - |
| `updated_at` | `timestamp` | Tidak | - | - | - |

### Jejak Audit (`jejak_audit`)

| Kolom | Tipe data | Wajib | Default | Kunci / Referensi | Indeks |
|---|---|---|---|---|---|
| `id` | `bigint unsigned` | Ya | - | PK | - |
| `subject_type` | `varchar(255)` | Ya | - | - | INDEX (subject_type, subject_id) |
| `subject_id` | `bigint unsigned` | Ya | - | - | INDEX (subject_type, subject_id) |
| `action` | `varchar(255)` | Ya | - | - | - |
| `data` | `json` | Tidak | - | - | - |
| `user_id` | `bigint unsigned` | Ya | - | FK -> `pengguna.id` | INDEX (user_id) |
| `created_at` | `timestamp` | Tidak | - | - | - |
| `updated_at` | `timestamp` | Tidak | - | - | - |

### Token Operasi (`token_operasi`)

| Kolom | Tipe data | Wajib | Default | Kunci / Referensi | Indeks |
|---|---|---|---|---|---|
| `token` | `char(36)` | Ya | - | PK | - |
| `scope` | `varchar(255)` | Ya | - | - | - |
| `user_id` | `bigint unsigned` | Ya | - | FK -> `pengguna.id` | INDEX (user_id) |
| `result_id` | `bigint unsigned` | Tidak | - | - | - |
| `created_at` | `timestamp` | Tidak | - | - | - |
| `updated_at` | `timestamp` | Tidak | - | - | - |

