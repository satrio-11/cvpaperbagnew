# Bug dan perbaikan ISCP

| Area | Gejala awal | Penyebab | Perbaikan dan pemeriksaan |
|---|---|---|---|
| Penyerahan barang | Ambil sendiri masih menunggu konfirmasi Penjualan. Surat jalan hanya tersedia setelah barang keluar. | Ketiga metode memakai pola konfirmasi yang sama. | Gudang menuntaskan pengambilan langsung. Cetak surat jalan sebelum konfirmasi tidak mengubah stok. Pengiriman dicatat per surat jalan. |
| Fungsional · Penghitungan BOM | SPK memakai pecahan lembar untuk hasil standar, misalnya 32,4 lembar. | Semua bahan memakai pembulatan ke 0,001. | Rekomendasi untuk lembar, buah dan pcs membulatkan ke satuan utuh. Uji lama diperbarui agar mengharapkan 33 lembar. Ketelitian bahan timbang diuji terpisah. |
| Integrasi · Custom | Pesanan yang cocok masih memerlukan pemilihan BOM manual. | Produk acuan dan standar spesifikasi belum tersimpan. | Pencocokan memakai enam atribut dari kesepakatan. Acuan berbeda harus ditinjau. Kesamaan lebih dari satu BOM dan data kosong mengarah ke pilihan manual. |
| Integrasi · Persediaan | Stok di formulir SPK terlihat tersedia meski sudah diperlukan SPK lain. | Formulir membaca saldo fisik dikurangi alokasi formal saja. | Rencana mengurangi komitmen SPK aktif yang belum diserahkan. Pengadaan menghitung kebutuhan saat SPK terbit melalui tabel kebutuhan yang sama. |
| Fungsional · Penyimpanan Custom | Percobaan Chrome pertama menerima HTTP 500 setelah menambah pilihan acuan. | Impor kelas validasi `Rule` belum ada di controller Penjualan. | Impor ditambahkan. Uji POST Laravel dan alur Chrome yang sama lulus. |
| Regresi · Satuan manual | Pembatasan awal menolak realisasi rencana bahan yang memakai potongan lembar. | Ketentuan pembulatan rekomendasi ikut diberlakukan pada entri manual lembar. | Perhitungan rekomendasi tetap bulat. Entri manual potongan lembar menerima tiga desimal. Uji lama dengan kebutuhan pecahan tetap lulus. |
| Integritas lampiran | Mengirim ulang bukti kesepakatan dengan token sama dapat meninggalkan file baru tanpa transaksi terkait. | HTTP menyimpan upload sebelum layanan memeriksa token. | Upload yang tidak dipakai baris kesepakatan dibersihkan. Regresi mengirim ulang bukti dan desain serta memeriksa jumlah file dan izin pratinjau. |
| Skenario · Master | TC02 gagal menemukan produk standar di tabel master. | Skenario mengirim kode produk ke filter yang mencari nama. | Gunakan nama produk pada filter master. Pencarian kode tetap diuji pada katalog. |
| Skenario · Pembayaran Custom | TC12B ditolak saat mencatat pelunasan. | Skenario membentuk referensi dari nominal. DP dan pelunasan bernominal sama. | Setiap transaksi memakai urutan referensi tersendiri. Validasi referensi aplikasi tetap berlaku. |
| Skenario · Restock | TC12C ditolak ketika membuat permintaan Restock kedua. | TC09 sudah menerima hasil, tetapi SPK sebelumnya masih terbuka. | Skenario sekarang merekonsiliasi bahan dan menutup SPK setelah verifikasi saldo. |


## Perubahan dan temuan saat implementasi tim

