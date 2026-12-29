# Alur penyerahan barang

Penjualan mencatat metode penyerahan sesuai kesepakatan pelanggan. Untuk antar perusahaan dan ekspedisi, catat alamat dan ongkir. Pesanan Ready Stock disahkan setelah lunas. Custom mengikuti ketentuan DP dan kesepakatan desain, lalu dilunasi sebelum pengeluaran. Gudang memeriksa status pesanan, pembayaran, dan sisa alokasi.

| Metode | Tanda tangan surat jalan | Konfirmasi di aplikasi |
|---|---|---|
| Ambil sendiri | Petugas Gudang dan pelanggan atau perwakilan. Penerima menulis namanya di surat jalan. | Gudang langsung mencatat penyerahan dan dapat melampirkan bukti. Pesanan selesai ketika seluruh barang diserahkan dan lunas. |
| Antar perusahaan | Petugas Gudang dan kurir bertanda tangan saat barang keluar. Pelanggan mengisi nama, tanggal, dan tanda tangan saat barang sampai. Nama kurir pada sistem opsional dan kolom tanda tangan cetak diisi manual. | Kurir menyerahkan surat jalan kepada Admin Penjualan melalui WhatsApp atau langsung. Admin Penjualan mencatat penerima aktual, tanggal, dan mengunggah bukti pada setiap surat jalan. |
| Jasa ekspedisi | Petugas Gudang dan pihak ekspedisi. Nama ekspedisi serta nomor resi boleh dicatat jika tersedia. | Admin Penjualan mencatat penerima aktual, tanggal dan bukti dari pelanggan atau ekspedisi per surat jalan. |

Di **Gudang → Barang keluar**, isi jumlah dan penerima, lalu pilih **Cetak surat jalan**. Cetak memakai nomor yang akan disimpan dari formulir yang sama. Cetak ulang bila jumlah atau detail berubah. Setelah serah terima fisik, klik **Konfirmasi barang keluar**. Cetak tidak mengubah stok. Untuk antar perusahaan, lampiran awal dari Gudang opsional dan penyelesaian memakai bukti akhir dari Penjualan. Kurir tidak mempunyai akun. Tanda tangan diperiksa oleh petugas yang menangani dokumen fisik.

Untuk pesanan ambil sendiri yang sudah sah, lunas, dan memiliki barang teralokasi, Admin Penjualan memilih **Terbitkan otorisasi pengambilan** pada **Kesiapan pesanan**. Sistem mencatat nomor, tanggal terbit, identitas akun, dan nama penerbit pada riwayat pesanan. Admin Penjualan dan Gudang bisa mencetak ulang dengan nomor, tanggal terbit, serta nama penerbit yang sama. Kuantitas tersisa saat cetak mengikuti alokasi aktual.

Otorisasi merupakan izin pengambilan. Gudang tetap memeriksa pembayaran, status, dan alokasi di aplikasi. Jika versi pesanan atau ketentuan penyerahan direvisi, otorisasi lama tidak berlaku. Pesanan selesai yang terlanjur dibuat sebelum pencatatan ini tetap dapat dibuka sebagai arsip, dengan keterangan bahwa tanggal terbit dan penerbit tidak tercatat.

Stok berkurang saat Gudang mengonfirmasi barang keluar. Penerimaan pelanggan tidak membuat mutasi stok. Jika pengiriman bertahap, masing-masing surat jalan memiliki penerimaan sendiri. Pesanan selesai jika seluruh kuantitas sudah diserahkan dan diterima serta tagihan lunas. Retur dilakukan melalui **Penyerahan & retur** setelah penerimaan dicatat.

Surat jalan menggunakan A4. Saat mencetak dari browser, pilih skala bawaan dan nonaktifkan **Header dan footer** pada pengaturan cetak. Dokumen yang sudah tercatat juga dapat dirender lewat tautan dokumen dengan parameter `?pdf=1`.

> Catatan pembaruan 28–30 Desember 2026: Transaksi dan revisi baru menyediakan dua metode penyerahan aktif (**Ambil sendiri** dan **Antar perusahaan**), sedangkan **Jasa ekspedisi** dipertahankan hanya untuk arsip transaksi lama. Pengeluaran penjualan dibatasi khusus **Petugas Gudang** (`sales.ship`), dan untuk serah hasil produksi (`STH`) Produksi mengajukan permintaan jemput beserta bukti selesai (`output_handovers.bukti_serah_path`) sebelum Petugas Gudang mencatat penerimaan fisik.
