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

Laporan rinci dan keterbatasan yang belum selesai: [HASIL-PENGEMBANGAN-TIM.md](HASIL-PENGEMBANGAN-TIM.md).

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
