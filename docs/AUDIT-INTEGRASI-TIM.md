# Analisis pengembangan ISCP setelah diskusi dosen

Dokumen ini merekam audit awal sebelum perubahan kode. Implementasi berikutnya sudah tersedia; lihat [hasil pengembangan dan pengujian tim](HASIL-PENGEMBANGAN-TIM.md) serta [panduan menjalankan](PANDUAN-JALANKAN-TIM.md). Tabel gap di bawah adalah baseline untuk menilai perubahan, bukan status terakhir seluruh fitur.

Tanggal: 26 Desember 2026. Lingkup pekerjaan ini: membaca transkripsi, membandingkan dokumentasi dengan source, mengambil snapshot katalog publik, menyusun prompt implementasi berikutnya, dan menyimpan hasil sebagai bahan pengembangan tim. Fitur website dan database belum diubah pada pekerjaan analisis ini.

## Kesimpulan dan prioritas

Website sudah mempunyai fondasi terintegrasi. Perbaikan terpenting adalah memastikan status sistem benar-benar mengikuti barang fisik, bukti persetujuan dan penerimaan, serta jadwal lintas bagian. Perubahan tampilan harus membantu alur tersebut. Mengganti warna atau memperbanyak dashboard saja belum menjawab masukan dosen.

P0 berarti perlu didahulukan untuk kontrol fisik/bukti. P1 berarti kebutuhan inti berikutnya. P2 berarti penyempurnaan setelah alur dan datanya benar. Semua kriteria di bawah adalah target pengembangan, belum hasil pengujian implementasi baru.

