# Laporan finalisasi ISCP CV Paperbag Abadi

28 Desember 2026, diperbarui 2 Januari 2027
Integrated Supply Chain Platform

## Ringkasan

ISCP menghubungkan Penjualan, Produksi dan QC, serta Gudang. Ketiga modul menggunakan data yang sama untuk melacak pesanan, persetujuan, mutu, alokasi dan penyerahan. Laporan, harga dan pengaturan mendukung ketiga modul.

Aplikasi menggunakan Laravel 12, Blade, aset lokal, dan zona waktu Asia/Jakarta. Instalasi Laragon memakai MySQL `cvpaperbagnew` melalui aplikasi di `http://127.0.0.1:8000`. SQLite tersedia sebagai database demo terpisah.

Pimpinan membaca ringkasan dan laporan serta memutus pengajuan harga. Admin Penjualan mencatat dan mengonfirmasi pembayaran aktual. Asisten Pimpinan mengajukan harga, menetapkan kebijakan, memantau riwayat pembayaran, serta mengambil satu keputusan pembelian bahan. Gudang mencatat kejadian fisik. Pemisahan itu mempertahankan jejak dari dokumen sumber ke stok, tanpa mengulang input.

Pengujian terbaru pada 2 Januari 2027 lulus **185 tes PHPUnit (3.723 asersi)** pada SQLite dan **104 halaman Blade** tanpa error.

Sebagai riwayat, regresi awal lulus 59 tes dan 1.034 asersi. Setelah penyederhanaan alur jadwal, tarif, dan UI/UX 28 Desember 2026, suite penuh lulus **96 tes PHPUnit (1.903 asersi)** pada SQLite, **15 tes kritis (543 asersi) + 21 migrasi lulus pada MySQL**, **88 view Blade** terkompilasi tanpa error, **41 tabel bisnis/otorisasi**, pemeriksaan browser headless pada `1366×768`, `1920×1080`, dan `390×844` tanpa overflow maupun ruang kosong sisi kanan, serta uji smoke LAN 9 peran lulus. Hasil aktual tercantum pada [Hasil Pengujian](../pengujian/HASIL-PENGUJIAN.md).

## Rekomendasi kebutuhan bahan ketika menerbitkan SPK

Restock memakai BOM produk asal. Untuk Custom, sistem mencari BOM dengan spesifikasi yang sesuai dengan kesepakatan. Admin Penjualan bisa meneruskan produk katalog acuan. Kepala Produksi memeriksa perubahan spesifikasi, menyesuaikan cadangan dan jumlah, serta menyusun manual jika acuan belum tersedia. Jumlah standar dan keputusan yang digunakan saat SPK diterbitkan disimpan pada kebutuhan bahan terkait.

Tabel bahan menampilkan pemakaian per unit, cadangan, total rencana, stok setelah kebutuhan SPK aktif, dan kekurangan. Gudang menggunakan kebutuhan tersebut untuk penyerahan dan rekomendasi pembelian. Barang Custom tetap terhubung ke pesanan asal setelah lolos QC. Rencana bahan tersimpan ketika SPK terbit dan mutasi stok dicatat pada penyerahan fisik.

## Antarmuka dan prioritas kerja

Pelanggan dan supplier dapat ditambahkan dari daftar melalui dialog. Penjualan memakai dialog untuk pembayaran, refund, pembatalan, dan konfirmasi penerimaan. Kepala Gudang mengatur batas stok dari kartu stok. Pilihan pelanggan, produk, supplier, dan bahan yang panjang dapat dicari pada formulir terkait. Filter daftar tetap tersedia ketika kembali dari detail. Prioritas dashboard menunjukkan pengiriman yang menunggu konfirmasi, SPK siap dikerjakan, rework, permintaan bahan, produk siap keluar, dan hasil produksi siap diterima sesuai peran.

## Pengguna dan tanggung jawab

| Pengguna | Tanggung jawab dan batas akses |
|---|---|
| Admin Penjualan | Pelanggan, katalog, draf Ready Stock dan Custom, penawaran, kesepakatan, pencatatan serta konfirmasi pembayaran dan refund, pengesahan, revisi, dan pembatalan. Melihat progres dan mencatat penerimaan pelanggan pada surat jalan terkait. |
| Asisten Pimpinan | Pengajuan harga produk dan tarif Custom kepada Pimpinan, kebijakan DP, batas negosiasi, pemantauan pembayaran, persetujuan pembelian bahan, cetak PO, pencatatan pengiriman PO dan komunikasi supplier. Membaca laporan lintas modul. |
| Pimpinan | Dashboard dan laporan Penjualan, pembayaran/piutang, Produksi, mutasi Gudang, persediaan dan pembelian bahan. Laporan dapat dicetak atau diekspor CSV. Menyetujui atau menolak pengajuan harga. |
| Kepala Produksi | BOM, kebutuhan produksi, SPK, penugasan, keputusan rusak permanen, tindak lanjut kekurangan, penutupan SPK, serta riwayat pekerjaan semua Operator. |
| Operator Produksi | SPK yang ditugaskan, desain terkait, mulai tahap, hasil, hambatan, pengajuan QC, rework, pencatatan bahan terpakai dan rusak, pengembalian sisa bahan, serta riwayat pekerjaannya sendiri. |
| Staf QC | Antrean, hasil pemeriksaan sebagian atau penuh, cacat dan penyebab, QC ulang, serta usulan rusak permanen. |
| Kepala Gudang | Master bahan dan supplier, minimum dan target stok, rekomendasi dan permintaan pembelian bahan, jadwal kirim bahan, restock, opname, penutupan sisa PO, serta pemantauan pekerjaan Petugas Gudang. Serah terima fisik dilakukan Petugas Gudang. |
| Petugas Gudang | Barang masuk, barang keluar, retur, penerimaan supplier, penyerahan bahan, penerimaan hasil dan sisa produksi. Melihat PO yang telah dikirim dengan rincian kuantitas. |
| Admin Sistem | Pengguna, role, identitas dan data produk standar. Harga jual diajukan Asisten dan disetujui Pimpinan, sedangkan kebijakan pembayaran ditetapkan Asisten. |

