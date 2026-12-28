# Revisi ISCP branch satrio

Dasar kerja adalah `origin/main` pada `5561ea2ac8da9c35446144ba9cf3c025ce43d88f`. Pemeriksaan remote juga menemukan `origin/affa` pada `acada38` saat audit. Dari titik percabangan, branch Affa berisi tiga commit dokumentasi, snapshot katalog, dan skrip ekspor. Belum ada perbandingan waktu atau hasil uji aplikasi pada branch Affa.

## Pengambilan dan pengiriman

| Alur | Kondisi awal | Perubahan satrio | Pemeriksaan |
|---|---|---|---|
| Pengambilan di Gudang | Setelah barang dicatat keluar, pesanan bisa selesai hanya dengan nama pengambil. | Penjualan menerbitkan Bukti Pengambilan setelah pesanan sah, lunas, dan sisa barang teralokasi. Gudang mencari nomor, mencocokkan nama pengambil dan mencatat jumlah fisik. Setiap penyerahan memiliki tanda terima. | Regresi Laravel menguji penerbitan ulang dengan nomor sama, penolakan pengambil salah, ambil 60 lalu 40 pcs, saldo, lampiran privat, dan penyelesaian setelah dua bukti tersimpan. |
| Surat jalan | Rute cetak sudah tersedia di detail. Daftar retur hanya menampilkan nomor sebagai teks. | Detail transaksi dan riwayat Gudang membuka dokumen di halaman yang sama. Cetak A4 tersedia dari dokumen. Hak akses diikat ke pesanan sumber. | Regresi Laravel menguji tautan dari riwayat Gudang, rincian cetak, dan pembatasan akses. Penyebab kegagalan membuka surat jalan pada demo dosen belum terkonfirmasi. |
| Penerimaan pelanggan | Bukti opsional dan resi dapat menjadi dasar konfirmasi. | Pengiriman baru membutuhkan berkas tanda terima atau referensi bukti penerimaan yang dapat ditelusuri. Referensi yang sama dengan nomor resi ditolak. | Regresi Laravel menguji kiriman parsial, bukti kosong, resi tanpa bukti, lampiran privat, dan pelunasan setelah refund. |
| Katalog sumber | Harga web dan kode snapshot belum memiliki jalur pratinjau di aplikasi. | Perintah `catalog:preview` memeriksa URL unik, kategori, harga kosong, duplikat, dan nama produk yang sama di master. | CSV sumber memuat 109 entri. Hasilnya 84 kandidat, 4 baris cek duplikat, 1 tanpa harga, dan 20 di luar fokus. |

## Data dan urutan demo

1. Login sebagai Admin Penjualan, buat Ready Stock untuk ambil sendiri, catat dana diterima, lalu sahkan. Buka bagian Penyerahan dan terbitkan Bukti Pengambilan. Cetak dua kali untuk memperlihatkan nomor yang sama.
2. Login sebagai Gudang, buka Barang Keluar, cari nomor Bukti Pengambilan, lalu catat barang yang benar-benar keluar. Cetak tanda terima, minta pengambil menandatangani, dan unggah foto atau PDF.
3. Buka pesanan kembali untuk melihat sisa hak ambil, dokumen per penyerahan, dan status bukti. Pada kiriman antar atau ekspedisi, konfirmasi penerimaan dari akun Penjualan untuk setiap surat jalan.

Dua migrasi aditif menyimpan izin ambil serta referensi bukti. Nilai awal untuk pengiriman lama menjaga aturan penerimaan sebelumnya. Pengambilan lama tanpa lampiran ditandai sebagai riwayat tanpa tanda terima tersimpan. Migrasi dan seeder selama pengembangan menggunakan SQLite uji. Aplikasi kerja tim tetap berada di checkout `main`.

Jalankan `php artisan catalog:preview "C:\lokasi\Katalog-ISCP-Taskainmurah.csv" --json` dari worktree uji untuk meninjau rincian katalog, kategori, sumber, dan konflik nama. Perintah ini hanya membaca data master.

## Pengujian aktual

- Laravel lulus 60 tes dan 1.083 asersi pada SQLite di memori, termasuk pengambilan parsial dengan bukti dan penolakan izin ambil yang dibatalkan.
- Struktur Katalon terbaca dengan 16 kasus, 14 suite, satu koleksi, dua profil, dan delapan objek. Skrip kasus terdampak telah diperbarui. Eksekusi GUI versi cabang ini belum dilakukan.
- Kompilasi 64 view Blade, PHP lint pada layanan, dan pemeriksaan sintaks aset JavaScript lulus.
- Chrome lokal menjalankan empat skenario E2E dan 14 pemeriksaan integritas saldo. Uji ekspedisi juga lulus dengan dua surat jalan serta pemeriksaan formulir pada 1366 px dan 390 px. Launcher uji memakai penyimpanan sesi database pada SQLite fixture. Pengujian awal dengan sesi array berhenti di login HTTP 419.
- Rollback dan penerapan ulang kedua migrasi lulus pada salinan SQLite. Jumlah pesanan, produk, mutasi, pembayaran, dan pengiriman serta saldo fisik dan alokasi tetap sama. Pemeriksaan foreign key lulus.
- Belum ada hasil uji aplikasi pada HP fisik.

## Pekerjaan lanjutan dan keputusan tim

- Serah terima bahan, hasil QC, dan sisa bahan antar dua pihak, termasuk penyelesaian selisih dan dokumen per transaksi.
- Pratinjau dan persetujuan desain tertulis per versi serta pemisahan desain kerja dari dokumen bertanda tangan.
- Jadwal bersama dan pencatatan progres. Konfirmasikan hari kerja, kapasitas operator atau lini, cara penjadwalan ulang, dan tenggat kesiapan bahan.
- Impor katalog dalam tahap peninjauan sebelum membuat saldo, harga resmi, atau produk aktif. Konfirmasikan SKU, varian, foto berizin, dan prosedur opname.
- Konfirmasikan pihak penandatangan yang sah, format tanda terima, aturan QC per produk, dan penggunaan tanda terima digital bila dibutuhkan.
- Bandingkan kedua branch dengan fixture yang sama dan catat waktu penyelesaian tugas serta hasil pada perangkat fisik.