| ID / prioritas | Masukan dosen | Temuan pada kode saat audit | Perubahan yang diperlukan | Kriteria penerimaan utama |
|---|---|---|---|---|
| A-01 / P0 | D-02, D-03: bukti ambil dan terima | `Warehouse::ship()` membuat Shipment dan mengurangi ledger. Pickup tidak memiliki `waktu_kirim`; `Order::pendingReceipts()` hanya mencari kiriman dengan waktu kirim. `completeWhenFulfilled()` dapat menyelesaikan pickup setelah seluruh barang keluar dan lunas. | Tambahkan otorisasi pengambilan sebelum fisik keluar dan bukti serah terima pickup; pisahkan status barang keluar dari bukti lengkap. | Pickup lunas tanpa fisik tidak mengurangi stok; fisik keluar mengurangi sekali; bukti belum lengkap masuk antrean dan belum ditandai selesai. |
| A-02 / P0 | D-05: persetujuan pelanggan | `agreements` sudah mempunyai versi, snapshot, kanal, kontak, tanggal, `proof_path` dan `design_path`; `Sales::agreement()` mensyaratkan berkas. Belum ada jenis dokumen persetujuan desain pada `DocumentController::show()`. Upload sendiri tidak membuktikan tanda tangan/isi dokumen valid. | Lengkapi generator kesepakatan dengan gambar dan tanda tangan, verifikasi bukti sesuai versi, serta pemisahan desain operator dari data harga. | Bukti versi lama tidak mengesahkan revisi baru; dokumen kosong bukan bukti; DP tanpa bukti valid tidak memicu pengesahan produksi. |
| A-03 / P0 | D-10: penerimaan bahan dua pihak | `Warehouse::issueMaterial()` mengurangi ledger dan menaikkan `issued`, kemudian mengubah SPK menjadi `ready` ketika `hasInitialMaterials()` terpenuhi. `MaterialRequirement::initial_remaining` memakai initial dikurangi issued. Tidak ditemukan konfirmasi penerimaan bahan oleh akun Produksi pada alur ini. | Dokumen transfer header/detail, status disiapkan/keluar/diterima/selisih, akun penerima dan waktu. Kesiapan produksi memakai penerimaan sah. | Keluar 20 dan diterima 18: stok Gudang turun 20 sekali, 2 masih selisih/transit; penerimaan tidak mengurangi lagi; kebutuhan belum terpenuhi tidak menjadi siap. |
| A-04 / P1 | D-07–D-09: jadwal mulai lintas bagian | SPK mempunyai `start_date`, `due_date`, priority. Controller memeriksa tanggal akhir >= awal. `Production::issue()` membuat jadwal ketika SPK diterbitkan. Belum ditemukan rencana slot pra-SPK, kalender resource atau validasi bentrok. | Jadwal tentatif dari draf penawaran, konfirmasi Kepala Produksi, antrean Custom+Restock, tenggat bahan dan histori reschedule. | Penjualan melihat mulai/selesai sebelum pelanggan sepakat; Gudang melihat tanggal butuh; resource eksklusif tidak dapat dipesan dua kali. Jadwal tidak mengubah saldo fisik. |
| A-05 / P1 | D-06: perhitungan bahan | BOM, rekomendasi Custom, snapshot standar dan komitmen SPK sudah ada melalui `MaterialRecommendation`, `StockPlan`, `MaterialPurchasePlan`, migrasi `000060`. Kebutuhan final disimpan saat SPK terbit. | Lengkapi identifikasi komponen di penawaran dan preview tanggal ketersediaan; teruskan ke Produksi tanpa ketik ulang. | Snapshot standar/harga historis tidak berubah; kebutuhan kurang tetap terlihat; unit dan pembulatan benar; tidak menghitung komitmen dua kali. |
| A-06 / P1 | D-12–D-13: progres dan QC | Tahap, submission, inspeksi, rework, pengganti dan QC final sudah ada. Belum ditemukan entitas/log hasil harian yang terpisah dan terhubung jelas ke output yang belum diajukan QC. | Log harian target/aktual/operator/waktu/kendala, hubungkan kuantitas ke pengajuan QC, pertahankan SOP QC. | Hari pertama 20, kedua 30 menghasilkan total 50; rework tidak dihitung output baru; operator tidak meloloskan QC sendiri. |
| A-07 / P1 | D-11: serah hasil dan sisa | `Warehouse::receiveOutput()` sudah membatasi penerimaan pada lolos final yang belum diterima, menambah ledger, dan mengalokasikan hasil Custom ke order asal. Pengembalian bahan sudah dicatat Gudang. | Lengkapi pengajuan hasil oleh Produksi dan dokumen dua pihak, penerimaan parsial/selisih serta pengembalian sisa berreferensi. | QC lulus belum menambah stok. Pengajuan juga belum menambah stok. Penerimaan fisik Gudang menambah sekali; hasil tidak melebihi QC final. |
| A-08 / P1 | D-04, D-11: dokumen fisik | `DocumentController` mendukung quotation, invoice, purchase, work, delivery sebagai view cetak. `CatalogPdf` sudah memakai Dompdf lokal. Penerimaan PO memiliki nomor internal, bukti dan catatan. | Perluas dokumen operasional, cek surat jalan runtime, perjelas bukti supplier dan pengecualian SOP, gunakan renderer yang sesuai. | Preview/cetak/PDF benar-benar terbuka dengan izin tiap peran; akses file privat aman; reprint tidak mengubah saldo. |
| A-09 / P1 | Data asli atas permintaan pengguna | `DemoSeeder` berisi enam produk contoh, bahan, harga dan saldo simulasi. Snapshot situs kini terpisah dari database. | Staging/import master katalog dengan sumber, status verifikasi, deduplikasi; opname untuk stok riil. | Import ulang tidak membuat produk ganda, mengubah saldo/BOM/harga resmi atau riwayat. Belum diverifikasi ditampilkan jelas dan diblok sesuai aturan. |
| A-10 / P2 | Tampilan membantu mekanisme kerja | Sidebar berbasis izin, filter bersama, modal, timeline dan dashboard antrean sudah ada di source. Detail order/SPK memuat banyak bagian dan tindakan; kalender baru belum ada. | Tata ulang hierarki tugas dan status, detail progres fisik, bukti dan jadwal, satu tindakan utama yang relevan per peran. | Pengguna dapat menjelaskan langkah berikutnya dan alasan aksi tertahan; tidak ada tombol lintas kewenangan atau status warna saja. |
| A-11 / P1 | D-14–D-15: simulasi kelompok | Panduan LAN dan skrip demo/test sudah ada; hasil LAN fisik baru belum diverifikasi pada sesi ini. | Jalankan skenario lintas akun pada satu server; catat bukti beberapa perangkat jika tersedia. | Data dari Penjualan langsung terlihat di Produksi/Gudang; tidak ada salinan database per laptop atau input transaksi berulang. |

