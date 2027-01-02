# Menjalankan ISCP Paperbag Abadi

Diperbarui 2 Januari 2027 mengikuti nama menu dan tombol aplikasi saat ini.

Koreksi proses terbaru: gunakan [QC pada tiga titik pemeriksaan](QC-TIGA-TITIK.md) untuk SPK baru. Contoh SPK lama di bawah tetap mengikuti rencana ketika diterbitkan.

Pengembangan integrasi tim menambahkan katalog nyata, jadwal, bukti dan penerimaan dua pihak. Gunakan [panduan pengujian](../pengujian/README.md) untuk uji manual terbaru dan [hasil pengembangan tim](HASIL-PENGEMBANGAN-TIM.md). Bagian berikut mempertahankan panduan dasar/riwayat demo sebelumnya.

## Kebutuhan server

PHP 8.3+ (SQLite, PDO, Fileinfo, Mbstring, GD), Composer, browser modern. Node hanya diperlukan untuk skrip pengujian browser, bukan menjalankan aplikasi. Aset CSS/JS sudah lokal dan siap pakai.

```powershell
composer install
Copy-Item .env.example .env # hanya bila .env belum ada
php artisan key:generate   # hanya saat pemasangan awal
php artisan demo:setup
```

Di proyek yang sudah disiapkan, cukup jalankan:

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

Kotak **Akses cepat peran** pada login hanya mengisi email dan kata sandi di lingkungan lokal dengan DEMO_MODE aktif. Pengguna tetap menekan **Masuk ke aplikasi**. Gunakan profil browser berbeda atau perangkat berbeda agar tiap peran memiliki sesi sendiri.

Pimpinan dan Asisten Pimpinan membuka dashboard dan laporan Penjualan, Produksi, serta Gudang. Asisten mengajukan harga, menetapkan kebijakan, membaca riwayat pembayaran, menyetujui permintaan Gudang dan mencatat pengiriman PO. Pimpinan menyetujui atau menolak pengajuan harga. Admin Sistem mengelola akun dan identitas.

Jika database demo lama sudah ada dan memakai MySQL, jalankan `php artisan db:seed --class=AccessDemoSeeder --force` dengan `.env` yang mengarah ke database demo tersebut. Perintah ini menambah akun Asisten Pimpinan dan Admin Sistem bila emailnya belum terdaftar.

## Demo melalui LAN

1. Satu laptop menjadi server; semua data SQLite dan lampiran tetap pada laptop itu.
2. Sambungkan perangkat ke Wi-Fi/hotspot tepercaya yang sama. Temukan IPv4 server melalui `ipconfig`.
3. Jalankan, misalnya `powershell -ExecutionPolicy Bypass -File .\Start-Demo.ps1 -ServerAddress 192.168.1.10 -Port 8000`.
4. Laptop lain membuka `http://192.168.1.10:8000`, lalu masuk dengan akun peran masing-masing. Tidak perlu PHP/database pada laptop klien.
5. Jika Windows Firewall meminta izin, izinkan port untuk jaringan privat yang dipakai demo. Skrip tidak mengubah firewall otomatis.
6. Muat ulang halaman setelah peran lain menyimpan perubahan. Tidak memerlukan websocket/queue worker.

Aset menggunakan alamat request; tidak ditulis khusus ke 127.0.0.1. `SESSION_DOMAIN=null`. Jangan memindahkan SQLite ke folder network share. Jika Wi-Fi kampus memakai client isolation, gunakan hotspot sendiri atau jaringan yang mengizinkan koneksi antarperangkat. Uji akses LAN 9 akun melalui HTTP pada antarmuka Wi-Fi telah diverifikasi berjalan; untuk simulasi 3 laptop, jalankan MySQL terpusat sesuai konfigurasi `.env`.

## Data operasional awal & kebersihan tampilan Expo

Seluruh tampilan antarmuka utama dan gambar kesepakatan bawaan telah dibersihkan dari label *Mode demo*, *Simulasi*, maupun *Latihan* untuk kesiapan presentasi Expo. Data bawaan tetap memuat skenario operasional realistis berikut (nilai harga/saldo acuan tetap perlu verifikasi resmi perusahaan sebelum pemakaian produksi live):

