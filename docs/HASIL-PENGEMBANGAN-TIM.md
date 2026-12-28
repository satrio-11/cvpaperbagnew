# Hasil pengembangan integrasi tim

26 Desember 2026. Ini hasil implementasi dan pengujian baru, melanjutkan [audit dan asumsi](AUDIT-DAN-ASUMSI.md). Branch basis awal `5561ea2ac8da9c35446144ba9cf3c025ce43d88f`; panduan menjalankan ada di [PANDUAN-DEMO.md](PANDUAN-DEMO.md).

## Perubahan yang sudah berfungsi

| Area / audit | Implementasi aktual |
|---|---|
| Katalog · A-09 | Preview impor oleh Admin Sistem dan CLI dry-run/`--apply`. Sebanyak 109 identitas sumber dipetakan ke kode internal stabil WEB-ID. Impor ulang hanya memperbarui metadata sumber/harga referensi, mempertahankan nama internal, foto, harga resmi, saldo, reservasi dan BOM. Harga resmi oleh Asisten dan verifikasi opname oleh Kepala Gudang diperlukan sebelum produk impor dijual. |
| Foto dan data kosong | Ada 51 kandidat foto produk dan 58 placeholder di sumber. Foto produk valid disimpan ke storage lokal; placeholder tidak diperlakukan sebagai foto asli. Unduhan opt-in dibatasi HTTPS/direktori sumber, tanpa redirect, validasi tipe/ukuran; foto manual tidak ditimpa. Halaman runtime memakai file lokal. |
| Pengambilan · A-01 | BPB bernomor dari pesanan dapat dicetak/diunduh sebelum barang keluar. Semua pengeluaran baru, termasuk pickup, menunggu bukti penerimaan pelanggan. Fisik keluar mengurangi stok sekali; upload/konfirmasi bukti tidak mengurangi lagi. Pickup parsial 25 + 15 pcs diuji. Cetak ulang BPB selesai berlabel arsip. |
| Desain · A-02 | Unggah desain draf, lembar persetujuan dengan gambar/spesifikasi/harga/target dan kolom tanda tangan, serta PDF. Bukti dan desain aktif tetap berversi; revisi membatalkan slot pra-SPK yang belum terpakai, mengosongkan desain draf dan meminta kesepakatan ulang. Verifikasi isi/tanda tangan dilakukan petugas sesuai SOP, bukan deteksi otomatis. |
| Jadwal · A-04 | Daftar jadwal bersama dengan filter tanggal/status, sumber Custom/Restock, resource dan tenggat bahan. Penjualan/Kepala Produksi mengajukan slot tentatif 48 jam; Kepala Produksi mengonfirmasi. Resource eksklusif dikunci saat pemesanan agar tidak bentrok. Resource terpisah dapat didaftarkan Kepala Produksi dengan dasar kapasitas. |
| Integrasi jadwal | Custom baru membutuhkan slot dikonfirmasi sebelum kesepakatan. Snapshot jadwal tersimpan di kesepakatan dan diperiksa lagi saat pengesahan. Form SPK mengambil tanggal slot; server menolak tanggal berbeda. Satu slot mencakup seluruh jumlah sumber dan boleh dipakai beberapa SPK parsial, tetap dibatasi sisa kebutuhan. Slot yang sudah mempunyai pekerjaan tidak dapat dibatalkan diam-diam. |
| Bahan · A-03 | Header/detail dokumen STB, persiapan tanpa mutasi, pengeluaran fisik satu kali, dan penerimaan oleh akun Operator terkait atau Kepala Produksi. Penerimaan parsial mempunyai event, aktor, waktu dan catatan. Keluar 20/terima 18 menyisakan 2 dalam transit; SPK baru belum siap sampai seluruh bahan awal diterima. Tambahan bahan juga menghasilkan dokumen dan penerimaan. |
| Hasil harian · A-06 | Log target, hasil baru, waktu aktual, operator, kendala dan tindak lanjut per tahap. Log terhubung ke pengajuan QC lewat alokasi kuantitas; 20 + 30 menghasilkan 50, bukan 70. Hasil tidak otomatis lolos QC atau selesai karena jam kerja berakhir. Rework/pengganti dan QC bertahap/final baseline tetap digunakan. |
| Serah hasil · A-07 | Produksi menerbitkan STH dari jumlah lolos QC final yang belum diajukan. Gudang menerima parsial/penuh terhadap dokumen; stok baru bertambah saat penerimaan, Custom dialokasikan ke pesanan asal. Pengeluaran/penerimaan ulang dengan token yang sama tidak menggandakan event atau stok. |
| Dokumen · A-08 | Route cetak existing dan dokumen baru mendukung PDF server lokal melalui `?pdf=1`. Otorisasi pengambilan, persetujuan desain, transfer bahan dan serah hasil mempunyai tampilan A4. Pickup memakai judul bukti serah terima. Akses endpoint/file tetap dibatasi peran/objek. |
| Tampilan · A-10 | Ringkasan kesiapan pesanan memisahkan pembayaran, desain, jadwal, barang keluar dan penerimaan. Sidebar memuat jadwal/transfer/impor sesuai izin. Katalog mengutamakan foto lokal, nama produk dan status verifikasi dengan bahasa sehari-hari. Panel bahan/log/hasil pada SPK dikelompokkan agar ringkasan pekerjaan tetap mudah dicapai. Banner demo membedakan data latihan. |
| Data dan migrasi | Migrasi additive hingga `2026_12_28_000030` (`000070`, `000080` dengan perbaikan nama indeks MySQL `prod_log_alloc_log_qc_uniq`, `000090`, `2026_12_27_000001–000003`, dan `2026_12_28_000010–000030`). Snapshot schema/ERD (`schema-aktual.json` & `ERD-detail.mmd`) diperbarui otomatis menjadi **41 tabel bisnis/otorisasi**. |
| Finalisasi Produksi, Mutu & Visibilitas (28 Des 2026) | Menambahkan penyelesaian selisih transit STB (`resolveDiscrepancy` tanpa mutasi stok otomatis serta mempertahankan blokir `materials` bila fisik layak diterima masih kurang hingga pengganti `transit` diterima), pengembalian sisa bahan dua pihak `SRB` (`material_returns`, `material_return_lines`, `material_return_receipts`), slot Restock otomatis & `Reschedule` terkontrol, tanda tangan digital canvas dua pihak pada serah terima, kronologi 8 tahap **Pelacakan Pesanan End-to-End**, notifikasi antardivisi ringan berbasis database (`interdivision_notifications`), badge tenggat terlambat/`<= 2 hari`, serta laporan **Efisiensi Produksi** (FPY, rework, rusak, BOM vs aktual + transit loss, ketepatan jadwal). |