Pelanggan dan supplier memberi dan menerima informasi melalui petugas. Diagram konteks memakai delapan entitas inti. Matriks aksi dan hubungan data ada di [Rancangan Sistem](RANCANGAN-SISTEM.md).

## Penjualan dan pembayaran

**Ready Stock.** Admin Penjualan memilih pelanggan dan produk. Sistem mengambil harga resmi dari katalog, menyimpan snapshot harga dan alamat, serta mengecek stok tersedia. Admin Penjualan mencatat pembayaran penuh yang sudah diterima. Ready Stock dapat memakai Catat & sahkan pada detail pesanan. Saat pengesahan, sistem memeriksa ulang stok dan menambah reservasi secara atomik. Saldo fisik baru berkurang setelah penyerahan Gudang. Jika stok belum cukup, pembayaran yang diterima tetap tercatat dan dapat ditindaklanjuti melalui restock, penyesuaian pemenuhan atau refund.

**Custom.** Penjualan menyusun penawaran dari spesifikasi, kuantitas, harga satuan dan tenggat. Satu bukti lengkap cukup jika sudah memuat desain final dan kesepakatan. Berkas desain tersendiri dapat dilampirkan agar Produksi memakai acuan desain terpisah. Setelah DP minimum diterima dan dicatat, Penjualan mengesahkan dan kebutuhan produksi muncul otomatis. Setiap perubahan kesepakatan membuat versi baru. Revisi tersedia selama pesanan belum lunas, SPK belum terbit, dan belum ada barang keluar. Harga kesepakatan lama serta bukti versi terdahulu tersimpan.

**Pembayaran.** Admin Penjualan mencatat dana yang sudah diterima, baik tunai maupun transfer, dengan referensi dan waktu konfirmasi. Bukti sementara tetap menunggu konfirmasi Penjualan dan tidak menambah saldo. Refund dicatat melalui tindakan khusus setelah uang benar-benar dikembalikan, dengan alasan serta referensi. Pembayaran bersih dihitung dari penerimaan yang dikonfirmasi dikurangi refund aktual. Referensi ganda dalam satu pesanan dan jenis transaksi ditolak, sementara token tindakan melindungi klik ulang. Lampiran privat dapat dibaca peran pembayaran yang berwenang.

**Penyerahan.** Gudang membuka daftar Barang keluar dan melihat metode, alokasi serta kelunasan. Pesanan sah dan lunas dapat diserahkan bertahap hingga batas alokasi. Dokumen surat jalan merekam jumlah fisik, waktu, penerima dan referensi. Penjualan mencetak penawaran dari draf dan nota dari pesanan yang telah disahkan. Retur mengacu pada penyerahan asal. Retur Custom tetap pada item Custom.

## Pengiriman dan ongkos kirim

Pesanan baru memakai dua metode, yaitu ambil sendiri dan diantar perusahaan. Ekspedisi hanya dipertahankan untuk arsip transaksi lama. Asisten Pimpinan mengatur layanan pengiriman pada menu **Pengajuan harga**. Pengaturan mencakup biaya minimum antar, ambang gratis ongkir, dan izin pembayaran langsung ke ekspedisi. Admin Penjualan memilih metode, mengonfirmasi alamat tujuan, dan menyimpan ongkir sesuai kesepakatan. Ambil sendiri menggunakan Rp0. Ongkir yang dibayar pelanggan langsung ke ekspedisi berada di luar tagihan perusahaan.

| Skenario | Subtotal produk | Ongkir tagihan | Total | Pembayaran |
|---|---:|---:|---:|---|
| Ready Stock 100 × Rp2.500 diantar | Rp250.000 | Rp20.000 | Rp270.000 | Lunas Rp270.000 sebelum pengesahan. |
| Custom 500 × Rp4.000, DP 50% | Rp2.000.000 | Rp50.000 | Rp2.050.000 | DP Rp1.025.000, yaitu 50% dari total tagihan. Pelunasan Rp1.025.000. |

