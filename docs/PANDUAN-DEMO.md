# Menjalankan ISCP Paperbag Abadi

Koreksi proses terbaru: gunakan [QC pada tiga titik pemeriksaan](QC-TIGA-TITIK.md) untuk SPK baru. Contoh SPK lama di bawah tetap mengikuti rencana ketika diterbitkan.

Gunakan [panduan pengujian manual](PANDUAN-JALANKAN-TESTING.md) untuk mencatat hasil lintas bagian. Perubahan katalog, jadwal, dan serah terima tercatat di [hasil pengembangan tim](riwayat/HASIL-PENGEMBANGAN-TIM.md).

## Kebutuhan server

PHP 8.3+ (SQLite, PDO, Fileinfo, Mbstring, GD), Composer, browser modern. Node hanya diperlukan untuk skrip pengujian browser, bukan menjalankan aplikasi. Aset CSS/JS sudah lokal dan siap pakai.

```powershell
composer install
Copy-Item .env.example .env # hanya bila .env belum ada
php artisan key:generate   # hanya saat pemasangan awal
php artisan demo:setup
```

Di proyek yang sudah disiapkan, jalankan launcher berikut. Jika ekstensi GD tersedia sebagai DLL, launcher menyiapkan konfigurasi tambahan di `.tools/php-ini` untuk prosesnya.

```powershell
powershell -ExecutionPolicy Bypass -File .\Start-Demo.ps1
```

Buka `http://localhost:8000`. Skrip mengaktifkan **database/demo.sqlite**, menjalankan migrasi penambahan, lalu mengisi demo hanya jika belum pernah diisi. Menjalankan ulang tidak mereset transaksi pengguna. Tidak ada `migrate:fresh`, truncate, atau reset database aktif.

Alternatif tanpa skrip: atur `.env` dengan `APP_ENV=local`, `DEMO_MODE=true`, `DB_CONNECTION=sqlite`, `DB_DATABASE=database/demo.sqlite`; jalankan `php artisan config:clear`, `php artisan demo:setup`, lalu `php artisan serve --host=0.0.0.0 --port=8000 --no-reload`.

## Akun demo lokal

Kata sandi semua akun: **`PaperbagDemo!2026`**. Ini khusus simulasi lokal, bukan kredensial perusahaan.

| Email | Peran |
|---|---|
| sales@paperbag.test | Admin Penjualan |
| leader@paperbag.test | Pimpinan |
| assistant@paperbag.test | Asisten Pimpinan |
| production@paperbag.test | Kepala Produksi |
| operator@paperbag.test | Operator Produksi |
| qc@paperbag.test | Staf QC |
| warehouse@paperbag.test | Kepala Gudang |
| clerk@paperbag.test | Petugas Gudang |
| admin@paperbag.test | Admin Sistem |

Pilihan peran pada login hanya mengisi kredensial di lingkungan lokal dengan DEMO_MODE aktif. Pengguna tetap menekan Masuk. Gunakan profil browser berbeda atau perangkat berbeda agar tiap peran memiliki sesi sendiri.

Pimpinan dan Asisten Pimpinan membuka dashboard dan laporan Penjualan, Produksi, serta Gudang. Asisten mencatat harga dan kebijakan, membaca riwayat pembayaran, menyetujui permintaan Gudang dan mencatat pengiriman PO. Pimpinan memakai dashboard dan laporan baca. Admin Sistem mengelola akun dan identitas.

Jika database demo lama sudah ada dan memakai MySQL, jalankan `php artisan db:seed --class=AccessDemoSeeder --force` dengan `.env` yang mengarah ke database demo tersebut. Perintah ini menambah akun Asisten Pimpinan dan Admin Sistem bila emailnya belum terdaftar.

## Tampilan ruang kerja