- Ready Stock Kraft: fisik 200, alokasi 100, tersedia 100. Pesanan Toko Laras sudah lunas dan disahkan; Petugas Gudang dapat menyerahkan 100 untuk mencapai fisik 100, alokasi 0.
- Custom Nusantara: 500 pcs × Rp4.000, DP Rp1.000.000, desain v1 disepakati, satu SPK dengan kebutuhan 520 lembar Kraft. Bahan awal 300; PO 250 sudah diterima 240 baik/10 gagal. Saldo Kraft 540; kewajiban PO masih 10.
- Studio Ruang: contoh QC tahap 190 lolos/10 gagal yang memerlukan rework.
- Sampel QC rusak permanen: 20 diajukan, 18 lolos, 2 ditetapkan rusak oleh Kepala Produksi; tersedia untuk latihan penerimaan hasil parsial dan sisa kebutuhan.
- Bloom Florist: bukti pembayaran menunggu konfirmasi. Gunakan akun Penjualan untuk memeriksa dan mengonfirmasi setelah memastikan dana masuk.
- Roti Senja: contoh pesanan selesai serta draf Custom baru.
- Event: pembayaran simulasi sudah dikonfirmasi tetapi stok tidak mencukupi untuk pengesahan.
- Goodie bag revisi: versi desain berubah sebelum SPK; bukti versi lama dipertahankan, versi baru belum disepakati.

Data draf dapat dipakai untuk latihan; transaksi baru dari UI menggunakan logika yang sama. Jumlah transaksi demo awal tidak dimaksudkan sebagai penjualan historis perusahaan.

## Skenario lengkap A / B / C / D

Pada SPK yang bahan awalnya sudah diserahkan, Operator membuka **Pekerjaan saya**, memilih **Mulai tahap**, lalu mengisi jumlah saat memilih **Catat hasil** (tahap non-QC) atau **Catat & ajukan QC** (tahap QC; bukti bertanda tangan Operator wajib, catatan opsional, log harian dan alokasi tercatat otomatis dalam satu transaksi). Staf QC membuka **Pemeriksaan QC** yang hanya menampilkan hasil yang sudah diajukan Operator, lalu mengisi jumlah diperiksa dan jumlah tidak lolos (jumlah lolos dihitung otomatis; kolom cacat hanya tampil jika ada unit tidak lolos). Setelah ada unit yang lolos, Operator melanjutkan ke tahap berikutnya sesuai kategori produk (Box tanpa tahap penalian, QC final wajib). Unit gagal yang diperbaiki dikirim lagi dari tahap yang sama dengan tombol **Catat hasil perbaikan**. Pekerjaan yang hasilnya sudah diterima Gudang dan bahannya sudah beres pindah ke menu **Riwayat pekerjaan**: Operator melihat pekerjaannya sendiri, Kepala Produksi melihat semua Operator.

Saat latihan pembelian bahan, Kepala Gudang membuka menu **Supplier** dan memilih **Beli bahan**, atau memilih **Beli semua** di Persediaan. Asisten Pimpinan memilih **Setujui permintaan** dalam satu tahap. Setelah mengirim PO melalui kanal supplier, Asisten mengonfirmasi pengiriman PO agar penerimaan terbuka untuk Gudang. Lihat [laporan sistem](LAPORAN-SISTEM-ISCP.md) untuk alur terbaru.

**A, Ready Stock.** Pilih produk katalog, misalnya Tas Kertas Kraft Motif Batik TB 1, lalu isi jumlah 100 pcs. Penjualan memasukkan dana yang diterima sesuai total tagihan dan memilih **Catat pembayaran & sahkan**. Jika dana sudah tercatat dan statusnya **Siap disahkan**, pilih **Sahkan pesanan**. Sebanyak 100 pcs masuk ke alokasi. Petugas Gudang membuka **Barang keluar → Penyerahan pesanan pelanggan**, mencari nomor pesanan, dan mengonfirmasi penyerahan fisik. Stok fisik berkurang saat penyerahan. Bila stok baru cukup sebagian, Penjualan bisa menyesuaikan jumlah sesuai kesepakatan atau mencatat pilihan menunggu restock.