## Rekomendasi tampilan per halaman

| Halaman | Susunan yang disarankan | Informasi/tindakan utama |
|---|---|---|
| Ringkasan per peran | Beberapa KPI ringkas, lalu pekerjaan hari ini/perlu tindakan; grafik sekunder. | Penjualan: menunggu jadwal/desain/DP/pengambilan. Produksi: mulai hari ini, bahan belum diterima, QC, terlambat. Gudang: bahan tenggat terdekat, penerimaan dan bukti belum lengkap. |
| Katalog | Foto/placeholder, nama asli, kode internal, kategori, ukuran jika diketahui, harga resmi dan status verifikasi stok. | Pencarian/filter/pagination dan detail; harga referensi publik terlihat hanya bagi peran yang perlu. Barang belum terverifikasi tidak ditampilkan sebagai siap dijual. |
| Buat Ready Stock | Pelanggan dan metode penyerahan -> pilih barang dan ketersediaan -> tinjau -> simpan draf/pembayaran. | Informasi lunas, alokasi dan otorisasi pengambilan; jangan tampilkan DP sebagai persyaratan Ready Stock. |
| Buat Custom | Pelanggan dan spesifikasi -> komponen awal/jadwal/penawaran -> desain/persetujuan/DP -> diteruskan ke Produksi. | Tanggal mulai dan selesai nyata; pelanggan tidak perlu akun baru. Simpan draf tetap tersedia. |
| Detail pesanan | Ringkasan nomor/jenis/pelanggan, status terpisah, tindakan utama, rincian, lalu histori. | Pembayaran, desain, jadwal, kesiapan fisik, dokumen dan penerimaan tidak dilebur menjadi satu badge. Pusat dokumen ada di konteks ini. |
| Jadwal bersama | Daftar mingguan sebagai dasar; kalender/Gantt sederhana bila membantu. | Resource, Custom/Restock, tanggal mulai/selesai, konflik, material due, alasan perubahan. Hindari drag/drop sebelum aturan aman tersedia. |
| SPK | Ringkasan sumber/desain/jadwal, bahan dan penerimaan, progres tahap dan QC, hasil, rekonsiliasi. | Operator melihat pekerjaan yang ditugaskan. Semua kuantitas mencantumkan satuan dan sisa. |
| Transfer bahan/hasil | Nomor dokumen, sumber/tujuan, tabel jumlah, aktor/waktu, timeline, bukti dan selisih. | Tombol Disiapkan/Keluar/Diterima mengikuti peran dan fakta; cetak tersedia pada titik yang tepat. |
| Dokumen | A4 konsisten, identitas, nomor/versi, item/jumlah/satuan, ruang tanda tangan dan status draf/final/void. | Bedakan dokumen kosong untuk ditandatangani dan bukti yang sudah disahkan; jangan membuat tanda tangan otomatis. |

Pertahankan biru tua/putih, bahasa Indonesia, fokus keyboard, label input, angka rupiah/tanggal yang konsisten, serta komponen Blade dan aset lokal. Audit visual berikutnya pada 1366x768, 1920x1080 dan 390x844, termasuk modal dan print. Rekomendasi ini berasal dari inspeksi source; belum ada audit screenshot runtime baru karena dependensi Laravel belum tersedia.

## Hasil pengambilan katalog

