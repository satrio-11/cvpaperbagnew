# Laporan Analisis dan Implementasi Sistem ISCP

**Sistem Penjualan, Produksi, dan Gudang CV Paperbag Abadi**

Dokumentasi aplikasi berbasis web, 18 Desember 2026

## Ringkasan

ISCP (*Integrated Supply Chain Platform*) CV Paperbag Abadi adalah aplikasi internal berbasis web yang menghubungkan pencatatan pesanan pelanggan, pengelolaan produksi, dan pengendalian persediaan. Aplikasi mencakup penjualan produk **Ready Stock** dan pesanan **Custom**, produksi berdasarkan pesanan atau kebutuhan **Restock**, serta pengadaan, penerimaan, pengeluaran, dan retur barang. Gudang dan Penjualan membaca jumlah persediaan dari sumber yang sama. Kepala Produksi, Operator, dan Staf QC menggunakan Surat Perintah Kerja (SPK) sebagai rujukan untuk bahan, tahapan, dan hasil pemeriksaan.

Tujuh peran internal memiliki akses sesuai tanggung jawab. Pelanggan dan supplier memberikan atau menerima informasi melalui petugas terkait. Sistem membedakan stok fisik dari stok yang sudah dialokasikan, uang yang dilaporkan dari uang yang telah diverifikasi, serta produk yang diajukan ke pemeriksaan mutu atau **Quality Control (QC)** dari hasil yang lolos. Pemisahan tersebut memungkinkan satu transaksi ditelusuri dari dokumen asal sampai perubahan stok atau penyerahan. Versi ini dijalankan dengan Laravel, Blade, dan SQLite untuk pengembangan serta demonstrasi lokal.

## 1. Latar belakang, tujuan, dan ruang lingkup

Pada proses pemenuhan pesanan, Penjualan perlu mengetahui apakah barang siap diserahkan, Produksi perlu mengetahui spesifikasi dan kebutuhan bahan, dan Gudang perlu mengetahui berapa stok yang tersedia setelah memperhitungkan alokasi. Pencatatan yang terpisah dapat menimbulkan risiko stok dijanjikan dua kali, desain produksi tidak sesuai versi kesepakatan, atau barang dikeluarkan sebelum pembayaran memenuhi syarat. Risiko tersebut menjadi dasar rancangan aplikasi.

Tujuan sistem adalah menyediakan sumber informasi bersama, memastikan setiap perpindahan pekerjaan mempunyai referensi, dan menyediakan pengendalian pada keputusan yang berdampak pada pembayaran, mutu, dan persediaan. Pimpinan dapat memantau hasil tiga modul melalui laporan serta menetapkan kebijakan yang dipakai pada transaksi baru.

| Cakupan | Proses awal | Hasil akhir |
|---|---|---|
| Penjualan | Data pelanggan, kebutuhan produk, atau spesifikasi dan desain | Pesanan sah, pembayaran terverifikasi, nota, dan riwayat penyerahan atau pembatalan |
| Produksi dan QC | Kebutuhan Custom yang sah atau permintaan Restock | SPK, realisasi bahan, hasil inspeksi, dan hasil jadi yang diterima Gudang |
| Gudang dan Pengadaan | Data bahan/supplier, kebutuhan pembelian, perubahan stok, dan permintaan pemenuhan | PO dan penerimaan, mutasi persediaan, alokasi, surat jalan, serta riwayat retur |
| Fitur bersama | Login, pengaturan perusahaan, master data, dan pencarian | Menu sesuai peran, referensi dokumen, laporan, dan riwayat aktivitas |

## 2. Pengguna dan hak akses

| Aktor | Kewenangan utama | Informasi yang diperlukan dari modul lain |
|---|---|---|
| Admin Penjualan | Kelola pelanggan, buat dan sahkan pesanan, catat kesepakatan, verifikasi pembayaran dan refund, ajukan revisi, cetak dokumen penjualan | Ketersediaan produk melalui katalog serta progres SPK dan penyerahan melalui detail pesanan |
| Pimpinan | Kelola akun, produk standar, harga, identitas perusahaan, kebijakan penjualan, dan ambang otorisasi PO. Setujui PO pengecualian dan baca laporan tiga modul | Ringkasan serta dokumen lintas modul sesuai izin baca untuk pengawasan |
| Kepala Produksi | Kelola BOM, susun dan terbitkan SPK, tetapkan operator, putuskan rusak permanen dan revisi, serta tutup SPK | Kebutuhan Custom yang terkait, versi spesifikasi, kebutuhan Restock, kesiapan bahan, dan penerimaan hasil |
| Operator Produksi | Kerjakan SPK yang ditugaskan, catat hambatan, ajukan hasil atau rework, dan catat pemakaian bahan | Desain SPK sendiri, bahan yang telah diserahkan, dan hasil pemeriksaan QC |
| Staf QC | Inspeksi pengajuan tahap dan rework, catat hasil, serta usulkan rusak permanen | Standar mutu, desain terkait SPK, jumlah yang diajukan, dan hasil inspeksi sebelumnya |
| Kepala Gudang | Kelola bahan dan supplier, ajukan Restock, terbitkan dan tutup PO, lakukan opname, serta konfirmasi pekerjaan Gudang | Kebutuhan bahan dan hasil lolos final dari Produksi serta kelayakan pengeluaran pesanan |
| Petugas Gudang | Terima barang supplier, catat hasil pemeriksaan bahan dan retur, serahkan atau terima kembali bahan, terima hasil produksi, serta keluarkan dan terima retur barang pelanggan | PO yang sudah diterbitkan dan kuantitasnya, bagian logistik SPK, serta penerima, alamat, dan status kelayakan penyerahan |
| Pelanggan | Sampaikan permintaan, spesifikasi, desain, kesepakatan, informasi pembayaran, dan data penerimaan | Penawaran, nota, dan status pemenuhan yang disampaikan petugas |
| Supplier | Sampaikan informasi barang dan dokumen pengiriman, penuhi PO, serta tindak lanjuti retur | PO, informasi pemeriksaan barang datang, dan jumlah yang perlu diganti |

