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
