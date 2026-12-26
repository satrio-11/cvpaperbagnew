# Hasil pengembangan branch affa

26 Desember 2026. Ini hasil implementasi dan pengujian baru, melanjutkan [audit awal](AFFA-AUDIT.md). Branch basis tetap `5561ea2ac8da9c35446144ba9cf3c025ce43d88f`; tidak ada penggabungan ke main atau branch teman. Panduan menjalankan ada di [AFFA-PANDUAN-JALANKAN.md](AFFA-PANDUAN-JALANKAN.md).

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
| Data dan migrasi | Tiga migrasi additive `000070`, `000080` dan `000090`. Snapshot schema/ERD diperbarui dari SQLite demo yang benar-benar dimigrasikan, mencakup 37 tabel bisnis/otorisasi. Histori lama tidak diberi penerima, tanggal atau bukti palsu. |

## Pengambilan katalog dan mode demo

JSON/CSV tetap menyimpan 109 URL produk unik, 108 harga referensi dan satu harga kosong (Tas Kertas A1). Nama `Tb 1 G1` pada dua URL tetap terpisah untuk review. Penilaian gambar ditambahkan sebagai `image_kind`: 51 foto kandidat dan 58 `source_placeholder`. Jumlah URL gambar 109 tidak berarti 109 foto produk asli.

Pada `database/demo.sqlite`, 109 referensi katalog telah diimpor, 108 harga dipakai sebagai **harga latihan**, 12 produk diberi saldo latihan melalui ledger, dan 51 foto asli sumber tersimpan lokal. Produk tanpa harga atau opname tetap tertahan. Enam produk demo lama tidak dihapus karena mempunyai histori. Saldo, harga, BOM dan kapasitas demo bukan data perusahaan yang sudah disahkan. Tidak ada impor ke database operasional perusahaan.

Foto berada di storage privat yang diabaikan Git; clone baru perlu menjalankan perintah pengambilan foto bila diizinkan. Source aplikasi, snapshot metadata dan screenshot demo masuk branch; database, `.env`, key, storage, backup dan lampiran privat tidak ikut commit.

## Pengujian aktual

| Metode | Hasil baru | Bukti |
|---|---|---|
| Baseline sebelum perubahan | 59 tes / 1.034 asersi lulus setelah APP_KEY lokal dan GD tersedia. | Dicatat saat awal implementasi; angka baseline tetap terpisah. |
| Regresi + fitur baru | **76 tes / 1.190 asersi lulus**, SQLite di memori. Termasuk 17 tes baru dan penyesuaian skenario lama agar menjalankan penerimaan bahan, jadwal, serah hasil serta bukti pelanggan. | [JUnit baru](affa-test-results/phpunit.xml) |
| Browser terintegrasi | Ready Stock, Custom 500 pcs/lima tahap/rework, pengadaan parsial, pengembalian bahan, pelunasan/penerimaan, Restock dan refund lulus melalui UI. | [Hasil E2E](affa-test-results/browser-e2e.json) |
| Integritas setelah E2E | 14 pemeriksaan saldo, alokasi, hasil final unik, pembayaran, retur/refund dan sisa kewajiban supplier lulus. | [Verifikasi database](affa-test-results/ledger.json) |
| Browser fitur affa | 25 pemeriksaan termasuk katalog asli, impor ulang, foto lokal, BPB PDF, pickup 25+15, log harian dan 18 tampilan pada 1366x768 / 1920x1080 / 390x844. | [Hasil fitur affa](affa-test-results/browser-affa.json) |
| Tinjauan visual terakhir | Delapan pemeriksaan ulang katalog/pesanan/jadwal/transfer pada laptop dan ponsel, termasuk ukuran foto terhadap bingkai, tanpa luapan halaman. Tabel lebar memakai scroll di dalam tabel. | [Review visual](affa-test-results/visual-review.json), [screenshot](affa-screenshots/) |
| Ekspedisi | Dua surat jalan masing-masing diterima dengan bukti; baru selesai setelah keduanya diterima. Form desktop/mobile dan dialog diuji. | [Pengiriman](affa-test-results/browser-shipping.json) |
| Konkurensi SQLite | Lima skenario dua proses: alokasi stok, rekomendasi PO, penerbitan SPK, slot resource dan penerimaan bahan. Semuanya lulus; satu penulis diblok saat jumlah/slot sudah dipakai. | [Konkurensi](affa-test-results/concurrency-sqlite.json) |
| Migrasi/rollback/restore | Data dan saldo historis tetap sama, rollback tiga migrasi menjaga data lama, backup dapat dipulihkan/dibaca, tanpa pelanggaran foreign key atau bukti historis palsu. | [Hasil migrasi](affa-test-results/migration.json) |
| Sintaks dan view | PHP lint, JavaScript dan PowerShell diperiksa; **72 Blade** dapat dikompilasi. | Perintah pada panduan. |