Tujuh baris pertama adalah akun internal. Pelanggan dan supplier berinteraksi melalui petugas dan dokumen. Pemeriksaan izin berlaku pada menu, pencarian, URL langsung, tindakan penyimpanan, referensi, dan unduhan. Operator hanya dapat membuka SPK serta desain yang ditugaskan. Petugas Gudang dapat membaca jumlah pada PO yang telah diterbitkan. Nominal pembelian hanya tersedia bagi Kepala Gudang dan Pimpinan. Hak pengawasan Pimpinan berbeda dari hak tindakan operasional, sehingga verifikasi pembayaran, inspeksi QC, dan konfirmasi Gudang tetap berada pada peran pelaksana.

## 3. Katalog layanan dan keluaran sistem

Dalam laporan ini, **layanan** berarti kelompok pekerjaan yang disediakan aplikasi. Satu layanan dapat mencakup beberapa layar dan kebutuhan fungsional. Bagian ini juga mencakup keluaran yang diteruskan ke modul lain.

**Istilah.** BOM (*Bill of Materials*) berarti daftar kebutuhan bahan untuk suatu produk. PO (*Purchase Order*) adalah pesanan pembelian bahan ke supplier. DP adalah uang muka pelanggan. Restock adalah produksi pengisian kembali stok produk standar. Opname merupakan pemeriksaan jumlah fisik terhadap saldo sistem.

| Layanan | Masukan utama | Proses dan keluaran |
|---|---|---|
| Akses dan dashboard | Kredensial, peran, status akun | Sesi pengguna, menu sesuai izin, indikator dan pekerjaan yang perlu diperhatikan |
| Data master dan katalog | Pelanggan, supplier, bahan, produk, harga, dan BOM | Referensi yang dapat dipakai ulang saat mencatat transaksi. Katalog menampilkan produk standar dan ketersediaan |
| Penjualan Ready Stock | Pelanggan, produk, kuantitas, alamat, metode penyerahan, pembayaran | Pesanan, harga dan alamat tersalin, pengesahan, reservasi, dan antrean pemenuhan |
| Penjualan Custom | Spesifikasi, kuantitas, harga, tenggat, kesepakatan, desain, DP | Penawaran, kesepakatan berversi, pengesahan, dan kebutuhan produksi |
| Pembayaran dan penyesuaian pesanan | Nominal, metode, referensi, bukti opsional, keputusan verifikasi atau revisi | Riwayat penerimaan atau refund, tagihan tersisa, versi baru atau pembatalan |
| Perencanaan dan pelaksanaan produksi | Kebutuhan, operator, target, bahan, jadwal, dan tahapan | SPK, kebutuhan bahan, progres, pengajuan inspeksi, dan pemakaian aktual |
| Pemeriksaan mutu dan rework | Hasil tahap, standar mutu, jumlah lolos/gagal, sebab cacat | Hasil pemeriksaan, rework terkait pengajuan asal, keputusan rusak, dan jumlah final yang dapat diterima |
| Pengadaan dan penerimaan supplier | Supplier, item, jumlah, harga beli, tanggal target dan hasil pemeriksaan datang | PO, persetujuan pengecualian bila perlu, penerimaan parsial, retur, dan sisa kewajiban supplier |
| Persediaan dan Restock | Mutasi fisik, reservasi, level minimum/target, jumlah dalam rencana dan permintaan menunggu | Kartu stok, stok tersedia, saran Restock, dan koreksi hasil opname |
| Pemenuhan dan retur pelanggan | Pesanan sah, status pembayaran, alokasi, penerima, kuantitas dan kondisi barang | Pengeluaran, penyerahan bertahap, surat jalan, status selesai, atau penerimaan retur yang layak |
| Pelaporan dan penelusuran | Modul, tanggal awal/akhir, nomor dokumen, atau kata kunci | Ringkasan, tabel, ekspor CSV, halaman cetak, referensi dokumen, dan riwayat aktivitas sesuai peran |

## 4. Kebutuhan fungsional

Setiap kebutuhan diberi kode untuk memudahkan perujukan pada diagram, pembahasan, dan pengujian. Kolom hasil atau aturan menjelaskan kondisi minimum agar kebutuhan dianggap terpenuhi.

### 4.1 Akses, data master, dan fitur bersama