| Area | Temuan | Tindakan / verifikasi |
|---|---|---|
| Kontrol fisik | Issue Gudang langsung dapat membuat SPK siap tanpa penerimaan Produksi. | SPK baru menunggu event penerimaan akun yang berwenang; parsial dan retry diuji. |
| Pickup | Barang keluar dapat menyelesaikan pesanan tanpa bukti pelanggan. | Menunggu bukti sampai diterima; BPB, bukti wajib dan pengurangan stok tunggal diuji. |
| Jadwal | Mulai/selesai hanya berupa tanggal pada SPK, belum antrean penawaran. | Slot pra-SPK, konfirmasi, snapshot dan validasi bentrok diimplementasikan. |
| Antarmuka foto | Gambar tinggi intrinsik dapat melebihi track grid sehingga foto tampak kosong/terpotong. | Grid minmax(0,1fr), batas tinggi gambar dan review screenshot diperbaiki; pemeriksaan foto terhadap bingkai lulus. |
| Infrastruktur | PHP CLI belum memuat GD dan belum memiliki trust bundle untuk unduhan. | Launcher memuat GD lokal bila DLL tersedia; unduhan memakai CA tepercaya tanpa mematikan HTTPS. |
| Kualitas sumber | 58 dari 109 URL gambar ternyata placeholder WooCommerce. | Ditandai image_kind=source_placeholder dan dilewati; 51 foto nyata sumber tersimpan lokal. |

Laporan rinci dan keterbatasan yang belum selesai: [HASIL-PENGEMBANGAN-TIM.md](../catatan/HASIL-PENGEMBANGAN-TIM.md).

## Perbaikan sesi 28 Desember 2026 (Login, Ready Stock, Custom & Pembayaran)

| Area | Temuan | Perbaikan dan pemeriksaan |
|---|---|---|
| Login · Akses Cepat Peran | Dropdown menampilkan `Pilih peran operasional` yang masih dapat dipilih, ukuran/gaya belum selaras kolom email/sandi, dan tidak memvalidasi peran aktif di DB. | Diubah menjadi `Pilih peran` (`selected disabled hidden`), disaring hanya peran aktif cocok di `AuthController::showLogin()`, ditambah penjaga Enter & whitelist JS, serta dirapikan memakai `<x-field>` (`47,5px`, radius `7px`, ikon panah SVG). Diuji PHPUnit + headless Chrome `1366×768` & `390×844`. |
| Penjualan · Metode penyerahan | Opsi `Jasa ekspedisi` masih tampil pada form pesanan baru. | Dihapus dari UI (`shipping-fields.blade.php`), JS, dan validasi server (`ShippingTerms::ACTIVE_METHODS`). Arsip ekspedisi lama tetap utuh. |
| Penjualan · Produk & jumlah | Lebar `100px` membuat `*` pada `Jumlah (pcs)` turun baris dan mendorong input lebih rendah dari select produk; tombol `×` tidak sejajar. | Grid 3 kolom responsif (desktop `minmax(0,1fr) minmax(136px,152px) 44px`, ponsel bertumpuk), label satu baris, tinggi seragam `44px`, dan `Pilih lewat foto` pada baris terpisah. |
| Penjualan · Kata terlarang Expo | Deskripsi contoh motif kemasan memuat kata `simulasi` pada HTML sehingga gagal `ExpoPresentationTest`. | Teks deskripsi diubah menjadi `acuan`; penanda `REFERENSI SIMULASI` tetap jelas berada di dalam gambar PNG sintetis. |
| Penjualan · Tombol aksi detail | `Catat pembayaran` lebih besar dibanding `Revisi pengiriman`, `Ubah jumlah / tunggu restock`, dan `Batalkan pesanan` (`btn-sm`). | Kelas `btn-sm` dilepas dan CSS `.next-action-buttons > .btn, .next-action-buttons > form > .btn` menyeragamkan tinggi `40px`, radius `8px`, padding, dan ukuran teks. |
| Penjualan · Dialog pembayaran | Muncul literal `&amp;`, input referensi manual tidak diperlukan, banyak tombol membingungkan, dan scrollbar horizontal muncul tipis pada dialog. | Dialog dirombak menjadi 1 kolom ringkas (`max-width: 560px`, `overflow-x: hidden`), bebas `&amp;`, referensi otomatis, bukti wajib + `Gunakan contoh bukti` dinamis, tombol tunggal `Batal` + `Catat pembayaran`, serta tolak overpayment & konfirmasi otomatis. |
| Gudang · Kewenangan Kepala Gudang | Kepala Gudang dapat membuka modal dan mengirim `POST` pengeluaran barang penjualan karena memakai `warehouse.execute` yang sama dengan Petugas Gudang. | Menambah izin khusus `sales.ship => ['clerk']` di `Access.php`, `routes/web.php`, `Warehouse.php`, `WarehouseController.php`, dan Blade. Kepala Gudang kini baca-saja untuk pengeluaran penjualan (`403` pada endpoint tulis). |
| Gudang & Dokumen · Modal barang keluar & logo | Modal barang keluar terlalu penuh (2 kolom, canvas tanda tangan, `Referensi serah terima`, `&amp;`), serta dokumen A4 masih memakai favicon SVG. | Modal disederhanakan menjadi 1 kolom (`Catat barang keluar`) dengan `Nama kurir` wajib saat `Diantar perusahaan`, unggah bukti + `Gunakan contoh bukti` PNG berlogo resmi (`SampleDeliveryProof.php`), serta logo resmi `public/assets/logo-perusahaan.png` diterapkan melalui `CompanyLogo::dataUri()` di seluruh dokumen cetak A4. |
| Penjualan · Detail pesanan & `$customTariff` | Saat `clerk` membuka detail pesanan Custom, Blade melempar `Undefined variable $customTariff`; selain itu masih terdapat tombol `Penawaran` terpisah, 2 tombol revisi, dan 8 tahap pelacakan untuk Ready Stock. | Memperbaiki pemanggilan `OrderPricing::tariff()` langsung, menyatukan tombol menjadi **Nota pesanan** & **Revisi pesanan**, menyederhanakan **Pelacakan pesanan** Ready Stock menjadi 5 tahap, dan menghapus dialog `dialog-revise-shipping` lama. |

