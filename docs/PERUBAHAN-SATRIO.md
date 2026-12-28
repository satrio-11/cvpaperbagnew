# Perubahan ISCP · Penjualan, Produksi, dan Gudang

Revisi 27–28 Desember 2026. Pengujian memakai data simulasi.

| Informasi | Nilai |
|---|---|
| Branch tujuan | satrio |
| SHA awal | 4cf15792182be21a27b99dca8aaea52a473b96c1 |
| Basis tim | origin/main pada 76e45e96c848b33fcab2adaaea44a1498de7a42b |
| Worktree dan lingkungan uji | artifacts/satrio-verified · PHP 8.3, Laravel 12, SQLite, Asia/Jakarta · http://127.0.0.1:8068 |
| Dampak skema | Kolom jadwal, persetujuan bahan, serta draf SPK bersifat aditif. Arsip pengambilan, desain, dan transfer lama dipertahankan. |

## Ringkasan perubahan

| ID | Kondisi sebelumnya | Perubahan aktual | Peran dan halaman | File terkait | Status uji |
|---|---|---|---|---|---|
| P01 | Nama pengambil dimasukkan ulang. | Pembeli dibaca dari snapshot. Gudang memilih Diwakilkan untuk mencatat pengambil aktual. Draf Custom tanpa kesepakatan atau pembayaran dapat diubah ke Ready Stock. | Penjualan, Gudang · Pesanan, Barang keluar | app/Services/Sales.php, app/Services/Warehouse.php, resources/views/sales/show.blade.php | Diperbaiki. Snapshot, konversi draf, pelunasan, pengambilan 20 + 30, dan dokumen lulus. |
| P02 | Spesifikasi Custom diisi dengan teks bebas. | Lima pilihan dapat dicari dari kombinasi BOM aktif. ID barang Gudang dan spesifikasi tersimpan sebagai snapshot. | Penjualan, Produksi · Pesanan, BOM, SPK | app/Support/CustomSpecification.php, resources/views/sales/custom-specification.blade.php | Diperbaiki. Varian valid, format ukuran dan GSM di luar master diuji. |
| P03 | Harga Custom di atas tarif acuan ditolak saat buat dan revisi. | Batas minimum dari diskon tetap berlaku. Total dihitung dalam rupiah bulat dengan validasi rentang. | Penjualan · Pesanan dan revisi | app/Support/OrderPricing.php, app/Services/Sales.php | Diperbaiki. Rp5.500 × 200 = Rp1.100.000. DP Rp550.000, ongkir Rp20.000, sisa Rp570.000. Rp10.000 diterima pada revisi. |
| J01 | Slot diajukan tersendiri. Revisi membatalkan jadwal meski kapasitas sama. | Custom dan Restock masuk antrean otomatis. Satu keputusan dipakai oleh kesepakatan, pengesahan, dan SPK parsial. | Penjualan, Kepala Produksi · Pesanan, Jadwal, SPK | app/Services/Scheduling.php, app/Models/ScheduleSlot.php | Diperbaiki. Dua sesi, klik ulang, bukti desain, dan dua SPK 80 + 120 lulus. |
| J02 | Penjualan berizin membuka jadwal global. | Menu dan URL jadwal ditutup untuk Penjualan. Detail pesanan menampilkan status dan estimasi pesanan terkait. | Penjualan · Detail pesanan | app/Support/Access.php, resources/views/sales/workflow-summary.blade.php | Diperbaiki. GET, pengajuan, dan aksi konfirmasi ditolak. Konfirmasi yang sah tetap terbaca lewat 48 jam. |
| J03 | Tanggal diisi manual dan persetujuan bahan belum tercatat terpisah. | Persiapan H+2, bahan B+3, target H+5. Mulai fisik mempertimbangkan bahan dan antrean. Persetujuan bahan tercatat saat SPK terbit. | Kepala Produksi, Penjualan · Jadwal, SPK, Detail pesanan | app/Support/ScheduleDates.php, app/Services/Production.php | Diperbaiki. Perhitungan lintas tahun dan usulan akibat persetujuan bahan terlambat lulus. |
| B01 | BOM yang tidak cocok menghasilkan tabel bahan kosong dan dasar penyesuaian sulit ditelusuri. | Rekomendasi memakai target sisa dan standar BOM atau komponen terpetakan. Tampilkan perbedaan acuan dan alasan koreksi. Draf bahan dapat disimpan. | Kepala Produksi · Terbitkan SPK | app/Support/MaterialRecommendation.php, resources/views/production/create.blade.php | Diperbaiki. Target 200 dan 5.000, cadangan, satuan bulat/desimal, acuan ganda, dan draf diuji. |
| B02 | Form, kartu stok, dan pengadaan memakai hitungan ketersediaan yang berbeda. | Fisik, komitmen, dan ketersediaan dihitung melalui satu layanan. Angka form dapat dimuat ulang. Pengeluaran mengecek kembali saldo. | Produksi, Gudang · SPK, Kartu stok, Barang keluar | app/Support/MaterialAvailability.php, app/Support/MaterialPurchasePlan.php | Diperbaiki. Fisik 250, terikat 50, bebas 200. Penerimaan 30 menghasilkan bebas 230. |
| G01 | Bukti transfer sulit ditemukan kembali setelah pengeluaran. | Gudang dan Operator membuka nomor yang sama. PDF A4 memuat sumber, kuantitas, petugas, dan riwayat penerimaan. | Gudang, Operator · Barang keluar, Penerimaan bahan | app/Services/MaterialHandover.php, resources/views/documents/operational.blade.php | Diperbaiki. Fisik 250 saat persiapan dan cetak, menjadi 50 saat keluar 200, tetap 50 setelah penerimaan 180 + 20. |
| Q01 | Tiga QC wajib menggunakan checkbox nonaktif. | Tahap wajib tampil sebagai daftar berurutan. Potong dan cetak opsional. Riwayat SPK lama tetap terbaca. | Produksi, QC · Tahap SPK | app/Models/Stage.php, resources/views/production/create.blade.php | Basis QC tim diverifikasi. Urutan, rework, dan penambahan stok saat penerimaan Gudang lulus. |
| U01 | Form jadwal besar dan tombol memenuhi kolom. | Konfirmasi langsung per baris. Opsi penyesuaian tanggal tersedia di Ubah rencana. | Kepala Produksi · Jadwal | resources/views/production/schedule.blade.php, public/assets/readable.css | Diperbaiki. Uji DOM dengan dua sesi pada 1366×768, 390×844, dan 320×844 dengan huruf 16, 18, dan 22 px. |