| ID | Kebutuhan | Hasil atau aturan penerimaan |
|---|---|---|
| KF-A01 | Login dan logout | Akun aktif dapat masuk dengan email dan kata sandi. Sesi dibentuk ulang saat login dan diakhiri saat logout. Percobaan login yang gagal dibatasi. |
| KF-A02 | Akses sesuai peran dan dokumen | Sistem menolak halaman atau tindakan ketika peran atau penugasan tidak sesuai, termasuk pada URL dan unduhan langsung. |
| KF-A03 | Dashboard dan pencarian | Setiap peran melihat ringkasan terkait tugasnya. Hasil pencarian dokumen, barang, atau katalog mengikuti izin akun. |
| KF-A04 | Kelola akun dan kebijakan | Pimpinan dapat menambah atau mengubah pengguna, peran dan status akun, identitas perusahaan, harga Custom, batas negosiasi, minimum DP, serta ambang pengecualian PO. |
| KF-A05 | Kelola katalog produk standar | Pimpinan dapat membuat atau mengubah data dan harga resmi produk. Katalog membaca stok tersedia dari persediaan. |
| KF-A06 | Kelola data pelanggan | Admin Penjualan dapat mencari, menambah, dan mengubah master pelanggan. Pesanan baru merujuk data pelanggan yang dipilih. |
| KF-A07 | Kelola data bahan dan supplier | Kepala Gudang dapat mencari, menambah, dan mengubah master supplier serta bahan, termasuk satuan, minimum, target, dan lokasi simpan yang terkait. |
| KF-A08 | Cetak dan unduh dokumen | Sistem membuka penawaran, nota, SPK, PO, surat jalan, dan lampiran sesuai izin dokumen. Bentuk cetak dapat disimpan sebagai PDF melalui browser. |
| KF-A09 | Laporan berperiode | Peran yang berwenang dapat memilih periode, membaca angka ringkasan dan rincian, mengunduh CSV, atau membuka cetak dengan basis data yang sama. |
| KF-A10 | Riwayat dan pencarian referensi | Tindakan utama dapat ditelusuri melalui pengguna, waktu, dan nomor dokumen. Referensi dari kartu stok membuka dokumen sumber yang diizinkan. |

### 4.2 Penjualan

| ID | Kebutuhan | Hasil atau aturan penerimaan |
|---|---|---|
| KF-S01 | Buat Ready Stock | Dapat memuat beberapa produk standar, kuantitas, metode ambil/kirim, alamat, dan target. Harga resmi, nama item, serta alamat tersimpan pada transaksi. |
| KF-S02 | Buat Custom | Simpan satu item pesanan berdasarkan bahan, ukuran, cetak, pegangan, finishing, gramatur, kuantitas, harga dan tenggat. Harga harus dalam batas kebijakan. |
| KF-S03 | Kelola daftar dan detail | Pesanan dapat dicari dan disaring. Detail menampilkan status, uang diterima, tagihan, penyerahan, dan progres SPK sesuai akses. |
| KF-S04 | Catat kesepakatan | Simpan versi, kanal, pihak, waktu, bukti, desain final, spesifikasi, serta salinan harga dan kondisi transaksi. |
| KF-S05 | Catat penerimaan dan refund | Catat nominal positif, tunai/transfer, referensi, catatan dan bukti jika ada. Refund dibatasi penerimaan neto dan berdiri sebagai transaksi tersendiri. |
| KF-S06 | Verifikasi atau tolak pembayaran | Verifikator dan waktu keputusan tercatat. Hanya penerimaan terverifikasi dikurangi refund terverifikasi yang dihitung sebagai uang neto. |
| KF-S07 | Sahkan Ready Stock | Wajib lunas dan stok tersedia mencukupi pada setiap baris. Alokasi bertambah saat sah dan stok fisik berubah pada pengeluaran. |
| KF-S08 | Sahkan Custom | Wajib ada kesepakatan versi aktif dan DP mencapai batas transaksi. Satu kebutuhan produksi dibuat untuk tiap detail aktif yang disahkan. |
| KF-S09 | Tangani kekurangan stok | Admin dapat mengubah jumlah draf atau mencatat pilihan menunggu Restock. Pembayaran tetap tercatat dan dapat menjadi dasar refund bila diperlukan. |
| KF-S10 | Revisi Custom sebelum sah | Spesifikasi, kuantitas, harga dan tenggat dapat direvisi. Versi bertambah dan kesepakatan untuk versi baru harus dicatat. |
| KF-S11 | Ajukan revisi Custom berjalan | Pengajuan sebelum ada penyerahan menahan pekerjaan baru dan pengeluaran. Kepala Produksi memutuskan setelah menilai dampak. Persetujuan mensyaratkan SPK lama tuntas, lalu membuat versi dan detail baru untuk disepakati ulang. Penolakan mengembalikan pesanan ke status sah. |
| KF-S12 | Batalkan pesanan yang memenuhi syarat | Pembatalan tersedia sebelum penyerahan dan setelah SPK terkait ditutup, jika ada. Reservasi dilepas. Pengembalian dana dicatat dan diverifikasi melalui refund. |
| KF-S13 | Bentuk dokumen penjualan | Penawaran dan nota memakai pesanan serta pembayaran yang sama. Detail penjualan menunjukkan sisa yang belum diserahkan. |

### 4.3 Produksi dan pemeriksaan mutu