Penawaran, nota, riwayat pembayaran, dan laporan mengacu pada tagihan yang sama. Ketentuan yang berlaku saat kesepakatan tersimpan pada pesanan. Revisi ongkir, metode, atau alamat dilakukan selama pesanan belum lunas dan sebelum barang pertama keluar, dengan persetujuan pelanggan dan alasan yang dicatat. Selisih dana mengikuti saldo tagihan atau refund aktual yang ditangani Penjualan.

Gudang mencetak surat jalan per pengeluaran dan mengonfirmasi barang setelah serah terima fisik. Gudang menyelesaikan ambil sendiri langsung dan dapat melampirkan bukti saat konfirmasi. Untuk antar perusahaan, Petugas Gudang, kurir, dan pelanggan menandatangani surat jalan yang sama. Admin Penjualan mengunggah surat jalan akhir serta mencatat penerima aktual dan tanggal penerimaan. Untuk ekspedisi, nama ekspedisi dan resi opsional, dan penerimaan dicatat melalui bukti pelanggan atau ekspedisi. Stok berkurang hanya saat pengeluaran. Pesanan selesai setelah jumlah terpenuhi, semua surat jalan diterima, dan pembayaran lunas. Lihat [alur penyerahan final](ALUR-PENYERAHAN-FINAL.md).

**Katalog PDF.** Admin Penjualan mengunduh seluruh produk aktif, hasil filter, atau produk yang dipilih. Dokumen A4 memuat logo, identitas, nama, kode, foto atau ilustrasi, bahan, ukuran, harga jual, dan ketersediaan saat dibuat. Informasi supplier, harga beli, HPP, dan laba tetap di dokumen internal. Admin Sistem dapat mengunggah foto dan mengatur status produk dari master.

## Produksi, QC dan penyelesaian

1. Kepala Produksi merawat standar pemakaian per unit, satuan, catatan, dan cadangan. Restock memakai BOM produk asal. Custom merekomendasikan satu BOM yang sesuai spesifikasi dan tetap menyediakan pengisian manual. Sistem mengalikan pemakaian dengan target, menambahkan cadangan, lalu membulatkan sesuai satuan. Jumlah lembar, buah, dan pcs dibulatkan ke atas. Pada SPK, rekomendasi standar tersimpan terpisah dari kebutuhan awal yang ditetapkan.
2. Gudang melihat kebutuhan, stok tersedia, dan jumlah yang dapat diserahkan. Kepala Produksi dapat meminta bahan tambahan dengan memilih bahan, tahap, jumlah, dan alasan, serta melampirkan referensi QC bila tersedia. Gudang menyerahkan fisik sebagian atau penuh atau menindaklanjuti kekurangan lewat pembelian bahan. Stok berkurang pada konfirmasi fisik.
3. Operator mengajukan hasil beserta bukti bertanda tangannya. Staf QC memeriksa kuantitas yang diajukan dan melampirkan lembar hasil dengan tanda tangan Operator dan Staf QC. Hasil lolos dapat diteruskan ke tahap berikutnya. Unit gagal yang bisa diperbaiki diajukan ulang dengan referensi asal. Untuk rusak permanen, QC mencatat cacat dan penyebab lalu Kepala Produksi menetapkan. Jika target 200 dan hasil layak 195, Kepala Produksi menentukan bahan untuk lima pengganti, lalu membuka penggantinya pada SPK yang sama. Pengganti melalui tahap dan QC, dengan target akhir tetap 200.
4. Gudang menerima hasil fisik hingga batas lolos QC final. Custom dialokasikan ke pesanan asal. Restock menambah persediaan standar. Kekurangan terhadap target tetap terlihat setelah penutupan dan dapat ditangani melalui SPK lanjutan dari kebutuhan yang sama.
5. Panel **Pemakaian bahan** menampilkan jumlah diserahkan, terpakai, rusak, dikembalikan, dan statusnya. Operator mencatat pemakaian semua bahan dalam satu formulir, lalu mengajukan sisanya dengan bukti bertanda tangannya. Petugas Gudang mengambil semua sisa sekaligus dengan bukti bertanda tangan kedua pihak, dan stok bahan baku bertambah saat itu. Kepala Produksi menutup SPK setelah hasil diterima dan pemakaian bahan lengkap. Penutupan dengan kekurangan membutuhkan konfirmasi dan alasan yang tercatat. Pesanan lunas dan teralokasi dapat dikirim saat SPK terbuka.

## Pembelian bahan dan harga

**Pembelian bahan.** Kepala Gudang mengajukan pembelian dari menu **Supplier**, kartu stok, atau tombol **Beli semua** di Persediaan. Asisten mengambil keputusan dan mencatat pengiriman PO. Petugas Gudang memasukkan jumlah lolos dan ditolak, serta alasan bila ada penolakan. Nomor internal dibuat otomatis, bukti dari supplier wajib dilampirkan, sedangkan nomor supplier dan catatan tambahan opsional. Jika dari 1.198 lembar hanya 1.000 lolos, stok bertambah 1.000 dan sisa kewajiban adalah 198. Penggantian sebagian atau penuh diperiksa pada PO asal sampai sisa kewajiban terpenuhi.