## Perbaikan sesi 29–30 Desember 2026 (QC Resmi, Bukti Bertanda Tangan & Ringkasan 9 Peran)

| Area | Temuan | Perbaikan dan pemeriksaan |
|---|---|---|
| QC · Gate mode operasional pada `SampleQcProof` | `SampleQcProof::enabled()` sebelumnya membaca `config('app.expo_mode', true)` yang selalu mengembalikan `true`, sehingga endpoint contoh bukti berisiko aktif pada mode operasional. | Diselaraskan dengan `SamplePaymentProof::enabled()` (`app()->environment('local', 'testing') && (config('app.expo_quick_login') || config('app.demo_mode'))`) dan diperiksa di backend (`403` pada GET dan error validasi pada POST `use_sample_proof`). |
| QC · Pencampuran `@php(...)` sebaris dengan `@php ... @endphp` di `operational.blade.php` | Menambah blok `@php ... @endphp` pada `documents/operational.blade.php` menyebabkan `BladeCompiler` memakan directive `@if`/`@elseif` sebelumnya dan memunculkan `ParseError` saat render. | Konten dokumen QC dipisahkan ke partial bersih `documents/qc-body.blade.php` dan disertakan lewat `@include('documents.qc-body')`. |
| QC · Contoh bukti tidak terbatalkan saat input diubah | Mengubah angka diperiksa atau gagal setelah menekan `Gunakan contoh bukti` tidak membatalkan status contoh bukti lama. | `app.js` memantau perubahan input dan membatalkan contoh bukti lama (`use_sample_proof = 0`) dengan peringatan ulang, sementara backend memvalidasi `sample_snapshot` terhadap payload aktual sebelum menyimpan. |
| Ringkasan · Konsistensi kartu & key `unscheduled` Gudang | Ringkasan QC menampilkan angka unit pcs sebagai kartu antrean dan memunculkan SPK belum diajukan, sementara beberapa kartu peran lain memakai hitungan berbeda dengan daftar terfilter. | Diperbaiki pada `DashboardController` + `ProductionController` (`status=active`, `status=troubled`, `quality.index?history=1&filter=...`) dan `MaterialDeliveryService` key `unscheduled` diverifikasi lewat PHPUnit + browser headless 9 peran. |
| QC · Pemadatan form Periksa (`quality-form.blade.php`) | Form modal QC memiliki dropdown template instruksi perbaikan dan alasan rusak permanen terpisah yang duplikatif dengan pilihan cacat. | Form disederhanakan ke pilihan `Jenis cacat` dinamis per tahap/produk (+ `Lainnya.`), `Dugaan penyebab`, dan `Usulan rusak permanen` dengan hitung otomatis `lolos`, `rework`, dan tingkat kelulusan; `scrap_reason` diturunkan otomatis dari `defect` bila kosong. |
| Catatan regresi terbuka (30 Des 2026) | Tiga asersi tes lama tertinggal dari perubahan UI terbaru (`FinalPolishWorkflowTest:570` mengharapkan `Tenggat 2 hr lagi` saat badge ringkas menampilkan `Bahan hari ini`; `OperationalFlowTest:880` mencari teks cacat `Lem terlepas` di tabel ringkas Riwayat QC yang kini dipindahkan ke `/dokumen/qc/{id}`; `MaterialHandoverProofTest:174` mendeteksi `&amp;amp;` pada komponen Blade di `production/show.blade.php`). | Dicatat pada [HASIL-PENGUJIAN.md](HASIL-PENGUJIAN.md) sebagai tindak lanjut. **Selesai 2 Januari 2027**, ketiganya sudah lulus. |