| ID | Kebutuhan | Hasil atau aturan penerimaan |
|---|---|---|
| KF-P01 | Lihat kebutuhan produksi | Daftar memuat kebutuhan Custom sah dan Restock yang masih memiliki sisa target untuk direncanakan. |
| KF-P02 | Kelola standar BOM | Kepala Produksi dapat menentukan kebutuhan bahan per produk standar. SPK menyimpan rencana aktualnya sendiri. |
| KF-P03 | Terbitkan SPK | Tetapkan sumber kebutuhan, target tidak melebihi sisa, operator aktif, jadwal, prioritas, standar mutu, bahan, dan minimal satu tahap. Tahap terakhir ditandai final. |
| KF-P04 | Mulai tahap dan catat hambatan | Operator SPK tersebut dapat bekerja setelah kebutuhan bahan awal terpenuhi. Tahap lanjutan harus mempunyai hasil lolos dari tahap sebelumnya. |
| KF-P05 | Ajukan hasil tahap | Kuantitas pengajuan dibatasi kapasitas dari target atau hasil yang lolos tahap sebelumnya. Pengajuan masuk antrean QC. |
| KF-P06 | Periksa dan catat hasil QC | Staf QC dapat memeriksa sebagian, mengisi lolos dan gagal, serta mencatat cacat, sebab, pemeriksa dan waktu. Total yang diperiksa dibatasi sisa pengajuan. |
| KF-P07 | Ajukan dan periksa rework | Pengajuan ulang merujuk pengajuan asal dan dibatasi unit gagal yang tersedia untuk diperbaiki. Pemeriksaan ulang dicatat dalam riwayat. |
| KF-P08 | Usulkan dan putuskan rusak permanen | Staf QC mengusulkan dengan alasan, Kepala Produksi menyetujui atau menolak. Unit yang ditetapkan rusak dikeluarkan dari jumlah yang dapat dirework. |
| KF-P09 | Rekonsiliasi bahan aktual | Operator mengisi konsumsi dan waste. Jumlah konsumsi, waste, dan pengembalian tidak boleh melampaui bahan yang dikeluarkan. |
| KF-P10 | Tutup SPK | QC dan rework harus tuntas, hasil layak final telah diterima Gudang, dan bahan sudah direkonsiliasi. Sisa target tetap terbuka untuk perencanaan jika hasil kurang. |

### 4.4 Gudang dan pengadaan

| ID | Kebutuhan | Hasil atau aturan penerimaan |
|---|---|---|
| KF-G01 | Pantau stok dan kartu stok | Tampilkan fisik, alokasi, tersedia, minimum, dan histori masuk/keluar menurut item dan referensi. |
| KF-G02 | Buat kebutuhan Restock | Kepala Gudang memilih produk standar dan jumlah kebutuhan tanpa pelanggan. Sistem menampilkan saran berdasarkan target, permintaan menunggu, stok tersedia, dan rencana Restock terbuka. |
| KF-G03 | Buat PO | Kepala Gudang memilih supplier, bahan, kuantitas, harga, jadwal dan alasan. SPK dapat menjadi dokumen asal. |
| KF-G04 | Setujui PO pengecualian | PO di atas ambang nominal aktif menunggu keputusan Pimpinan. PO diterbitkan setelah pengecualian disetujui. |
| KF-G05 | Terima bahan supplier bertahap | Gudang memasukkan jumlah lolos dan ditolak terhadap detail PO. Jumlah lolos menambah stok serta mengurangi sisa kewajiban. |
| KF-G06 | Retur supplier dan terima pengganti | Retur dibatasi jumlah ditolak yang belum dikembalikan. Barang pengganti diperiksa melalui transaksi penerimaan baru. |
| KF-G07 | Tutup sisa kewajiban PO | Kepala Gudang dapat menutup sisa PO secara eksplisit dengan alasan yang tercatat. |
| KF-G08 | Serahkan bahan ke SPK | Penyerahan dapat sebagian atau penuh dengan batas sisa kebutuhan dan stok tersedia. Mutasi mengacu pada SPK. |
| KF-G09 | Terima kembali sisa bahan | Catat kuantitas layak yang dikembalikan dari SPK. Nilai dibatasi bahan yang masih belum direkonsiliasi. |
| KF-G10 | Terima hasil produksi | Jumlah dibatasi hasil lolos final yang belum diterima. Hasil Custom masuk stok dan alokasi pesanan asal. Hasil Restock masuk stok produk standar. |
| KF-G11 | Keluarkan dan serahkan barang | Hanya pesanan sah dan lunas yang dapat dikeluarkan. Jumlah dibatasi alokasi dan sisa pesanan. Penerima, referensi, dan surat jalan tercatat. |
| KF-G12 | Retur pelanggan | Kuantitas retur dibatasi pengeluaran asal dikurangi retur sebelumnya. Hanya kuantitas yang dinyatakan layak yang masuk persediaan. |
| KF-G13 | Catat saldo awal dan opname | Koreksi menggunakan hasil hitung fisik dan alasan. Sistem memeriksa saldo acuan dan menolak hasil di bawah alokasi aktif. |

## 5. Alur sistem dan skenario alternatif

### 5.1 Hubungan antarmodul

| Dari | Ke | Informasi yang diteruskan |
|---|---|---|
| Penjualan | Produksi | Kebutuhan dari Custom sah, versi desain, kuantitas, dan tenggat |
| Penjualan | Gudang | Pesanan siap dipenuhi, batas alokasi, status kelayakan penyerahan, nama penerima, dan alamat |
| Produksi | Gudang | Kebutuhan bahan, pengembalian sisa, dan jumlah hasil lolos final |
| Gudang | Produksi | Permintaan Restock, realisasi bahan keluar/kembali, dan hasil jadi yang diterima |
| Gudang | Penjualan | Ketersediaan, alokasi, realisasi penyerahan, dan retur |
| Produksi | Penjualan | Nomor SPK, progres, hasil, dan kekurangan melalui pesanan terkait |
| Ketiga modul | Pimpinan | Ringkasan, laporan berperiode, dan dokumen pendukung sesuai izin |

### 5.2 Penjualan Ready Stock