- Di desktop, buka **Ukuran tulisan** di bawah menu. Di ponsel, buka navigasi terlebih dahulu. Di halaman masuk, kontrol ada di bawah formulir.
- Tombol **A− / A+** mengatur tulisan antara 16 dan 22 px. Ukuran awalnya 18 px. Browser yang sama menyimpan pilihan saat berpindah halaman.
- Ringkasan menampilkan angka utama, grafik, pekerjaan yang memerlukan perhatian, dan aktivitas. Katalog memprioritaskan foto serta nama lengkap produk.
- Jadwal memakai tabel pada layar lebar dan kartu berlabel saat kolom mulai sempit. Dokumen PDF tetap memakai ukuran cetak A4.

## Demo melalui LAN

1. Satu laptop menjadi server; semua data SQLite dan lampiran tetap pada laptop itu.
2. Sambungkan perangkat ke Wi-Fi/hotspot tepercaya yang sama. Temukan IPv4 server melalui `ipconfig`.
3. Jalankan, misalnya `powershell -ExecutionPolicy Bypass -File .\Start-Demo.ps1 -ServerAddress 192.168.1.10 -Port 8000`.
4. Laptop lain membuka `http://192.168.1.10:8000`, lalu masuk dengan akun peran masing-masing. Tidak perlu PHP/database pada laptop klien.
5. Jika Windows Firewall meminta izin, izinkan port untuk jaringan privat yang dipakai demo. Skrip tidak mengubah firewall otomatis.
6. Muat ulang halaman setelah peran lain menyimpan perubahan. Tidak memerlukan websocket/queue worker.

Aset menggunakan alamat request; tidak ditulis khusus ke 127.0.0.1. `SESSION_DOMAIN=null`. Jangan memindahkan SQLite ke folder network share. Jika Wi-Fi kampus memakai client isolation, gunakan hotspot sendiri atau jaringan yang mengizinkan koneksi antarperangkat. Uji LAN lintas perangkat belum dilakukan di lingkungan pengembangan ini; pengujian browser memakai localhost dengan akun berbeda.

## Data latihan bawaan

Semua harga, kontak, alamat, bukti, dan logo adalah simulasi. PNG kesepakatan demo diberi penanda SIMULASI, bukan bukti persetujuan nyata.

- Ready Stock Kraft: fisik 200, alokasi 100, tersedia 100. Pesanan Toko Laras sudah lunas dan disahkan; Petugas Gudang dapat menyerahkan 100 untuk mencapai fisik 100, alokasi 0.
- Custom Nusantara: 500 pcs × Rp4.000, DP Rp1.000.000, desain v1 disepakati, satu SPK dengan kebutuhan 520 lembar Kraft. Bahan awal 300; PO 250 sudah diterima 240 baik/10 gagal. Saldo Kraft 540; kewajiban PO masih 10.
- Studio Ruang: contoh QC tahap 190 lolos/10 gagal yang memerlukan rework.
- Sampel QC rusak permanen: 20 diajukan, 18 lolos, 2 ditetapkan rusak oleh Kepala Produksi; tersedia untuk latihan penerimaan hasil parsial dan sisa kebutuhan.
- Bloom Florist: bukti pembayaran menunggu konfirmasi. Gunakan akun Penjualan untuk memeriksa dan mengonfirmasi setelah memastikan dana masuk.
- Roti Senja: contoh pesanan selesai serta draf Custom baru.
- Event: pembayaran simulasi sudah dikonfirmasi tetapi stok tidak mencukupi untuk pengesahan.
- Goodie bag revisi: versi desain berubah sebelum SPK; bukti versi lama dipertahankan, versi baru belum disepakati.

Data draf dapat dipakai untuk latihan; transaksi baru dari UI menggunakan logika yang sama. Jumlah transaksi demo awal tidak dimaksudkan sebagai penjualan historis perusahaan.

## Alur terintegrasi untuk transaksi baru