## Pengambilan katalog dan mode demo

JSON/CSV tetap menyimpan 109 URL produk unik, 108 harga referensi dan satu harga kosong (Tas Kertas A1). Nama `Tb 1 G1` pada dua URL tetap terpisah untuk review. Penilaian gambar ditambahkan sebagai `image_kind`: 51 foto kandidat dan 58 `source_placeholder`. Jumlah URL gambar 109 tidak berarti 109 foto produk asli.

Pada `database/demo.sqlite`, 109 referensi katalog telah diimpor, 108 harga dipakai sebagai **harga latihan**, 12 produk diberi saldo latihan melalui ledger, dan 51 foto asli sumber tersimpan lokal. Produk tanpa harga atau opname tetap tertahan. Enam produk demo lama tidak dihapus karena mempunyai histori. Saldo, harga, BOM dan kapasitas demo bukan data perusahaan yang sudah disahkan. Tidak ada impor ke database operasional perusahaan.

Foto berada di storage privat yang diabaikan Git; clone baru perlu menjalankan perintah pengambilan foto bila diizinkan. Source aplikasi, snapshot metadata dan screenshot demo masuk branch; database, `.env`, key, storage, backup dan lampiran privat tidak ikut commit.

## Pengujian historis

Hasil versi sekarang tersedia di [Hasil pengujian](HASIL-PENGUJIAN.md). Tabel ini mencatat pemeriksaan saat pengembangan integrasi tim.