1. Admin Penjualan memilih pelanggan dan produk standar, mengisi jumlah, alamat serta cara penyerahan, lalu menyimpan draf.
2. Admin mencatat penerimaan uang dan melakukan verifikasi. Sistem menjumlahkan pembayaran bersih terverifikasi.
3. Admin mengesahkan pesanan. Sistem memeriksa kelunasan dan stok tersedia, lalu membentuk reservasi untuk seluruh baris yang sah.
4. Gudang membuka pekerjaan pemenuhan, memeriksa status lunas, dan mencatat jumlah yang diserahkan serta penerimanya. Penyerahan dapat dilakukan beberapa kali sampai seluruh jumlah terpenuhi.
5. Sistem mengurangi stok fisik dan alokasi berdasarkan barang yang keluar, membuat surat jalan, dan menandai pesanan selesai setelah semua baris diserahkan.

**Alur alternatif.** Jika stok kurang, pesanan tetap draf dan uang yang telah diterima tetap tercatat. Admin dapat mengubah jumlah, memilih menunggu Restock, atau membatalkan pesanan dan memproses refund. Jika barang sudah keluar, koreksinya melalui retur yang merujuk pengeluaran asal.

### 5.3 Penjualan Custom

1. Admin mencatat spesifikasi, harga, jumlah, serta target. Data tersebut menjadi dasar penawaran.
2. Admin mencatat bukti kesepakatan dan memakai desain final versi aktif. DP dicatat dan diverifikasi.
3. Setelah bukti lengkap dan minimum DP tercapai, Admin mengesahkan pesanan. Sistem membentuk kebutuhan produksi yang dirujuk saat menerbitkan SPK.
4. Kepala Produksi menerbitkan SPK. Gudang menyerahkan bahan, Operator mengerjakan tahapan, dan Staf QC memeriksa hasil tahap serta rework.
5. Gudang menerima hasil lolos final dan mengalokasikannya kepada pesanan asal. Admin mencatat dan memverifikasi pelunasan bila masih ada tagihan.
6. Gudang menyerahkan barang sesuai alokasi dan sisa pesanan. Sistem mencatat surat jalan dan memperbarui status pemenuhan.

**Alur alternatif.** Draf yang direvisi memerlukan bukti kesepakatan baru. Custom yang sudah sah dan belum diserahkan dapat masuk peninjauan revisi. Kepala Produksi menilai pekerjaan lama. Jika diterima, SPK terdampak harus ditutup dan pesanan kembali draf versi baru. Jika ditolak, alur versi yang sah dapat dilanjutkan. Riwayat pembayaran pesanan tetap dapat ditelusuri.

### 5.4 Produksi, QC, dan penyelesaian SPK

1. Kepala Produksi memilih kebutuhan Custom atau Restock, lalu menentukan target, operator, bahan, jadwal, dan tahap. Tahap standar dapat meliputi potong dan persiapan, cetak, lipat dan rekat, pasang tali, serta QC final.
2. Gudang menyerahkan bahan sampai kebutuhan awal terpenuhi. Jika bahan kurang, proses dapat menunggu penerimaan supplier atau pemenuhan dari stok.
3. Operator membuka tahap, dapat mencatat hambatan, dan mengajukan hasil. Jumlah tahap berikutnya mengikuti hasil lolos yang tersedia dari tahap sebelumnya.
4. Staf QC mencatat jumlah lolos dan gagal. Hasil gagal dapat diperbaiki, kemudian diajukan ulang dengan referensi asal. Jika tidak dapat diperbaiki, Staf QC mengusulkan rusak permanen dan Kepala Produksi memutuskan.
5. Gudang menerima produk yang lolos final. Operator merekonsiliasi bahan terpakai dan waste, sedangkan Gudang mencatat sisa bahan layak yang kembali.
6. Kepala Produksi menutup SPK setelah hasil final diterima serta inspeksi, rework, dan bahan selesai direkonsiliasi. Bila hasil kurang dari kebutuhan, selisih tetap tersedia untuk direncanakan.

### 5.5 Pengadaan, Restock, dan opname

1. Kepala Gudang membuka persediaan atau kebutuhan SPK dan membuat PO ke supplier. Jika melebihi batas kebijakan yang aktif, PO masuk antrean persetujuan Pimpinan.
2. Untuk PO terbit, Gudang memeriksa bahan datang per detail. Kuantitas lolos masuk persediaan. Kuantitas ditolak dapat diretur dan masih menjadi kewajiban penggantian sampai dipenuhi atau ditutup dengan alasan.
3. Untuk produk standar, Kepala Gudang dapat membuat Restock dari kebutuhan stok. Kepala Produksi menggunakan kebutuhan itu untuk membuat SPK. Setelah proses produksi dan pemeriksaan selesai, hasil yang diterima masuk stok produk standar.
4. Pada opname, Kepala Gudang membandingkan hasil hitung dengan saldo acuan. Jika saldo sudah berubah sejak acuan dicatat atau hasil koreksi kurang dari alokasi aktif, sistem menolak koreksi tersebut. Selisih yang sah tercatat sebagai mutasi.

## 6. Aturan bisnis dan status utama