**B, Custom.** Buat Custom 500 pcs sesuai spesifikasi Nusantara; catat satu bukti lengkap yang sudah memuat desain final. Penjualan mencatat DP Rp1.000.000 yang sudah diterima dan mengesahkan pesanan. Kepala Produksi menerbitkan SPK 500 dengan kebutuhan Kraft 520 lembar. Kepala Gudang mengajukan 250 lembar. Asisten menyetujui dan mengonfirmasi PO yang dikirim; penerimaan 240 baik/10 ditolak membuat saldo 540. Retur 10 ditolak tidak mengubah saldo layak. Serahkan 520 → saldo 20. Operator menjalankan tiap tahap; Staf QC memeriksa 480 lolos/20 gagal pada satu tahap. Operator rework 20 dan mengajukan ulang; QC meloloskan 20. Lolos unik tahap = 500. Selesaikan semua tahap dan final. Gudang menerima 500 produk Custom, seluruhnya teralokasi pada pesanan asal. Operator mencatat 500 terpakai dan 10 rusak, lalu mengajukan pengembalian sisa 10 lembar beserta buktinya. Petugas Gudang mengambilnya → saldo 30. Setelah Penjualan mencatat pelunasan Rp1.000.000 yang sudah diterima, Gudang menyerahkan 500. Penutupan SPK dapat dilakukan setelah rekonsiliasi tuntas. Tagihan nol, stok item Custom nol. PO masih menyisakan kewajiban 10 sampai supplier mengganti atau Kepala Gudang menutup dengan alasan resmi.

**C, Restock.** Setelah A, stok tersedia 100, minimum 120, target 200, tidak ada restock terbuka: saran 100 pcs. Kepala Gudang membuat kebutuhan restock dari kartu stok; Produksi menerbitkan SPK tanpa pelanggan, menentukan bahan, menjalankan tahap dan QC. Gudang menerima 100 baik → Ready Stock menjadi 200. Siapkan saldo atau pembelian bahan terpisah agar tidak mengubah rekonsiliasi skenario B.

**D, Bukti dan refund.** Pada pesanan draf, pilih **Simpan bukti sementara** ketika dana belum dapat dipastikan. Saldo pembayaran tetap nol. Setelah penerimaan dipastikan, buka **Riwayat pembayaran** pada detail pesanan tersebut sebagai Admin Penjualan dan pilih **Konfirmasi dana diterima**. Asisten Pimpinan memantau seluruh transaksi lewat **Pantauan pembayaran**. Untuk pembatalan sebelum pengeluaran, gunakan **Catat pengembalian dana** setelah uang dikembalikan. Isi alasan dan referensi aktual.

Skrip `scripts/browser-e2e.mjs` menguji A/B/C/D melalui formulir browser pada salinan database terpisah. Lihat [hasil pengujian](../pengujian/HASIL-PENGUJIAN.md) untuk hasil aktual.

## Demo rekomendasi pembelian bahan

Jalankan simulasi pada database demo yang terpisah. Masuk sebagai Kepala Gudang, buka **Persediaan**. Bila ada bahan habis atau di bawah minimum, muncul kartu jumlahnya dengan tombol **Lihat bahan** dan **Beli semua**. Pada kartu stok tiap bahan, buka pengaturan minimum dan target. Contoh Kraft dengan stok tersedia 80 lembar, minimum 100, dan target 300 memberi saran 220 lembar.

Untuk satu bahan, buka kartu stoknya dan pilih **Ajukan pembelian**. Untuk semuanya sekaligus, pilih **Beli semua**: formulir sudah berisi semua bahan dengan jumlah sampai target stok. Pilih supplier, isi harga satuan aktual dan perkiraan tiba, lalu pilih **Ajukan permintaan**. Supplier terisi otomatis bila semua bahan punya supplier utama yang sama, dan harga terisi dari pembelian terakhir bila pernah ada. Satu pengajuan dikirim ke satu supplier; hapus baris bahan yang dibeli dari supplier lain. Bahan yang sudah diajukan tidak ditawarkan lagi. Setelah diajukan, jumlah 220 masuk ke pengajuan aktif dan saran tambahan menjadi nol. Masuk sebagai Asisten Pimpinan untuk menyetujui, lalu konfirmasi pengiriman PO. Masuk sebagai Petugas Gudang untuk menerima bahan. Jumlah yang lolos pemeriksaan menaikkan fisik dan mengurangi sisa PO dalam jumlah yang sama.