**Harga dan kebijakan.** Asisten mengajukan harga produk standar atau tarif Custom beserta alasannya. Pimpinan menyetujui atau menolak dengan catatan. Harga acuan, nilai baru, pengaju, pemutus, dan waktunya tersimpan. Harga berlaku pada transaksi berikutnya setelah disetujui, sedangkan kebijakan DP, negosiasi, dan pengiriman berlaku saat disimpan Asisten. Riwayat ketetapan DP dan batas negosiasi menampilkan nilai lama dan baru. Produk standar yang baru dibuat tersedia untuk penjualan setelah harganya disetujui.

## Persediaan dan rekomendasi pembelian

Kepala Gudang mengatur minimum dan target pada kartu stok. Bahan mendukung tiga desimal, produk standar memakai jumlah bulat, dan perubahan tercatat dalam audit. Stok tersedia adalah fisik layak dikurangi alokasi. Persediaan memuat empat kondisi berlabel, yaitu Habis, Stok rendah, Batas minimum, dan Aman. Habis dan rendah ditandai merah, batas minimum berwarna amber. Dashboard menautkan bahan yang perlu ditangani.

Persediaan memuat Ready Stock dan bahan baku. Hasil Custom milik satu pesanan, sehingga dipantau lewat Barang masuk dan Barang keluar. Setiap bahan masuk, keluar, atau kembali tercatat pada kartu stok dengan waktu, jumlah, petugas, dan nomor surat yang dapat dibuka.

Untuk bahan, sistem memproyeksikan stok tersedia ditambah sisa PO yang sudah dikirim, dikurangi kebutuhan SPK yang belum diserahkan. Proyeksi di bawah minimum atau negatif memicu saran pemenuhan hingga target. Pengajuan aktif yang belum dikirim mengurangi saran baru dan tampil terpisah. PO yang terlambat tetap menjadi kewajiban supplier dan memunculkan peringatan jika kebutuhan SPK belum tercakup pada tenggat. Saat target nol, sistem memakai kebutuhan dan batas yang tercatat serta menampilkan ajakan menetapkan target.

| Contoh | Hasil |
|---|---|
| Kraft 80 lembar, minimum 100, target 300 | Stok rendah. Saran beli 220 lembar. |
| Kraft yang sama dengan sisa PO terkirim 150 atau 20 lembar | Saran tambahan 0. Proyeksi masing-masing 230 dan 100. Stok aktual tetap rendah. |
| Stok bahan 300, minimum 100, target 300, kebutuhan SPK 520 | Kekurangan produksi 220 lembar. Saran beli 520 lembar. |
| Kraft 80 lembar dengan pengajuan aktif 220 | Saran tambahan 0. Saran kembali menjadi 220 bila pengajuan ditolak dan saldo tetap. |
| Produk standar fisik 200 pcs, alokasi 100, minimum 120, target 200 | Saran restock 100 pcs jika belum ada pasokan terencana. |

Tombol **Beli semua** di Persediaan mengisi satu formulir dengan semua bahan di bawah minimum sampai target stok, di luar bahan yang sudah diajukan. Untuk satu bahan, tombol **Ajukan pembelian** mengisi bahan, jumlah, satuan, supplier utama jika tersedia, alasan, dan SPK jika sumbernya tunggal. Kepala Gudang memastikan harga, kuantitas, serta jadwal, kemudian mengirim permintaan untuk satu keputusan Asisten. Saat disimpan, sistem menghitung ulang pasokan dan mencatat alasan pengajuan tambahan. Penerimaan parsial yang lolos mengurangi sisa PO dan menambah stok; barang ditolak dicatat di penerimaan asal. Produk Custom dipenuhi dari SPK dan dialokasikan ke pesanan masing-masing.

## Laporan dan keluaran

| Layanan | Keluaran |
|---|---|
| Penjualan | Nilai pesanan sah menurut tanggal pengesahan, penerimaan bersih menurut tanggal konfirmasi, tagihan, pemenuhan dan filter Ready Stock/Custom. |
| Pembayaran dan piutang | Rincian penerimaan dan refund aktual, serta posisi piutang pesanan berjalan. |
| Produksi | Target, hasil final, hasil diterima, kekurangan, status aktif atau selesai, serta keterlambatan dan temuan QC. |
| Efisiensi Produksi | First-Pass Yield QC (tahap `requires_qc` awal), rasio rework, jumlah rusak permanen, standar BOM vs realisasi (`consumed + waste + transit_loss`), serta ketepatan jadwal tutup SPK (`due_date`). |
| Gudang | Kartu stok, mutasi periode, posisi fisik dan alokasi, minimum, target, serta status stok tersedia. |
| Pembelian bahan | Permintaan, keputusan, PO, penerimaan dan retur supplier. |
| Dokumen | Katalog PDF A4, penawaran, nota, SPK, PO, bukti penerimaan dan surat jalan. |

Laporan layar, cetak dan CSV memakai data dan filter yang sama. PDF menggunakan dialog cetak browser. Temuan gagal QC menghitung hasil pemeriksaan, termasuk pemeriksaan ulang. Unit lolos final dihitung dari tahap final. Posisi piutang dan persediaan yang terkini diberi keterangan pada laporan.