| Topik | Aturan yang diterapkan |
|---|---|
| Stok tersedia | Stok fisik dikurangi stok yang sudah dialokasikan. Stok fisik 200 dan alokasi 100 menghasilkan tersedia 100. |
| Saat stok berubah | Stok fisik bergerak ketika penerimaan, pengeluaran, pengembalian layak, atau koreksi dicatat. Pengesahan Ready Stock hanya mengalokasikan stok. |
| Pembayaran neto | Jumlah penerimaan terverifikasi dikurangi refund terverifikasi. Tagihan tersisa dibatasi minimal nol. |
| Pembayaran minimum | Ready Stock memakai 100 persen untuk pengesahan. Custom mengikuti persentase DP yang disalin pada transaksi. Pengeluaran jenis apa pun mensyaratkan lunas. |
| Harga dan alamat historis | Transaksi menyimpan harga dan alamat yang berlaku saat dibuat atau direvisi. Perubahan master dipakai oleh transaksi berikutnya. |
| Kapasitas SPK | Target baru dihitung dari kebutuhan dikurangi target SPK aktif dan hasil yang sudah diterima pada SPK tertutup. |
| Bahan SPK | Bahan keluar harus dapat dijelaskan sebagai konsumsi, waste, dan bahan layak yang kembali. |
| Perhitungan QC | Lolos dan gagal merupakan hasil inspeksi suatu pengajuan. Unit yang lolos setelah rework dihitung dalam hasil lolos tahap, sedangkan jumlah pengajuan dapat lebih besar karena ada pengajuan ulang. |
| Saran Restock | Target stok ditambah permintaan menunggu, dikurangi stok tersedia dan rencana Restock terbuka. Hasil positif dibulatkan ke atas, sedangkan hasil nol atau negatif menjadi saran nol. |
| Penyerahan | Jumlah yang keluar dibatasi sisa penyerahan dan alokasi per detail. Saat semua detail terpenuhi, pesanan menjadi selesai. |
| Unit dan nominal | Produk jadi memakai bilangan bulat dalam pcs. Bahan dapat memiliki pecahan sampai tiga desimal. Nominal disimpan dalam rupiah bulat. |

Konfigurasi bawaan memakai tarif Custom Rp4.000 per pcs, batas negosiasi 5 persen, dan minimum DP Custom 50 persen. Dengan konfigurasi itu, harga satuan Custom yang diterima berada pada rentang Rp3.800–Rp4.000. Ambang PO bernilai nol menonaktifkan persetujuan berdasarkan nominal. Nilai tersebut merupakan pengaturan awal aplikasi dan dapat diubah Pimpinan.

| Objek | Status yang disimpan | Label atau arti operasional |
|---|---|---|
| Pesanan | `draft`, `confirmed`, `revision`, `completed`, `cancelled` | Contoh label turunan adalah menunggu kesepakatan, menunggu stok, siap disahkan, dalam produksi, siap diserahkan, revisi ditinjau, selesai, dan dibatalkan. |
| Pembayaran | `pending`, `verified`, `rejected` | Status keputusan per transaksi. Jenisnya `receipt` untuk penerimaan dan `refund` untuk pengembalian dana. |
| SPK | `materials`, `ready`, `running`, `closed` | Menunggu bahan, siap dikerjakan, diproses, atau selesai. Antrean QC, rework, dan hasil siap serah muncul sebagai label sesuai progres. |
| QC | Kuantitas diajukan, diperiksa, lolos, gagal, dan rusak | Jumlah tersisa menentukan apakah pengajuan menunggu, diperiksa sebagian, atau telah tuntas. |
| PO | `approval`, `ordered`, `partial`, `completed`, `closed` | Menunggu pengecualian, dipesan, diterima sebagian, selesai, atau ditutup dengan alasan. |

## 7. Keluaran dokumen dan laporan

| Keluaran | Informasi pokok | Pengguna utama |
|---|---|---|
| Penawaran | Identitas transaksi, pelanggan, item/spesifikasi, kuantitas dan harga | Admin Penjualan, Pimpinan |
| Nota penjualan | Nomor pesanan, jumlah, harga, pembayaran dan saldo tagihan | Admin Penjualan, Pimpinan |
| SPK | Sumber kebutuhan, jadwal, produk, operator, bahan, tahapan dan standar mutu | Kepala Produksi, Operator yang ditugaskan, Pimpinan |
| PO | Supplier, bahan, kuantitas, harga beli, jadwal, dan total | Kepala Gudang, Pimpinan |
| Surat jalan | Pesanan sumber, daftar barang yang diserahkan, penerima, alamat, dan referensi | Gudang, Penjualan, Pimpinan |
| Kartu stok | Waktu, kuantitas masuk/keluar, jenis mutasi, referensi, saldo dan pencatat | Gudang, Pimpinan |
| Laporan penjualan | Nilai pesanan sah menurut tanggal pengesahan, penerimaan neto menurut tanggal verifikasi, serta sisa tagihan saat laporan dibuka | Admin Penjualan, Pimpinan |
| Laporan produksi | SPK menurut tanggal terbit, target, lolos QC final unik, jumlah diterima Gudang, dan temuan gagal berdasarkan tanggal pemeriksaan | Kepala Produksi, Pimpinan |
| Laporan gudang | Mutasi menurut tanggal konfirmasi fisik, item, jenis, kuantitas, saldo, dan referensi | Kepala Gudang, Pimpinan |

Angka periode dan saldo saat ini perlu dibaca sesuai kolomnya. Pada laporan Penjualan, nilai pesanan sah mencakup pesanan berstatus sah atau selesai dengan tanggal pengesahan dalam periode. Penerimaan periode memakai **tanggal verifikasi**, sedangkan sisa tagihan per pesanan menunjukkan posisi saat laporan dibuka. Pada laporan Produksi, hasil final dihitung sebagai unit lolos, sedangkan temuan gagal dihitung sebagai jumlah unit gagal pada pemeriksaan dalam periode, termasuk pemeriksaan ulang.