## Perbaikan 2 Januari 2027 (persiapan Expo)

| Area | Gejala | Penyebab | Perbaikan dan pemeriksaan |
|---|---|---|---|
| Produksi · Status SPK | SPK dari pesanan yang sudah lunas dan selesai tertulis "Ditahan revisi pesanan". | Pemeriksaan penahanan hanya mengenali pesanan berstatus disahkan, sehingga pesanan selesai ikut dianggap ditahan. | `WorkOrder::isHeld` diperbaiki dan alur revisi dijadikan satu langkah. Diuji otomatis. |
| Penjualan · Revisi | Pesanan yang sudah lunas masih menampilkan tombol Revisi pesanan. | Aturan revisi tidak memeriksa pelunasan. | `Order::can_revise` menutup revisi setelah lunas, SPK terbit, atau barang keluar. Server menolak permintaan yang sama. |
| Penjualan · Detail pesanan | Halaman pesanan Ready Stock error 500 setelah direvisi. | Panel riwayat selalu membaca data usulan revisi Custom. | Panel menyesuaikan jenis revisinya. Tes ditambahkan di `ReadyStockFinalizationTest`. |
| Produksi · Terbitkan SPK | Tombol Terbitkan SPK tidak memberi respons bila bahan belum diisi. | Formulir dihentikan tanpa pesan. | Muncul pesan untuk menambahkan bahan terlebih dahulu. |
| Produksi · Permintaan jemput | Permintaan jemput terlihat gagal. | Catatan pendek ditolak karena minimal lima huruf. Setelah berhasil, pengguna dibawa ke halaman cetak, bukan kembali ke SPK. | Catatan menjadi opsional dan pengguna kembali ke SPK dengan pesan berhasil. |
| Produksi · Sisa bahan | Pengembalian terisi 0 atau seluruh bahan, bukan sisa sebenarnya. | Nilai awal diambil dari jumlah yang diterima Produksi. | Nilai awal dihitung dari kebutuhan pesanan tanpa cadangan. Diuji otomatis. |
| Gudang · Retur pelanggan | Pesanan yang sudah terkirim muncul di riwayat retur. | Daftar retur ikut memuat pesanan yang bisa diretur. | Daftar itu dihapus. Pesanan terkirim hanya tampil di Barang keluar. |
| Gudang · Barang masuk | Barang yang sudah dijemput Gudang tidak punya riwayat dan tidak ada keterangan langkah berikutnya. | Halaman hanya memuat yang masih menunggu. | Ditambah tab Riwayat dan keterangan siapa yang harus bertindak. |
| Gudang · Jadwal kirim | SPK yang sudah dijadwalkan masih tampil di daftar kebutuhan. | Daftar tidak mengurangi jumlah yang sudah terjadwal. | SPK yang bahannya sudah terjadwal penuh hanya tampil di Terjadwal & dikirim. |
| Tampilan ponsel | Produk dan tanggal di daftar SPK dan jadwal bertumpuk. | Tabel laptop dipaksa muat di layar kecil. | Daftar tampil sebagai kartu pada ponsel. |
| Pengujian | Sepuluh tes gagal di `main`. | Delapan bergantung pada hari libur, dua mencari teks yang sudah dipindahkan. | Jam pengujian dikunci dan pemeriksaan teks diarahkan ke halaman yang benar. Kini 185 tes lulus. |