Pada SPK, Kepala Produksi dapat melihat kekurangan dan jumlah pasokan yang masih diproses. Bila pasokan tiba melewati tenggat, tindak lanjuti jadwal melalui Gudang. Untuk produk standar, pilih Ready Stock dan buka kartu stok untuk membuat kebutuhan Restock.

## Demo katalog PDF, BOM, dan QC

1. **Admin Sistem** membuka Master produk standar dan dapat mengunggah foto JPG/PNG serta memilih status produk. **Admin Penjualan** membuka Katalog produk → Unduh katalog PDF, lalu memilih semua produk aktif, hasil filter, atau beberapa produk. Nama file mencantumkan tanggal. Buka file A4 sebelum membagikannya.
2. **Kepala Produksi** membuka Standar bahan (BOM) dan mengisi pemakaian per pcs serta cadangan dalam satuan master. Aktifkan pencocokan Custom dan isi enam atribut spesifikasi produk. Buat pesanan Custom sebagai Penjualan, pilih produk acuan dan salin spesifikasinya. Setelah pesanan disahkan, buka kebutuhan produksinya sebagai Kepala Produksi. Ubah target SPK atau cadangan untuk melihat perubahan kebutuhan dan kekurangan. Coba spesifikasi berbeda untuk melihat peringatan peninjauan. Untuk Restock, buka kebutuhan produk standar yang memiliki BOM.
3. Pada SPK aktif, pilih **Minta bahan tambahan**. Isi bahan, jumlah, tahap, dan alasan. Referensi QC dan catatan dapat ditambahkan. **Kepala Gudang** menjadwalkannya dari Barang keluar → Bahan ke Produksi dan **Petugas Gudang** menyerahkannya sesuai stok, sebagian atau penuh. Kekurangan bahan masuk perhitungan rencana pembelian. Pembatalan sisa mencatat alasan dan mempertahankan bahan yang sudah diserahkan.
4. Jika 195 dari 200 unit lolos, **QC** mencatat lima gagal pada formulir **Periksa**: pilih beberapa **Jenis cacat** sesuai tahap/produk (atau *Lainnya*), pilih **Dugaan penyebab** (misal *Kesalahan proses pengerjaan*), dan isi **Usulan rusak permanen** (`0–5` pcs; **Jumlah lolos**, **Jumlah perlu diperbaiki**, dan **Tingkat kelulusan** terhitung otomatis, sedangkan alasan usulan rusak permanen otomatis diturunkan dari **Jenis cacat** bila tidak diisi khusus). Sebelum menyimpan, Staf QC dapat menekan **Cetak lembar QC** untuk melihat/mengunduh PDF draf A4 dengan ruang tanda tangan fisik kosong tanpa menambah riwayat atau mutasi stok. Untuk transaksi baru, Staf QC mengunggah **Bukti hasil pemeriksaan** bertanda tangan (`JPG/PNG/PDF` maks. 5 MB) atau menekan **Gunakan contoh bukti** pada mode demo lokal; jika angka/isian diubah setelah contoh bukti dibuat, sistem meminta pembaruan contoh bukti. Hasil yang tersimpan mendapat nomor otomatis `QC-YYMM-XXXX`, tampil ringkas di **Riwayat QC** beserta tombol **Detail QC** dan **Lihat bukti**, serta dapat dipantau dari tab **Mutu & Hasil Jadi** di Detail SPK. Unit yang masih dapat diperbaiki masuk **Daftar pekerjaan perlu diperbaiki (Rework QC)** milik **Operator Produksi** di `/produksi` dan diajukan ulang dari tahap asal (`QC ulang`). Untuk unit rusak permanen yang disetujui Kepala Produksi, SPK menampilkan kebutuhan **produksi pengganti**: Kepala Produksi memeriksa sisa bahan di area Produksi terlebih dahulu, mengajukan bahan tambahan hanya jika kurang, lalu membuka pengganti pada SPK yang sama (target Custom tetap 200). Setelah QC final lolos, barang berada di area Produksi hingga Operator atau Kepala Produksi menekan **Ajukan jemput Gudang** dan melampirkan bukti, baru **Petugas Gudang** menjemput dan mengonfirmasi penerimaan dengan bukti terima di **Barang masuk → Hasil produksi**.
5. Pada PO yang sudah dikirim, **Petugas Gudang** membuka penerimaan. Uji 1.198 lembar dengan 1.000 lolos dan 198 ditolak. Nomor surat jalan boleh kosong. Isi alasan ditolak. Sistem menerbitkan nomor penerimaan internal dan menambah stok 1.000. Catat pengiriman pengganti sebagai penerimaan baru pada PO yang sama, misalnya 100 lalu 98 lembar yang lolos.