## 8. Rancangan data dan arsitektur

### 8.1 Penyimpanan data

| Kelompok | Entitas utama | Hubungan penting |
|---|---|---|
| Master dan akses | `users`, `settings`, `customers`, `suppliers`, `items`, `boms` | Item membedakan produk standar, bahan baku, dan item Custom. BOM menghubungkan produk standar dengan kebutuhan bahan per unit. |
| Penjualan | `orders`, `order_lines`, `agreements`, `order_revisions`, `payments` | Pelanggan dapat mempunyai beberapa pesanan. Pesanan mempunyai detail, pembayaran, kesepakatan berversi, dan riwayat revisi. |
| Produksi | `production_requests`, `work_orders`, `material_requirements`, `stages` | Kebutuhan Custom merujuk detail pesanan, Restock merujuk produk standar. Satu kebutuhan dapat dipecah menjadi beberapa SPK. |
| QC | `qc_submissions`, `qc_inspections` | Satu tahap memiliki pengajuan dan tiap pengajuan dapat diinspeksi beberapa kali. Rework merujuk pengajuan asal. |
| Persediaan | `reservations`, `stock_movements`, saldo pada `items` | Reservasi terkait detail pesanan. Setiap perubahan fisik tercatat sebagai mutasi per item. |
| Pengadaan | `purchase_orders`, `purchase_lines`, `purchase_receipts` | PO mengacu supplier dan dapat merujuk SPK. Detail PO dapat memiliki lebih dari satu penerimaan. |
| Penyerahan | `shipments`, `shipment_lines` | Satu pesanan dapat memiliki beberapa surat jalan. Retur pelanggan dibatasi oleh detail pengeluaran. |
| Audit dan pemrosesan ulang | `audit_events`, `operations` | Audit mengaitkan tindakan dengan pengguna dan waktu. Token operasi membedakan pengiriman formulir baru dari pengulangan permintaan yang sama. |

Relasi inti untuk ERD adalah **pelanggan → pesanan → detail pesanan → kebutuhan produksi → SPK → tahap → pengajuan QC → pemeriksaan**. Jalur pemenuhan adalah **pesanan → pengeluaran → detail pengeluaran**, dengan **detail pesanan → reservasi** sebagai batas alokasi. Jalur pengadaan adalah **supplier → PO → detail PO → penerimaan**. Relasi lengkap dan atribut aktual tersedia pada lampiran rancangan dan skema.

### 8.2 Diagram konteks dan aliran data

Diagram konteks menempatkan ISCP sebagai satu sistem. Delapan entitas luar dalam rancangan adalah Pelanggan, Supplier, Pimpinan, Kepala Produksi, Operator, Staf QC, Kepala Gudang, dan Petugas Gudang. Admin Penjualan merupakan pelaku internal pada proses Penjualan. Pada DFD Level 1, proses utama dibagi menjadi **1.0 Penjualan**, **2.0 Gudang dan Pengadaan**, dan **3.0 Produksi dan QC**. Pelaporan dibentuk dari data masing-masing proses.

Arus utama antarproses meliputi kebutuhan Custom dan hasil pemenuhan, permintaan bahan dan konfirmasi mutasinya, kebutuhan Restock, informasi lolos QC final, serta data kelayakan penyerahan. DFD Level 2 dan Level 3 pada lampiran rancangan menguraikan arus ini lebih lanjut hingga pencatatan kesepakatan, penerimaan supplier, dan pemeriksaan QC.

### 8.3 Arsitektur aplikasi

Browser menampilkan antarmuka Blade, CSS, dan JavaScript lokal. Laravel menangani rute, autentikasi, validasi, dan izin akses. Layanan `Sales`, `Production`, dan `Warehouse` menjalankan aturan domain. `Ledger` mencatat mutasi stok. `Reports` menyusun data laporan dari transaksi yang tersimpan. SQLite menyimpan data demo, dan lampiran privat disimpan pada server serta diunduh melalui rute yang memeriksa izin.

## 9. Kebutuhan nonfungsional dan kontrol

| ID | Aspek | Penerapan atau kriteria evaluasi |
|---|---|---|
| KNF-01 | Keamanan akses | Login untuk akun aktif, pembatasan percobaan gagal, sesi, CSRF pada formulir, dan pemeriksaan izin di server. |
| KNF-02 | Privasi lampiran | Lampiran mengikuti izin transaksi dan penugasan. Jenis serta ukuran unggahan diperiksa. |
| KNF-03 | Integritas transaksi | Perubahan saldo, reservasi, mutasi, dan status terkait disimpan secara atomik. Saldo fisik dan alokasi dijaga agar tetap sah. |
| KNF-04 | Ketahanan terhadap pengiriman ulang | Token transaksi membatasi duplikasi ketika permintaan yang sama dikirim ulang untuk tindakan dan pengguna yang sama. |
| KNF-05 | Ketertelusuran | Nomor unik, referensi silang, pengguna dan waktu memungkinkan pemeriksaan ulang alur setiap dokumen. |
| KNF-06 | Keterbacaan dan responsivitas | Antarmuka berbahasa Indonesia menggunakan navigasi sesuai peran serta ukuran teks yang disesuaikan untuk laptop dan ponsel. Sidebar desktop mengikuti halaman pada layar pendek tanpa scrollbar terpisah. |
| KNF-07 | Instalasi dan pemeliharaan | Aset aplikasi tersedia lokal. Skrip demo menyediakan database terpisah, dan pencadangan/pemulihan demo mencakup data serta lampiran. |
| KNF-08 | Pengukuran performa | Lingkungan demo memakai SQLite lokal. Uji alokasi serentak mendukung integritas skenario yang diuji. Target throughput dan kapasitas produksi belum ditetapkan. |