## Dampak migrasi dan integritas data

Migrasi `2026_12_21_000050_add_bukti_konfirmasi_pelanggan` memperluas tabel `shipments` dengan sumber konfirmasi, path bukti privat, dan waktu pencatatan. Tanggal diterima tetap memakai kolom yang tersedia. Data lama diperiksa setelah migrasi MySQL lokal dan SQLite demo.

Migrasi `2026_12_21_000040_add_ongkos_dan_penerimaan_pengiriman` menambah atribut ongkir dan snapshot pada pesanan serta atribut kirim dan penerimaan pada surat jalan. Kebijakan menggunakan tabel `settings`, sedangkan histori revisi memakai `order_revisions`. Pesanan dan surat jalan lama tetap dapat dibuka dengan data tanggal, referensi, tagihan, dan pembayaran sebelumnya.

Migrasi `2026_12_19_000020_add_final_workflow_audit_fields` menambah catatan keputusan pembayaran, snapshot tarif resmi Custom dan relasi tindak lanjut riwayat harga lama. Kolom baru bersifat opsional untuk transaksi lama. Pengajuan harga lama tetap tersimpan dan dapat dirujuk oleh pengajuan baru.

Status lama `approval` dan `verified` pada permintaan barang tampil bersama permintaan baru yang menunggu keputusan Asisten. PO yang sudah disetujui atau sudah dikirim mempertahankan status dan riwayatnya. Penyederhanaan pembayaran memakai skema yang sudah ada. Status pending lama menunggu tindakan Penjualan. Status sah dan ditolak, identitas pemeriksa historis, tanggal, serta lampiran dipertahankan.

Kontrol server meliputi izin per aksi dan dokumen, lampiran privat, transaksi stok, validasi kuantitas, referensi penerimaan per item PO, serta token untuk menangani retry. Saldo tersedia menggunakan fisik dikurangi alokasi. Mutasi fisik dicatat melalui sumber PO, SPK, surat jalan, retur atau opname.

Migrasi `2026_12_20_000030_finalize_material_and_catalog_workflows` menambah tabel permintaan bahan tambahan dan kolom untuk foto aktif, acuan BOM, jumlah awal dan standar, rencana pengganti, serta bukti/alasan penerimaan. Nomor supplier dan catatan dapat kosong. Cadangan dibuat sebelum migrasi MySQL dan SQLite. Jumlah serta saldo transaksi lama diverifikasi tetap sama pada MySQL aktif.

## Skenario demo dan asumsi

| Skenario | Hasil yang diperiksa |
|---|---|
| Ready Stock | Stok awal 200 pcs. Pesanan 100 × Rp2.500 dilunasi dan dicatat oleh Penjualan. Pengesahan mempertahankan fisik 200 serta mengalokasikan 100. Penyerahan menghasilkan fisik 100 dan alokasi 0. |
| Custom | Pesanan 500 × Rp4.000, DP Rp1.000.000 dan pelunasan Rp1.000.000. PO 250 lembar diterima 240 layak dan 10 ditolak. Saldo bahan 540 sebelum 520 diserahkan. QC mengolah 480 lolos dan 20 rework menjadi 500 unit baik. Contoh rekonsiliasi memakai 500 lembar terpakai, 10 waste dan 10 kembali. Saldo akhir bahan 30 lembar. |
| Restock | Tersedia 100 pcs, minimum 120, target 200. Kebutuhan 100 dibuat Gudang, diproduksi dan diterima. Saldo kembali 200 pcs. |

Nilai awal simulasi adalah tarif Custom Rp4.000, DP minimum 50%, dan batas negosiasi 5%. Ready Stock memerlukan pembayaran penuh sebelum pengesahan. Semua pesanan memerlukan pelunasan sebelum penyerahan. Angka tersebut merupakan asumsi demo. Kewenangan Admin Penjualan untuk memeriksa kas atau penerimaan transfer mengikuti penugasan perusahaan. Setiap pencatatan mengacu pada transaksi yang benar-benar terjadi.

## Verifikasi dan referensi teknis

Revisi pengiriman lulus 55 tes Laravel dengan 946 asersi, 56 pemeriksaan Blade, 4 alur end-to-end regresi, dan 14 pemeriksaan integritas. Chrome menguji form ekspedisi pada 1366 dan 390 px serta memproses dua surat jalan sampai kedua penerimaan dikonfirmasi. Migrasi diuji pada cadangan MySQL dan SQLite sebelum diterapkan pada database lokal.

Finalisasi katalog, BOM, QC dan penerimaan lulus 50 tes Laravel dengan 838 asersi, 55 view Blade, empat skenario Chrome end-to-end, 14 pemeriksaan saldo dan 60 pemeriksaan browser. Uji terarah mencakup katalog A4 tiga cakupan, snapshot BOM, hasil final 200 pcs dengan lima pengganti pada satu SPK, serta penerimaan 1.198 lembar tanpa surat jalan supplier.

Penyederhanaan pembayaran lulus 43 tes Laravel (625 asersi), empat skenario browser end-to-end, 14 pemeriksaan database browser, delapan pemeriksaan pembayaran MySQL, dan uji alokasi bersamaan pada MySQL serta SQLite.