## Demo pengiriman dan ongkos kirim

1. Masuk sebagai Asisten Pimpinan dan buka **Pengajuan harga → Kebijakan pengiriman**. Tentukan layanan aktif, biaya minimum antar, ambang gratis ongkir, dan pilihan bayar langsung ke ekspedisi. Isikan alasan sebelum menyimpan.
2. Sebagai Penjualan, buat Ready Stock 100 pcs × Rp2.500, pilih antar perusahaan, periksa alamat, dan isi ongkir Rp20.000 sesuai kebijakan uji. Setelah Rp270.000 benar-benar diterima, gunakan **Catat pembayaran & sahkan**.
3. Untuk Custom 500 pcs × Rp4.000 dengan ongkir Rp50.000 dan DP 50% dari total tagihan Rp2.050.000, catat Rp1.025.000 setelah dana diterima. Pesanan dapat disahkan saat desain sudah disepakati. Pelunasan sebelum pengiriman adalah Rp1.025.000.
4. Gudang membuka **Barang keluar**, mengisi jumlah fisik, dan mencetak surat jalan sebelum mengonfirmasi pengeluaran. Pesanan baru memakai dua metode, yaitu ambil sendiri dan diantar perusahaan; ekspedisi hanya tersisa pada arsip transaksi lama. Setelah pelanggan menerima, Admin Penjualan memilih **Konfirmasi penerimaan** pada surat jalan bersangkutan dan mengunggah bukti akhir.
5. Uji pengiriman parsial dengan dua surat jalan. Pesanan menjadi **Selesai** setelah seluruh jumlah keluar dan kedua penerimaan dicatat. Ongkir tetap satu kali pada tagihan. Jika metode, alamat, atau ongkir berubah sebelum barang pertama keluar, gunakan **Revisi pesanan** dan catat persetujuan serta alasannya. Revisi tersedia selama pesanan belum lunas, SPK belum terbit, dan belum ada barang keluar.

## Demo kirim bahan, sisa bahan, dan perubahan jadwal

Setiap serah terima antar divisi memerlukan bukti. Pada mode demo, tombol **Gunakan contoh bukti** membuat lembarnya secara otomatis.

1. **Kirim bahan ke Produksi:**
   - **Kepala Gudang** membuka **Barang keluar → Bahan ke Produksi → Perlu dijadwalkan**, lalu memilih **Buat jadwal kirim** dan menugaskan Petugas Gudang.
   - **Petugas Gudang** membuka tab **Terjadwal & dikirim**, memilih **Detail**, lalu **Konfirmasi pengiriman** dengan bukti. Stok berkurang pada langkah ini.
   - **Operator** membuka **Penerimaan bahan** dan mengonfirmasi jumlah yang diterima dengan bukti.
   - Kepala Gudang dan Kepala Produksi memantau langkahnya tanpa melakukan serah terima. Pada mode demo, Kepala Gudang dapat memakai **Simulasi kirim sekarang**.