## 10. Pengujian, contoh hasil, dan batasan

Pengujian mencakup validasi aturan bisnis, pemeriksaan izin, dan simulasi alur dari awal hingga akhir. Tes fitur berjalan pada database khusus pengujian. Uji browser terdokumentasi menggunakan salinan data demo. Angka transaksi di bawah merupakan angka simulasi untuk membuktikan perilaku sistem.

Pada pemeriksaan 18 Desember 2026, `php artisan test --compact` menghasilkan **35 pengujian lulus dengan 357 pemeriksaan**. Skenario browser Ready Stock, Custom, dan Restock serta uji dua proses alokasi merupakan hasil historis yang tercatat pada lampiran pengujian.

| Skenario | Masukan atau kondisi | Hasil yang diharapkan dan diverifikasi |
|---|---|---|
| A. Ready Stock | 100 pcs × Rp2.500, stok awal 200 pcs | Pengesahan tanpa pembayaran ditolak. Setelah Rp250.000 terverifikasi, 100 pcs dialokasikan. Setelah diserahkan, 100 pcs tersisa dan pesanan selesai. |
| B. Custom dan QC | 500 pcs × Rp4.000, DP Rp1.000.000, kebutuhan 520 lembar bahan | PO 250 lembar menghasilkan 240 lolos dan 10 ditolak. Pada salah satu tahap, 480 lolos dan 20 dirework. Setelah pemeriksaan ulang, total lolos 500 pcs. Penyerahan sebelum pelunasan ditolak. |
| C. Restock | Stok 100 pcs, minimum 120, target 200 | Restock 100 pcs diproduksi tanpa pesanan pelanggan. Penerimaan final membuat stok standar kembali 200 pcs. |
| D. Pemisahan hak akses | Akses menu, URL, dokumen, dan unduhan lintas peran | Penjualan memperoleh progres dari pesanan, Operator hanya mengakses SPK sendiri, dan Petugas Gudang hanya melihat PO terbit dengan harga disembunyikan. |
| E. Perebutan stok | Dua proses mencoba mengalokasikan jumlah yang secara total melebihi saldo tersedia | Satu alokasi berhasil dan lainnya ditolak. Saldo tidak negatif dan alokasi tidak melebihi fisik. |

Pemeriksaan akhir skenario B mencatat bahan tersisa 35 lembar, dengan 520 lembar keluar, konsumsi 505 lembar, dan pengembalian 15 lembar. Sisa kewajiban supplier berada pada 10 lembar yang ditolak. Setelah pelunasan dan penyerahan, stok item Custom serta tagihan pelanggan mencapai nol. Angka ini dapat ditelusuri pada bukti pengujian dan kartu stok simulasi.

Ruang lingkup versi ini adalah pencatatan operasional internal. Pembayaran diverifikasi oleh Admin Penjualan berdasarkan informasi transaksi yang dicatat. Pertukaran penawaran, kesepakatan, dan PO dilakukan lewat petugas. Ekspor yang tersedia adalah CSV dan halaman cetak untuk disimpan sebagai PDF. Data ilustrasi katalog dan simulasi transaksi digunakan untuk demonstrasi. Uji beban produksi, koneksi antarperangkat fisik, serta validasi kesesuaian kebijakan dengan kegiatan perusahaan memerlukan evaluasi terpisah.

## 11. Kesimpulan

Aplikasi menghubungkan pesanan, SPK, hasil QC, PO, dan mutasi persediaan melalui dokumen yang saling merujuk. Ready Stock dapat dialokasikan setelah pembayaran memenuhi syarat, Custom menghasilkan kebutuhan produksi berdasarkan kesepakatan yang berlaku, dan Restock mengisi kembali persediaan produk standar. Setiap peran memperoleh data untuk tugasnya, dan dokumen transaksi dapat ditelusuri hingga hasil penyerahan, pembayaran, atau saldo persediaan yang terkait.

## Lampiran. Rujukan teknis dan bahan laporan

| Bahan | Berkas dalam proyek |
|---|---|
| Rancangan, daftar kebutuhan, diagram konteks, DFD Level 1–3 | `docs/RANCANGAN-SISTEM.md` |
| ERD atribut dan skema aktual | `docs/ERD-detail.mmd` dan `docs/schema-aktual.json` |
| Asumsi dan batas implementasi | `docs/AUDIT-DAN-ASUMSI.md` |
| Pengujian awal, hasil browser, saldo akhir, serta bukti duplikasi/alokasi | `docs/HASIL-UJI.md` |
| Persiapan demo, tujuh peran, LAN, skenario, backup dan restore | `docs/PANDUAN-DEMO.md` |
| Rute, izin dan aturan bisnis yang diperiksa untuk laporan ini | `routes/web.php`, `app/Support/Access.php`, `app/Providers/AppServiceProvider.php`, `app/Services/` |
| Pengujian fitur | `tests/Feature/OperationalFlowTest.php` |

Untuk lampiran tangkapan layar, pilih halaman katalog/pesanan, rincian SPK dan antrean QC, persediaan/PO, serta laporan Pimpinan. Beri keterangan aktor, langkah yang ditunjukkan, dan hasilnya. Gunakan data simulasi pada lampiran yang akan dibagikan.