1. **Ready Stock antar perusahaan:** gunakan produk terverifikasi atau produk demo berlabel simulasi. Buat pesanan 40 pcs, lunasi, dan sahkan. Gudang keluarkan 25 pcs dengan surat jalan pertama, lalu 15 pcs dengan surat jalan kedua. Penjualan mencatat bukti penerimaan tiap surat jalan. Stok turun total 40 pcs saat kedua pengeluaran. Untuk ambil sendiri, ikuti [alur otorisasi pengambilan](ALUR-PENYERAHAN-FINAL.md).
2. **Custom:** buat draf lengkap. Buka Jadwal produksi, ajukan slot pada resource yang benar-benar tersedia. Kepala Produksi konfirmasi. Unggah gambar draf, cetak lembar persetujuan, lalu simpan bukti pelanggan sesuai versi. Catat DP, sahkan dan terbitkan SPK dengan tanggal slot. Jangan membuat resource semu untuk menghindari bentrok.
3. **Bahan:** Gudang menyiapkan dokumen STB tanpa mengurangi stok, lalu catat keluar. Operator yang ditugaskan menerima fisik. Terima 18 dari 20 untuk menunjukkan sisa dua masih transit. Lengkapi penerimaan dan kebutuhan lain; baru mulai tahap.
4. **Produksi dan hasil:** catat target/hasil baru harian. Ajukan hasil ke QC; inspeksi memakai akun QC. Rework memakai sumber gagal, bukan output baru. Setelah final lolos, Produksi terbitkan STH; Gudang menerima fisik dan stok bertambah. Realisasikan bahan/sisa sebelum tutup SPK.
5. **Restock:** Kepala Gudang membuat kebutuhan tanpa pelanggan. Kepala Produksi bisa menjadwalkannya pada resource yang sama dengan Custom untuk memperlihatkan konflik, atau resource lain yang sah. Lanjutkan SPK/QC/serah hasil dan penerimaan Gudang.

Selisih transit tetap terbuka sampai diselesaikan melalui keputusan yang sah; versi awal belum mempunyai wizard kehilangan. Jangan mengubah jumlah untuk sekadar membuat status hijau. SPK lama yang berlabel historis belum mempunyai bukti penerimaan baru.

## Skenario A / B / C / D dari fixture demo awal

Pada SPK yang bahan awalnya sudah diserahkan, Operator membuka **SPK saya**, memilih **Mulai tahap**, lalu mengisi jumlah dan catatan saat memilih **Kirim hasil ke QC**. Staf QC membuka **Pemeriksaan QC** untuk mencatat jumlah lolos dan gagal. Jika antrean kosong, bagian **Menunggu hasil dari Operator** menampilkan SPK yang sudah dapat menghasilkan pengajuan. Setelah ada unit yang lolos, Operator bisa mengerjakan unit tersebut di tahap berikutnya. Unit gagal yang diperbaiki dikirim lagi dari tahap yang sama dengan memilih sumber hasil perbaikan.

Saat latihan pengadaan, Kepala Gudang memilih **Ajukan barang**. Asisten Pimpinan memilih **Setujui permintaan** dalam satu tahap. Setelah mengirim PO melalui kanal supplier, Asisten mengonfirmasi pengiriman PO agar penerimaan terbuka untuk Gudang. Lihat [hasil sistem TXT](riwayat/HASIL-SISTEM-ISCP.txt) untuk alur terbaru.

**A, Ready Stock.** Pilih produk katalog, misalnya Tas Kertas Kraft Motif Batik TB 1, lalu isi jumlah 100 pcs. Penjualan memasukkan dana yang diterima sesuai total tagihan dan memilih **Catat pembayaran & sahkan**. Jika dana sudah tercatat dan statusnya **Siap disahkan**, pilih **Sahkan pesanan**. Sebanyak 100 pcs masuk ke alokasi. Petugas Gudang membuka **Barang keluar → Penyerahan pesanan pelanggan**, mencari nomor pesanan, dan mengonfirmasi penyerahan fisik. Stok fisik berkurang saat penyerahan. Bila stok baru cukup sebagian, Penjualan bisa menyesuaikan jumlah sesuai kesepakatan atau mencatat pilihan menunggu restock.