| Metode | Hasil saat pengembangan |
|---|---|
| Baseline sebelum perubahan | 59 tes dan 1.034 asersi lulus setelah APP_KEY lokal dan GD tersedia. |
| Baseline historis & update tim | Baseline awal: 59 tes / 1.034 asersi; integrasi 26 Des: 76 tes / 1.190 asersi (SQLite); finalisasi akhir 28 Des: **95 tes / 1.863 asersi** pada SQLite dan **15 tes kritis / 532 asersi** pada MySQL. |
| Browser terintegrasi | Ready Stock, Custom 500 pcs dengan lima tahap dan rework, pengadaan parsial, pengembalian bahan, pelunasan, penerimaan, Restock, dan refund lulus melalui UI. |
| Integritas setelah E2E | 14 pemeriksaan saldo, alokasi, hasil final unik, pembayaran, retur, refund, dan sisa kewajiban supplier lulus. |
| Browser fitur terintegrasi | 25 pemeriksaan termasuk katalog asli, impor ulang, foto lokal, BPB PDF, pickup 25+15, log harian, dan 18 tampilan pada 1366×768, 1920×1080, serta 390×844. |
| Tinjauan visual | Delapan pemeriksaan katalog, pesanan, jadwal, dan transfer pada laptop serta ponsel. Gambar sesuai bingkai dan tabel lebar bisa digulir di dalam panel. |
| Ekspedisi | Dua surat jalan diterima dengan bukti sebelum pesanan selesai. Form desktop, ponsel, dan dialog diperiksa. |
| Konkurensi SQLite | Lima skenario dua proses lulus, meliputi alokasi stok, rekomendasi PO, penerbitan SPK, slot resource, dan penerimaan bahan. |
| Migrasi, rollback, dan pemulihan | Data serta saldo historis sama, rollback tiga migrasi menjaga data lama, dan cadangan dapat dipulihkan tanpa pelanggaran foreign key. |
| Sintaks dan view | PHP, JavaScript, dan PowerShell diperiksa. Sebanyak 72 Blade dapat dikompilasi. |

Browser yang tersedia dan benar-benar dijalankan adalah **Microsoft Edge headless berbasis Chromium**, memakai client CDP existing. Nama beberapa skrip/kelas historis menyebut Chrome; itu bukan klaim Chrome terpasang pada sesi ini. Pengujian yang menulis data memakai fixture SQLite terpisah bertanda `ISCP_AUTOMATED_TEST`, bukan demo kerja.

Percobaan awal tes sempat gagal karena APP_KEY belum dibuat dan GD CLI belum aktif; setelah lingkungan disiapkan baseline lulus. Saat pengembangan, tes lama yang menganggap klik Gudang langsung berarti selesai gagal sesuai perubahan aturan; skenario ditambah tindakan fisik/bukti yang kini wajib. Unduhan foto awal mengalami trust store PHP kosong; pengulangan memakai bundle akar tepercaya Windows dan tetap memverifikasi HTTPS. Placeholder sumber kemudian dikenali dan dilewati secara eksplisit.

## Batas dan pekerjaan yang masih perlu dilanjutkan

- Jadwal saat ini manual per antrean eksklusif dan tanggal, bukan optimasi mesin/shift, kalender hari libur, Gantt interaktif atau perhitungan kapasitas otomatis. Penerbitan SPK Restock baru sudah otomatis tercatat pada `schedule_slots`, dan fitur **Reschedule Slot** khusus Kepala Produksi sudah tersedia dengan proteksi bentrok antrean eksklusif serta larangan memotong tanggal melewati progres SPK berjalan.
- Penyelesaian selisih transit STB (`resolveDiscrepancy`) oleh Kepala Produksi/Kepala Gudang beserta dokumen pengembalian sisa bahan dua pihak (`SRB` + cetak `?pdf=1`) telah diimplementasikan dan terintegrasi ke tabel Penyelesaian Produksi.
- SPK historis mempertahankan penanda kompatibilitas `requires_material_receipt=false` tanpa fabrikasi bukti historis palsu.
- Surat jalan existing dihasilkan pada pencatatan pengeluaran; konfirmasi penerimaan dicatat Admin Penjualan untuk antar/ekspedisi dan Petugas Gudang untuk ambil sendiri.
- Format tanda tangan/bukti perusahaan, kapasitas, BOM, satuan/ukuran, harga resmi dan saldo fisik demo tetap perlu validasi data perusahaan nyata sebelum operasional penuh. Tidak ada deteksi tanda tangan otomatis atau fitur AI fiktif.
- **Migrasi & uji kritis MySQL serta uji smoke akses 9 akun melalui LAN (`http://192.168.1.6:8000`) sudah dijalankan dan lulus** (lihat detail pada [HASIL-PENGUJIAN.md](HASIL-PENGUJIAN.md)). Diagram Draw.io terpisah dipertahankan sementara ERD/schema teks diperbarui otomatis.

Dokumen audit/prompt awal tetap menjadi backlog. Jangan menganggap seluruh 19 bagian prompt telah selesai hanya karena versi implementasi ini dapat dijalankan.