[Produk Kami](https://taskainmurah.com/produk-kami/) menampilkan 109 entri pada enam halaman saat diambil. Snapshot berisi 109 URL produk unik, 108 harga referensi dan 109 URL gambar; **bukan 109 stok gudang terverifikasi**. Satu harga kosong adalah [Tas Kertas A1](https://taskainmurah.com/product/tas-kertas-a1/). Nama `Tb 1 G1` muncul pada dua URL berbeda: perlu review, jangan otomatis digabung.

Kategori publik bisa lebih dari satu per produk. Contohnya [Tb 3L/G1](https://taskainmurah.com/product/tb-3l-g1/) termasuk Custom dan Ready Stock; satu identitas sumber tidak boleh diimpor dua kali. Harga dan kategori publik tetap perlu verifikasi untuk operasi perusahaan. Label `instock` tidak memberikan jumlah barang. Dimensi, material, BOM, unit internal dan SKU resmi belum diambil/ditetapkan dari listing. Foto belum diunduh atau dipasang ke aplikasi.

Detail, mapping, data kosong dan cara memperbarui snapshot ada di [IMPOR-KATALOG.md](IMPOR-KATALOG.md).

## Baseline, dokumentasi dan keterbatasan bukti

- Lokal awal: `main` pada `4afbac710afbd2a85e67386b6442a7d569a1036c`, working tree bersih.
- Setelah fetch: `origin/main` pada `5561ea2ac8da9c35446144ba9cf3c025ce43d88f`. Diff aktual menambah `docs/ISCP_PERT12_FINAL_2026-12-22.drawio`, meskipun judul commit menyebut autentikasi. Basis awal pengembangan tim dibuat dari SHA ini tanpa mengubah pekerjaan anggota lain.
- Draw.io terbaru memiliki 11 halaman: konteks, DFD level 1, level 2 empat modul, level 3 QC, ERD terpadu dan ERD tiga modul. Klaim lama bahwa file Draw.io tidak tersedia sudah tidak sesuai checkout terbaru. Validitas isi diagram perlu dicocokkan saat schema baru benar-benar diterapkan.
- `schema-aktual.json` dan `ERD-detail.mmd` adalah snapshot terdokumentasi; tidak ada koneksi DB aktual pada audit ini. Jangan menyebutnya pemeriksaan schema runtime terbaru.
- Dokumen lama menyebut 59 tes/1.034 asersi, 64 Blade, Chrome dan Katalon. Itu laporan historis, bukan tes yang diulang pada sesi ini. `vendor/autoload.php` belum tersedia; `.env`/DB runtime tidak disiapkan untuk analisis ini. PHP CLI tersedia, tetapi regresi Laravel, browser, PDF runtime, MySQL/SQLite dan LAN belum dijalankan ulang.
- Bukti kiriman pelanggan sudah tersedia, tetapi upload masih opsional di `SalesController::confirmReceipt()` dan konfirmasi saat ini per Shipment, bukan jumlah penerimaan per baris. Bedakan pengiriman parsial (beberapa SJ, sudah ada) dari penerimaan sebagian dalam satu SJ (perlu rancangan bila SOP membutuhkan).
- Keluhan dosen bahwa surat jalan gagal dibuka adalah fakta demo yang dilaporkan. Source terbaru mempunyai route/view dokumen, dan laporan historis menyebut pengujiannya. Status bug runtime sekarang belum direproduksi; prompt meminta verifikasi terlebih dahulu.

## Urutan pengembangan berikutnya

1. Audit ulang checkout integrasi, pasang dependensi yang diperlukan, siapkan DB uji dan backup bila menyentuh data; rekam baseline tes.
2. Staging katalog, pemisahan demo/operasional, bukti pickup dan kesepakatan desain.
3. Rencana jadwal sebelum SPK dan material per tanggal; validasi bentrok/kapasitas bersama Kepala Produksi.
4. Transfer dua pihak, dokumen supplier, log harian/QC dan serah hasil/sisa bahan.
5. Sederhanakan UI mengikuti alur, lengkapi dokumen, uji terintegrasi dan demo LAN.
6. Sinkronkan schema/ERD/DFD/laporan terhadap hasil implementasi nyata; commit dan push ke branch kerja yang disepakati.

Prompt siap digunakan: [PROMPT-PENGEMBANGAN-TIM.txt](PROMPT-PENGEMBANGAN-TIM.txt). Aturan yang belum dikonfirmasi: [SOP-DAN-ASUMSI.md](SOP-DAN-ASUMSI.md). Panduan review branch: [RIWAYAT-INTEGRASI-BRANCH.md](RIWAYAT-INTEGRASI-BRANCH.md).