**B, Custom.** Buat Custom 500 pcs sesuai spesifikasi Nusantara; catat satu bukti lengkap yang sudah memuat desain final. Penjualan mencatat DP Rp1.000.000 yang sudah diterima dan mengesahkan pesanan. Kepala Produksi menerbitkan SPK 500 dengan kebutuhan Kraft 520 lembar. Kepala Gudang mengajukan 250 lembar. Asisten menyetujui dan mengonfirmasi PO yang dikirim; penerimaan 240 baik/10 ditolak membuat saldo 540. Retur 10 ditolak tidak mengubah saldo layak. Serahkan 520 → saldo 20. Operator menjalankan tiap tahap; Staf QC memeriksa 480 lolos/20 gagal pada satu tahap. Operator rework 20 dan mengajukan ulang; QC meloloskan 20. Lolos unik tahap = 500. Selesaikan semua tahap dan final. Gudang menerima 500 produk Custom, seluruhnya teralokasi pada pesanan asal. Gudang menerima sisa 10 lembar → saldo 30. Operator mencatat 500 terpakai dan 10 waste. Setelah Penjualan mencatat pelunasan Rp1.000.000 yang sudah diterima, Gudang menyerahkan 500. Penutupan SPK dapat dilakukan setelah rekonsiliasi tuntas. Tagihan nol, stok item Custom nol. PO masih menyisakan kewajiban 10 sampai supplier mengganti atau Kepala Gudang menutup dengan alasan resmi.

**C, Restock.** Setelah A, stok tersedia 100, minimum 120, target 200, tidak ada restock terbuka: saran 100 pcs. Kepala Gudang membuat kebutuhan restock; Produksi menerbitkan SPK tanpa pelanggan, menentukan bahan, menjalankan tahap dan QC. Gudang menerima 100 baik → Ready Stock menjadi 200. Siapkan saldo/pengadaan bahan terpisah agar tidak mengubah rekonsiliasi skenario B.

**D, Bukti dan refund.** Pada pesanan draf, pilih **Simpan bukti sementara** ketika dana belum dapat dipastikan. Saldo pembayaran tetap nol. Setelah penerimaan dipastikan, buka **Pembayaran → Menunggu konfirmasi** sebagai Admin Penjualan dan pilih **Konfirmasi dana diterima**. Untuk pembatalan sebelum pengeluaran, gunakan **Catat pengembalian dana** setelah uang dikembalikan. Isi alasan dan referensi aktual.

Skrip `scripts/browser-e2e.mjs` menguji A/B/C/D melalui formulir browser pada salinan database terpisah. Lihat [hasil uji](riwayat/HASIL-UJI.md) untuk hasil aktual.

## Demo rekomendasi pembelian bahan

Jalankan simulasi pada database demo yang terpisah. Masuk sebagai Kepala Gudang, buka **Persediaan → Bahan baku**, lalu pilih **Habis dan stok rendah**. Pada kartu stok, buka pengaturan minimum dan target. Contoh Kraft dengan stok tersedia 80 lembar, minimum 100, dan target 300 memberi saran 220 lembar.

Pilih **Ajukan pembelian**. Tinjau jumlah, supplier, harga satuan aktual, perkiraan tiba, dan alasan. Formulir memakai supplier utama bila tersedia. Setelah diajukan, jumlah 220 masuk ke pengajuan aktif dan saran tambahan menjadi nol. Masuk sebagai Asisten Pimpinan untuk menyetujui, lalu konfirmasi pengiriman PO. Masuk sebagai Petugas Gudang untuk menerima bahan. Jumlah yang lolos pemeriksaan menaikkan fisik dan mengurangi sisa PO dalam jumlah yang sama.

Pada SPK, Kepala Produksi dapat melihat kekurangan dan jumlah pasokan yang masih diproses. Bila pasokan tiba melewati tenggat, tindak lanjuti jadwal melalui pengadaan. Untuk produk standar, pilih Ready Stock dan buka kartu stok untuk membuat kebutuhan Restock.