Pembaruan rekomendasi pembelian lulus 46 tes Laravel dengan 709 asersi, empat skenario end-to-end dan 14 pemeriksaan saldo/integritas. Uji serentak di MySQL dan SQLite mengonfirmasi satu pengajuan dari dua percobaan pembelian pada saran yang sama, serta satu alokasi pesanan saat stok terbatas. Catatan tampilan dan lingkungan pengujian ada di dokumen hasil uji.

- [Hasil pengujian](../pengujian/HASIL-PENGUJIAN.md) memuat hasil Laravel, migrasi, browser, dan konkurensi.
- [Panduan demo, LAN dan pemulihan](PANDUAN-DEMO.md) memuat cara menjalankan dan skenario per peran.
- [Rancangan, matriks peran, DFD, ERD dan peta KF](RANCANGAN-SISTEM.md) memuat perubahan desain.
- [ERD detail](../diagram/ERD-detail.mmd) dan [skema aktual](../data/schema-aktual.json) berasal dari database yang telah dimigrasikan.
- [SRS](../word/SRS-CV-Paperbag-Abadi.docx) memuat kebutuhan fungsional dan nonfungsional, sedangkan [SKPL](../word/SKPL-CV-Paperbag-Abadi.docx) memuat DFD, ERD, kamus data, dan model antarmuka.

## Pembaruan implementasi tim — 26 Desember 2026

Katalog kini mempunyai preview/import idempotent, status verifikasi harga/opname, 109 referensi produk dan pengambilan foto lokal opt-in. Pada demo terpisah tersedia 51 foto produk; 58 URL lain adalah placeholder sumber. Harga dan saldo demo tetap simulasi.

Alur awal integrasi tim (26 Desember 2026) sempat memakai slot tentatif pra-SPK; sejak penyederhanaan 28–29 Desember 2026, `Jadwal produksi` (`/jadwal-produksi`) dikelola penuh oleh **Kepala Produksi** berbasis **kapasitas produksi harian** (`schedule_allocations`, minimal 3 hari kerja khusus Custom, dan kalender kapasitas via `Ubah jadwal` saat penerbitan SPK), sementara Admin Penjualan mendapat ringkasan antrean & peringatan target pada form/detail Custom (`403` untuk URL jadwal). Kesepakatan/pengesahan Custom berjalan tanpa blokir slot pra-SPK. Transfer bahan membedakan persiapan, pengeluaran dan penerimaan akun Produksi; STH diterbitkan Kepala Produksi dan diterima fisik Petugas Gudang; Operator mencatat hasil & mengajukan QC dalam satu transaksi atomik; Staf QC menerima antrean hanya dari hasil yang diajukan Operator dengan tahap QC adaptif kategori. Dokumen mendukung A4/PDF dan akses per peran.

Pengujian integrasi dasar tim (26 Desember 2026) mencapai 76 tes Laravel / 1.190 asersi pada SQLite dan 72 Blade; pengujian lengkap lintas database MySQL dan akses LAN 9 akun sudah dijalankan pada fase finalisasi 28 Desember 2026.

Rincian implementasi, bukti dan fitur yang masih terbatas ada di [HASIL-PENGEMBANGAN-TIM.md](HASIL-PENGEMBANGAN-TIM.md). Cara menjalankan dan skenario terbaru ada di [PANDUAN-DEMO.md](PANDUAN-DEMO.md). ERD/schema terbaru (**41 tabel bisnis/otorisasi**) dihasilkan dari skema migrasi aktual (`ERD-detail.mmd` dan `schema-aktual.json`). Stock aktual, harga resmi, kapasitas dan SOP bukti tetap perlu validasi perusahaan.

## Pembaruan finalisasi — 28 Desember 2026