## Cara memeriksa alur

1. **Ready Stock.** Penjualan memilih pembeli dan barang, mencatat pelunasan, lalu mengesahkan alokasi. Gudang membaca nama pembeli dan mencatat pengambil yang mewakili jika diperlukan. Periksa dokumen dan sisa setelah penyerahan sebagian.
2. **Custom.** Penjualan memilih spesifikasi dan menyimpan draf. Kepala Produksi mengonfirmasi dari antrean. Penjualan membuka kembali pesanan, menyimpan bukti desain versi aktif, mencatat DP, dan mengesahkan. Kepala Produksi menerbitkan SPK untuk jumlah tersisa.
3. **Tanggal.** H adalah waktu konfirmasi jadwal. B adalah waktu penerbitan SPK. Pratinjau memakai B = H sebagai estimasi. H dan B pada 28 Desember menghasilkan persiapan 30 Desember, bahan siap dan mulai fisik 31 Desember, serta target 2 Januari. B pada 31 Desember menghasilkan bahan siap 3 Januari dan peringatan dengan usulan berikutnya. Tenggat pelanggan tetap tersimpan sesuai kesepakatan.
4. **Bahan.** Kebutuhan 200 × 1 tanpa cadangan tetap 200 lembar. Stok bebas 20 berarti kurang 180. Pada target 5.000, selisihnya 4.980.
5. **Serah terima.** Buka Barang keluar → Bahan produksi → Riwayat bukti serah terima, atau Detail SPK → Dokumen & penerimaan bahan. Cetak PDF sebelum dan setelah keluar. Operator menerima 180 lalu 20 dari dokumen yang sama. Tahap pertama terkunci sampai bahan awal lengkap diterima.
6. **QC.** Periksa setoran finishing pelipat, finishing penali, dan sebelum packing. Potong dan cetak memakai Catat hasil tahap. Gudang mencatat penerimaan fisik hasil yang lulus.