## Demo katalog PDF, BOM, dan QC

1. **Admin Sistem** membuka Master produk standar dan dapat mengunggah foto JPG/PNG serta memilih status produk. **Admin Penjualan** membuka Katalog produk → Unduh katalog PDF, lalu memilih semua produk aktif, hasil filter, atau beberapa produk. Nama file mencantumkan tanggal. Buka file A4 sebelum membagikannya.
2. **Kepala Produksi** membuka Standar bahan (BOM) dan mengisi pemakaian per pcs serta cadangan dalam satuan master. Aktifkan pencocokan Custom dan isi enam atribut spesifikasi produk. Buat pesanan Custom sebagai Penjualan, pilih produk acuan dan salin spesifikasinya. Setelah pesanan disahkan, buka kebutuhan produksinya sebagai Kepala Produksi. Ubah target SPK atau cadangan untuk melihat perubahan kebutuhan dan kekurangan. Coba spesifikasi berbeda untuk melihat peringatan peninjauan. Untuk Restock, buka kebutuhan produk standar yang memiliki BOM.
3. Pada SPK aktif, pilih **Minta bahan tambahan**. Isi bahan, jumlah, tahap, dan alasan. Referensi QC dan catatan dapat ditambahkan. **Gudang** membuka Barang keluar, melihat bahan awal dan tambahan, lalu menyerahkan sesuai stok, sebagian atau penuh. Kekurangan bahan masuk perhitungan rencana pengadaan. Pembatalan sisa mencatat alasan dan mempertahankan bahan yang sudah diserahkan.
4. Jika 195 dari 200 unit lolos, **QC** mencatat lima gagal beserta cacat dan penyebab. Unit yang masih dapat diperbaiki diajukan ulang oleh Operator. Untuk lima unit rusak permanen, QC mengusulkan dan Kepala Produksi menetapkan. Kepala Produksi menyiapkan tambahan, menunggu penyerahan, lalu membuka pengganti pada SPK yang sama. Operator memproses lima unit lewat tahap yang berlaku, QC memeriksa, dan Gudang menerima hasil lolos. Target tetap 200.
5. Pada PO yang sudah dikirim, **Petugas Gudang** membuka penerimaan. Uji 1.198 lembar dengan 1.000 lolos dan 198 ditolak. Nomor surat jalan boleh kosong. Isi alasan ditolak. Sistem menerbitkan nomor penerimaan internal dan menambah stok 1.000. Catat pengiriman pengganti sebagai penerimaan baru pada PO yang sama, misalnya 100 lalu 98 lembar yang lolos.

## Demo pengiriman dan ongkos kirim

1. Masuk sebagai Asisten Pimpinan dan buka **Pengaturan harga → Kebijakan pengiriman**. Tentukan layanan aktif, biaya minimum antar, ambang gratis ongkir, dan pilihan bayar langsung ke ekspedisi. Isikan alasan sebelum menyimpan.
2. Sebagai Penjualan, buat Ready Stock 100 pcs × Rp2.500, pilih antar perusahaan, periksa alamat, dan isi ongkir Rp20.000 sesuai kebijakan uji. Setelah Rp270.000 benar-benar diterima, gunakan **Catat pembayaran & sahkan**.
3. Untuk Custom 500 pcs × Rp4.000 dengan ongkir Rp50.000 dan DP 50%, catat Rp1.000.000 setelah dana diterima. Pesanan dapat disahkan saat desain sudah disepakati. Pelunasan sebelum pengiriman adalah Rp1.050.000. Untuk ekspedisi yang dibayar langsung, pilih opsi tersebut dan periksa ongkir tagihan perusahaan Rp0.
4. Gudang membuka **Barang keluar**, mengisi jumlah fisik, dan mencetak surat jalan sebelum mengonfirmasi pengeluaran. Untuk ekspedisi, isi nama ekspedisi dan resi bila tersedia. Setelah pelanggan menerima, Admin Penjualan memilih **Konfirmasi penerimaan** pada surat jalan bersangkutan dan mengunggah bukti akhir.
5. Uji pengiriman parsial dengan dua surat jalan. Pesanan menjadi **Selesai** setelah seluruh jumlah keluar dan kedua penerimaan dicatat. Ongkir tetap satu kali pada tagihan. Jika metode, alamat, atau ongkir berubah sebelum barang pertama keluar, gunakan **Revisi pengiriman** dan catat persetujuan serta alasannya.