- **Penyelesaian & proteksi selisih transit bahan (STB):** Menambahkan tindakan terkendali untuk mencatat sisa hilang/rusak transit (`waste` atau `shortage` transit) oleh Kepala Produksi atau Kepala Gudang dengan alasan wajib, bukti opsional, dan cetakan A4/`?pdf=1` tanpa menambah stok Gudang secara otomatis; SPK tetap tertahan di `materials` selama penerimaan fisik layak (`accepted_initial + accepted_transit_replacement`) masih kurang dari kebutuhan awal (`initial_quantity`) hingga bahan tambahan (`reason = transit`) diterima fisik.
- **Pengembalian sisa bahan dua pihak (SRB):** Menambahkan alur dokumen pengajuan `SRB` (`material_returns`, `material_return_lines`, `material_return_receipts`) beserta cetak A4/`?pdf=1`; saldo stok Gudang baru bertambah saat Gudang mencatat penerimaan fisik.
- **Slot jadwal Restock & Reschedule terkontrol:** Penerbitan SPK Restock baru ikut dicatat ke `schedule_slots`. Kepala Produksi dapat menjalankan Reschedule dengan alasan wajib, pemeriksaan bentrok antrean eksklusif, proteksi progres SPK berjalan, serta audit penuh.
- **Tanda tangan digital dua pihak & kebersihan UI Expo:** Menyediakan tanda tangan canvas HTML5 (`ttd_*` privat berizin) serta panel pratinjau bukti dua kolom pada STB, STH, SRB, dan Surat Jalan; menghapus seluruh label demo/simulasi/latihan dari tampilan utama dan seeder.
- **Pelacakan pesanan end-to-end, notifikasi antardivisi, peringatan tenggat & Efisiensi Produksi:** Panel kronologi 5 langkah transaksi nyata pada detail pesanan (`OrderTimeline`), notifikasi lintas peran berbasis database di header (`interdivision_notifications`), badge merah/amber untuk keterlambatan atau tenggat `<= 2 hari` (`DeadlineAlert`), serta laporan **Efisiensi Produksi** (`module=efficiency`) layar, A4, dan CSV.
- **Alur jadwal lurus satu arah & tarif batas bawah Custom:** Halaman `Jadwal produksi` (`/jadwal-produksi`) menjadi **100% *read-only*** bagi Admin Penjualan dan peran pemantau (`POST /jadwal-produksi` mengembalikan `403` untuk `sales`). Kesepakatan dan pengesahan Custom tidak lagi diblokir slot pra-SPK. Kepala Produksi menetapkan jadwal langsung berstatus `confirmed` (tanpa langkah tentatif/konfirmasi ulang) melalui modal **+ Tetapkan jadwal** atau langsung pada formulir penerbitan SPK (Custom & Restock) dengan validasi anti-bentrok antrean eksklusif. Pada tarif Custom, hanya **batas bawah** kebijakan diskon yang dikunci (`OrderPricing::minimum()`) dan harga di atas tarif standar diperbolehkan.
- **Detail SPK 4 tab alur berurutan & proporsi UI/UX bersih:** Halaman SPK disederhanakan menjadi 4 tab (`1. Kerja & Tahap`, `2. Bahan & Gudang`, `3. Mutu (QC) & Hasil Jadi (STH)`, `4. Desain, Rekonsiliasi & Tutup SPK`) dengan banner **Langkah Berikutnya** (`#langkah-berikutnya`), pratinjau desain `object-contain`, aksi bahan sejajar (Tambah Bahan, Terima STB, SRB), pengisian modal `<dialog>` 2 kolom + signature pad `120px`, kontainer lebar penuh tanpa ruang kosong di kanan, serta stepper pelacakan pesanan 8 tahap (4×2 di `1366×768` dan 8×1 di `1920×1080`).
- **Hasil verifikasi fase 28 Desember 2026:** **96 tes PHPUnit (1.903 asersi)** pada SQLite (`22,61 detik`), **15/15 tes kritis (543 asersi) + seluruh 21 migrasi pada MySQL**, **88 view Blade**, **41 tabel bisnis/otorisasi**, verifikasi browser headless lintas peran (`1366×768`, `1920×1080`, `390×844`, `overflow: false`, `rightGapRatio <= 0,036`, `/jadwal-produksi` turun dari `1.458 px` ke `832 px` untuk Produksi dan `1.316 px` ke `832 px` untuk Penjualan), serta uji smoke LAN 9 akun (`http://192.168.1.6:8000`) lulus seluruhnya.

## Pembaruan finalisasi — 29–30 Desember 2026

- **Penjadwalan kapasitas produksi harian & form SPK terpadu:** Penjadwalan `/jadwal-produksi` dan `/produksi` (digabung menjadi 2 tab `Daftar pekerjaan` + `Jadwal`) memakai tabel `schedule_allocations` serta kolom kapasitas `schedule_resources` (`1.000 pcs/hari` + lembur opsional maks. `+200 pcs`, hari libur Minggu, kapasitas lintas kategori pada satu lini tanpa menggandakan kapasitas, dan aturan minimal 3 hari kerja khusus Custom). Akses jadwal dibatasi khusus **Kepala Produksi** (`sales`/`warehouse`/`clerk` → `403`); Penjualan hanya melihat ringkasan antrean non-sensitif (`ProductionQueueSummary`).
- **Master bahan baku 46 item & 109/109 katalog acuan:** `MaterialCatalog` & `CategoryBomDemoSeeder` menyelaraskan 109 produk aktif katalog dengan master bahan baku aktif dan BOM kategori 3 tingkat (`MaterialRecommendation`), serta dropdown bahan terstruktur pada form Custom dan master produk.
- **Pengiriman bahan kolektif terjadwal (`KRM-YYMM-XXXX`):** Menambahkan `material_deliveries` dan `material_delivery_items` (`MaterialDeliveryService`, `MaterialDeliveryController`) untuk pengelompokan daftar ambil gabungan Petugas Gudang sambil mempertahankan STB (`material_transfers`) terpisah per SPK.
- **Lembar Hasil Pemeriksaan QC (`QC-YYMM-XXXX`), bukti wajib & STH jemput:** Migrasi `2026_12_29_000020`, `2026_12_29_000050`, dan `2026_12_30_000010` menambah `bukti_qc_path`, `number` (`QC-YYMM-XXXX`), `remaining_after`, `rework_qty`, `scrap_proposed_qty`, `scrap_reason`, dan `output_handovers.bukti_serah_path`. Staf QC dapat mencetak draf pratinjau A4 sebelum menyimpan, wajib melampirkan bukti bertanda tangan (`SampleQcProof` khusus demo/testing), dan memakai pilihan cacat dinamis (`QcTemplates`). Produksi mengajukan jemput STH beserta bukti selesai (`SampleHandoverProof`) sebelum Petugas Gudang mencatat penerimaan fisik.
- **Pemisahan peran Gudang & Ringkasan 9 peran tersinkronisasi:** Izin `warehouse.execute` & `sales.ship` membatasi eksekusi fisik khusus `clerk` (Kepala Gudang baca-saja untuk transaksi fisik); `DashboardController` bersama `dashboard.blade.php`, `management-dashboard.blade.php`, dan `admin-dashboard.blade.php` menyelaraskan kartu, filter, dan prioritas seluruh 9 peran terhadap transaksi aktual.
- **Status verifikasi terkini (30 Desember 2026):** **44 tabel bisnis/otorisasi** tersinkronisasi (`schema-aktual.json` & `ERD-detail.mmd`), **99/99 view Blade** terkompilasi tanpa error, `node --check public/assets/app.js` lulus, dan suite penuh `php artisan test` mencatat **167/170 tes lulus (`3.198` asersi)** dengan 3 kegagalan lama pada tampilan. Ketiganya sudah lulus sejak 2 Januari 2027, lihat [HASIL-PENGUJIAN.md](../pengujian/HASIL-PENGUJIAN.md).