## Temuan teknis dan hasil aktual

- Validasi harga memakai tarif sebagai plafon Custom. Validasi minimum dan rentang perhitungan sekarang dipakai pada pembuatan serta revisi.
- Jadwal dan persetujuan sebelumnya membaca versi secara terpisah. Revisi membatalkan semua slot aktif. Pencarian jadwal terpusat memakai sumber dan versi yang sah. Masa 48 jam berlaku pada slot tentatif.
- Form SPK sebelumnya mengurangi reservasi serta seluruh komitmen SPK dari saldo. Form, kartu stok, dan pengadaan sekarang memakai layanan yang sama. Angka 20 pada laporan awal diperiksa dengan fixture terisolasi.
- **php artisan test --compact --do-not-cache-result** lulus dengan 96 tes dan 1.439 asersi.
- **php scripts/lint-views.php** serta **npm.cmd run check** lulus. **php scripts/concurrency-check.php** lulus untuk alokasi stok, pengadaan, penerbitan SPK, tabrakan slot, dan penerimaan.
- **php scripts/verify-integration-migration.php** lulus. Saldo historis 95 lembar dan jumlah transaksi sama setelah migrasi serta rollback. Pemeriksaan foreign key menghasilkan nol galat.
- Browser memeriksa DOM, fokus tombol, dua akun dan pengiriman formulir. Ukuran tombol konfirmasi 148×44, 163×44, dan 191×45 px pada tiga layar uji. Hasil dicatat dalam teks.
- Pengujian paralel di Windows sempat gagal saat server browser dan PHPUnit menulis cache Blade yang sama. Server fixture sekarang memakai direktori kompilasi Blade sendiri.

## Skema, pemulihan dan status Git

Perubahan mencatat waktu konfirmasi, tanggal persiapan, persetujuan bahan dan draf SPK. Migrasi QC dari basis tim mempertahankan nilai wajib pada tahap lama. Skema dan ERD dihasilkan dari SQLite terisolasi. Untuk instalasi dengan data nyata, simpan cadangan basis data dan lampiran sebelum menjalankan migrasi sesuai prosedur tim. Pemulihan sudah diuji pada salinan SQLite.

Riwayat satrio dan origin/main digabung setelah disetujui. Salinan sumber perubahan kerja sebelumnya tersedia di artifacts/satrio-local-snapshot-4cf1579. Salinan ZIP lokal mencakup perubahan yang belum di-commit, lampiran, dan data uji dari worktree percobaan yang sudah dihapus.

Dari worktree **artifacts/satrio-verified**, jalankan **powershell -NoProfile -ExecutionPolicy Bypass -File scripts/Start-AutomatedTests.ps1 -Port 8068**. Buka **http://127.0.0.1:8068**. Jalankan **node scripts/browser-satrio.mjs** dari terminal lain pada worktree yang sama.

Nama branch sekarang `penjualan-satrio`. [Pembagian branch tim](README.md#branch-tim).

## Hal yang masih perlu ditindaklanjuti

- Verifikasi MySQL dan perangkat fisik belum dijalankan.
- Saldo aktual 20 lembar dari laporan awal perlu dicocokkan dengan kartu stok instalasi pengguna. Angka dalam tabel hasil berasal dari fixture SQLite.
- Push ke GitHub menunggu izin.