2. **Selisih saat pengiriman:** Bila Gudang mengirim 20 lembar dan Operator hanya menerima 18, **Kepala Produksi** atau **Kepala Gudang** membuka surat bahannya, mencatat selisih atau kehilangan, memilih kategori, dan mengisi alasan. Stok Gudang tidak bertambah otomatis, dan bahan pengganti dapat diajukan bila perlu.
3. **Pengembalian sisa bahan:**
   - **Operator** memilih **Catat pemakaian bahan** pada SPK. Jumlah terpakai sudah terisi sesuai kebutuhan pesanan tanpa cadangan.
   - Setelah **Simpan pemakaian**, formulir pengembalian terbuka dengan jumlah sisa yang sudah terisi, misalnya 10 dari 210 lembar. Operator melampirkan bukti bertanda tangannya dan memilih **Ajukan pengembalian**. Statusnya **Menunggu diambil Gudang**.
   - **Petugas Gudang** membuka **Barang masuk → Sisa bahan**, membuka suratnya, lalu memilih **Ambil sisa bahan**. Semua bahan dikonfirmasi dalam satu formulir dengan satu bukti bertanda tangan Operator dan Petugas Gudang.
   - Stok bahan baku bertambah setelah pengambilan dikonfirmasi. Periksa **Riwayat mutasi stok** pada kartu stok: baris **Bahan kembali** memuat nomor surat yang dapat diklik dan SPK asalnya.
   - Pengajuan yang keliru dapat dibatalkan dengan **Batalkan pengajuan** selama belum diambil Gudang.
4. **Jadwal produksi dan perubahannya:** Pengelolaan **Jadwal produksi** khusus untuk **Kepala Produksi** (Admin Penjualan memilih estimasi target selesai dari kalender kapasitas pada form Custom tanpa membuka menu jadwal). Saat menerbitkan SPK (Custom maupun Restock), sistem otomatis menghitung rekomendasi tanggal mulai dan estimasi siap (minimal 3 hari kerja untuk Custom) berdasarkan kapasitas harian (paperbag 2.000 pcs, spunbond 800 pcs, box 600 pcs, ditambah lembur opsional 200 pcs), dan Kepala Produksi dapat membuka kalender kapasitas melalui tombol **Ubah jadwal**. Untuk menyesuaikan SPK terjadwal, pilih tombol **Ubah** di `/jadwal-produksi` dengan alasan wajib; sistem memvalidasi sisa kapasitas harian dan tidak memotong progres SPK yang sudah berjalan. Bila tanggal selesai pesanan Custom berubah, Penjualan mendapat pemberitahuan dan detail pesanan menampilkan kartu **Jadwal selesai diganti** agar pelanggan dikabari.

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

Ikuti [alur penyerahan final](ALUR-PENYERAHAN-FINAL.md). Untuk antar perusahaan, simulasikan dua surat jalan dari **Barang keluar**, lalu unggah bukti untuk tiap surat jalan dari akun Admin Penjualan. Untuk ambil sendiri, tunjukkan bahwa konfirmasi Gudang menuntaskan penyerahan tanpa proses kedua di Penjualan.

## Database operasional kosong

Gunakan `.env.example`, `DEMO_MODE=false`, dan database operasional yang terpisah. Jalankan `php artisan migrate`, lalu `php artisan app:create-admin admin@perusahaan --name="Nama Admin Sistem"`. Masukkan kata sandi saat diminta di terminal. Pada instalasi lama yang sudah punya akun Pimpinan, buat Admin Sistem dengan perintah yang sama.

Admin Sistem mengisi identitas dan akun/peran. Asisten mengajukan harga awal dan perubahan harga untuk disetujui Pimpinan, serta menetapkan kebijakan pembayaran berdasarkan ketetapan perusahaan. Gudang mengisi supplier, bahan, dan saldo awal. Penjualan mengisi pelanggan. Kepala Produksi mengisi BOM produk melalui katalog. Jalankan DemoSeeder hanya pada database demo. Simpan kredensial, .env, database, dan lampiran privat di lingkungan masing-masing.

Pembaruan pembayaran 20 Desember memakai skema lama. Untuk instalasi yang sudah berada pada skema finalisasi, cadangkan database dan lampiran, perbarui kode server, lalu uji akun Penjualan, Asisten dan Pimpinan. Riwayat dan bukti sementara memakai status yang tersimpan. Jika perlu mengembalikan versi aplikasi, pulihkan kode rilis sebelumnya tanpa menimpa database transaksi. Uji pemulihan data pada salinan terpisah jika diperlukan.