Browser yang tersedia dan benar-benar dijalankan adalah **Microsoft Edge headless berbasis Chromium**, memakai client CDP existing. Nama beberapa skrip/kelas historis menyebut Chrome; itu bukan klaim Chrome terpasang pada sesi ini. Pengujian yang menulis data memakai fixture SQLite terpisah bertanda `ISCP_AUTOMATED_TEST`, bukan demo kerja.

Percobaan awal tes sempat gagal karena APP_KEY belum dibuat dan GD CLI belum aktif; setelah lingkungan disiapkan baseline lulus. Saat pengembangan, tes lama yang menganggap klik Gudang langsung berarti selesai gagal sesuai perubahan aturan; skenario ditambah tindakan fisik/bukti yang kini wajib. Unduhan foto awal mengalami trust store PHP kosong; pengulangan memakai bundle akar tepercaya Windows dan tetap memverifikasi HTTPS. Placeholder sumber kemudian dikenali dan dilewati secara eksplisit.

## Batas dan pekerjaan yang masih perlu dilanjutkan

- Jadwal saat ini manual per antrean eksklusif dan tanggal, bukan optimasi mesin/shift, kalender hari libur, Gantt interaktif atau perhitungan kapasitas otomatis. Durasi tentatif 48 jam adalah keputusan versi awal yang perlu disesuaikan SOP.
- Jadwal Restock dapat dimasukkan ke antrean yang sama, tetapi Restock lama/tanpa slot masih bisa diterbitkan menurut alur kompatibilitas baseline. Batas resource untuk pengerjaan aktual, pembagian batch dan interupsi pekerjaan perlu SOP perusahaan.
- Penerimaan bahan mencatat sisa/transit dan menahan produksi; penyelesaian kehilangan/kerusakan transit belum mempunyai wizard keputusan dan ledger khusus. Jangan menambah stok otomatis atau mengaku selisih sudah selesai.
- SPK historis mempertahankan alur lama dengan penanda `requires_material_receipt=false` dan peringatan di UI. Tidak ada backfill penerimaan palsu. Aktivasi kontrol baru pada pekerjaan aktif lama memerlukan verifikasi fisik dan rencana migrasi tersendiri.
- Identifikasi komponen bahan sejak penawaran belum menjadi formulir terstruktur baru; BOM/perencanaan final existing sebelum SPK tetap digunakan. Dokumen pengembalian sisa dua pihak dan dokumen penerimaan supplier terpisah belum dilengkapi pada versi ini.
- Surat jalan existing dihasilkan pada pencatatan pengeluaran; persiapan SJ terpisah sebelum pengeluaran dan penerimaan sebagian per baris dalam satu SJ masih perlu dikembangkan. Pengiriman parsial melalui beberapa SJ sudah diuji.
- Format tanda tangan/bukti perusahaan, kapasitas, BOM, satuan/ukuran, harga resmi dan saldo fisik masih perlu konfirmasi. Tidak ada deteksi tanda tangan otomatis atau asumsi bahwa klik petugas merupakan persetujuan pelanggan.
- **MySQL, LAN fisik beberapa laptop dan Katalon GUI/KRE belum diuji ulang.** Keyword Katalon diperbarui untuk jadwal, bukti dan penerimaan dua pihak; perlu Refresh, kompilasi dan eksekusi di Studio. Diagram Draw.io teman dipertahankan; ERD/schema baru tersedia sebagai acuan sinkronisasi diagram, bukan klaim semua halaman Draw.io sudah disunting.

Dokumen audit/prompt awal tetap menjadi backlog. Jangan menganggap seluruh 19 bagian prompt telah selesai hanya karena versi implementasi ini dapat dijalankan.