## Penyesuaian Nama Tabel Database Sesuai ERD Final — 1 Januari 2027

- **Penyelarasan skema fisik (`2027_01_01_000010_rename_business_tables_to_erd.php`):** Seluruh **44 tabel bisnis/pendukung** pada MySQL `cvpaperbagnew` dan SQLite `database/demo.sqlite` diubah namanya ke huruf kecil `snake_case` mengikuti entitas pada 4 halaman ERD final (*ERD Terintegrasi*, *ERD Penjualan*, *ERD Gudang*, *ERD Produksi*), sedangkan **8 tabel infrastruktur Laravel** (`migrations`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `sessions`, `password_reset_tokens`) dipertahankan. Seluruh data lama, ID, kolom, indeks, constraint, dan 103 foreign key tetap terjaga.
- **Penyesuaian aplikasi & dokumentasi SKPL:** Seluruh **42 model Eloquent** (`$table` + FK eksplisit), query mentah/validasi/seeder/skrip utilitas telah diperbarui; tabel pemetaan lengkap dan Kamus Data berformat caption SKPL (`Nama Entitas (nama_tabel)`) disinkronkan ke [KAMUS-DATA-DAN-PEMETAAN-TABEL.md](KAMUS-DATA-DAN-PEMETAAN-TABEL.md), [schema-aktual.json](../data/schema-aktual.json), dan [ERD-detail.mmd](../diagram/ERD-detail.mmd).

## Pembaruan untuk Expo — 2 Januari 2027

- **Bukti antar divisi:** Pengajuan QC, kirim dan terima bahan, permintaan jemput, penerimaan hasil, penerimaan pembelian, serta pengembalian sisa bahan ditolak server bila tanpa bukti. Lembar hasil QC memuat tanda tangan Operator dan Staf QC.
- **Pemantauan Kepala:** Kepala Gudang dan Kepala Produksi melihat pekerjaan bawahannya dan langkah pengiriman bahan. Serah terima tetap dicatat oleh Petugas Gudang dan Operator.
- **Status yang jelas:** Detail pesanan dan halaman Gudang menyebut apa yang ditunggu dan siapa pelaksananya. Penjualan hanya melihat proses saat ini tanpa rincian kerja bagian lain.
- **Riwayat:** Barang masuk punya tab Riwayat untuk pembelian, hasil produksi, sisa bahan, dan retur. Operator dan Kepala Produksi punya menu Riwayat pekerjaan.
- **Harga:** Harga baru diajukan Asisten dan berlaku setelah disetujui Pimpinan.
- **Revisi sederhana:** Revisi menjadi satu langkah oleh Penjualan dan ditutup setelah pesanan lunas atau SPK terbit.
- **Jadwal diganti:** Penjualan mendapat pemberitahuan dan kartu pada detail pesanan agar pelanggan dikabari.
- **Sisa bahan dan pembelian:** Jumlah sisa terisi otomatis, diambil Gudang sekaligus dengan bukti, dan bahan yang menipis dapat dibeli dalam satu pengajuan. Menu Pengadaan berganti nama menjadi Supplier.
- **Tampilan:** Informasi dan menu yang dobel dihapus, istilah diseragamkan, dan daftar di ponsel tampil sebagai kartu.
- **Database:** Migrasi `2027_01_02_000010_add_proof_path_to_qc_submissions` menambah satu kolom bukti pada pengajuan QC. Jumlah tabel tidak berubah.

Rincian tiap perubahan ada di [HASIL-PENGEMBANGAN-TIM.md](HASIL-PENGEMBANGAN-TIM.md).