## Backup dan pemulihan

Untuk MySQL, ekspor database dari phpMyAdmin atau `mysqldump --single-transaction` dan cadangkan folder lampiran privat secara terpisah pada waktu yang sama. Pulihkan ke database dan folder lampiran terpisah, jalankan migrasi di salinan, lalu periksa jumlah dokumen, saldo, izin, dan sampel lampiran sebelum mengarahkan aplikasi ke salinan tersebut.

Untuk demo SQLite, gunakan perintah berikut.

Hentikan input pengguna saat membuat backup supaya lampiran cocok dengan snapshot database.

```powershell
php artisan demo:backup
php artisan demo:restore demo-YYYYMMDD-HHMMSS-xxxx
```

Backup tersimpan di `storage/app/backups/` dan menggunakan SQLite `VACUUM INTO`, bukan menyalin file database ketika WAL masih aktif. Lampiran privat dan checksum SHA-256 disertakan.

Restore memverifikasi checksum dan integritas SQLite, lalu menulis **database baru** bernama `database/restore-....sqlite` dan **folder lampiran baru** di `storage/app/restores/`. Database aktif tidak ditimpa. Untuk memakai hasil restore, hentikan server, salin nilai `DB_DATABASE` dan `PRIVATE_STORAGE_PATH` yang dicetak perintah ke `.env`, jalankan `php artisan config:clear`, lalu `php artisan serve`. Jangan memakai Start-Demo.ps1 untuk restore karena skrip itu memilih demo.sqlite.

## Simulasi penerimaan pelanggan

Ikuti [alur penyerahan final](ALUR-PENYERAHAN-FINAL.md). Untuk antar perusahaan dan ekspedisi, simulasikan dua surat jalan dari **Barang keluar**, lalu unggah bukti untuk tiap surat jalan dari akun Admin Penjualan. Untuk ambil sendiri, tunjukkan bahwa konfirmasi Gudang menuntaskan penyerahan tanpa proses kedua di Penjualan.

## Database operasional kosong

Gunakan `.env.example`, `DEMO_MODE=false`, dan database operasional yang terpisah. Jalankan `php artisan migrate`, lalu `php artisan app:create-admin admin@perusahaan --name="Nama Admin Sistem"`. Masukkan kata sandi saat diminta di terminal. Pada instalasi lama yang sudah punya akun Pimpinan, buat Admin Sistem dengan perintah yang sama.

Admin Sistem mengisi identitas dan akun/peran. Asisten memasukkan harga awal produk, mencatat perubahan harga, dan menetapkan kebijakan pembayaran berdasarkan ketetapan perusahaan. Gudang mengisi supplier, bahan, dan saldo awal. Penjualan mengisi pelanggan. Kepala Produksi mengisi BOM produk melalui katalog. Jalankan DemoSeeder hanya pada database demo. Simpan kredensial, .env, database, dan lampiran privat di lingkungan masing-masing.

Pembaruan pembayaran 20 Desember memakai skema lama. Untuk instalasi yang sudah berada pada skema finalisasi, cadangkan database dan lampiran, perbarui kode server, lalu uji akun Penjualan, Asisten dan Pimpinan. Riwayat dan bukti sementara memakai status yang tersimpan. Jika perlu mengembalikan versi aplikasi, pulihkan kode rilis sebelumnya tanpa menimpa database transaksi. Uji pemulihan data pada salinan terpisah jika diperlukan.
