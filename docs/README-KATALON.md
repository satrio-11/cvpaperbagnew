# Proyek pengujian Katalon Studio

Di Katalon Studio 11.8.0 untuk Windows, pilih **File → Open Project** lalu pilih folder `katalon` yang berisi [ISCP.prj](../katalon/ISCP.prj). Pada dialog kepercayaan, pilih **Trust Project** untuk folder proyek tersebut. Proyek berisi 16 test case, 14 test suite, satu koleksi berurutan, dua profil, objek antarmuka, keyword Groovy, tabel peran CSV, dan gambar bukti simulasi. [Panduan membuka proyek Katalon](https://docs.katalon.com/katalon-studio/manage-projects/manage-test-projects/open-a-test-project-in-katalon-studio)

1. Siapkan server pengujian mengikuti [Panduan menjalankan testing](PANDUAN-JALANKAN-TESTING.md).
2. Pilih profil **Lokal** untuk `http://127.0.0.1:8010`. Untuk laptop lain, pilih **LAN** dan isi `baseUrl` dengan alamat server uji. Koleksi memakai profil Lokal per suite. Untuk LAN, ubah profil setiap suite di editor koleksi. [Profil eksekusi Katalon](https://docs.katalon.com/katalon-studio/data-driven-testing/global-variables-and-execution-profile)
3. Buka **Test Suites → TS01_Autentikasi_dan_Hak_Akses**, lalu pilih **Run → Chrome**. Lanjutkan ke **TS12_End_To_End** atau **Koleksi_ISCP_Lokal**. Pilih mode berurutan agar hasil dari transaksi tiap suite mudah ditelusuri. [Panduan eksekusi suite](https://docs.katalon.com/katalon-studio/execute-tests/how-to-execute-test-cases)
4. Setelah **Job Progress** selesai, buka **Reports** atau **Log Viewer**. Laporan disimpan di `katalon/Reports/`. Screenshot kegagalan disimpan melalui keyword Katalon. Untuk mengulang dari data awal, hentikan server uji dan jalankan launcher lagi. Aplikasi membuat database dan folder lampiran uji baru.

Suite bekerja melalui UI Laravel, menggunakan nomor pesanan dan SPK yang diterbitkan. Sebelum membuka formulir, suite memeriksa penanda database pengujian pada URL yang dipilih. Akun berasal dari seeder demo dan pemilihan peran pada layar login.

Setelah mengubah keyword atau skrip dari editor di luar Studio, gunakan **Project → Refresh** sebelum menekan **Run**. Studio dapat memakai hasil kompilasi keyword dari eksekusi sebelumnya hingga proyek disegarkan.

Katalon Studio 11.8.0 ditemukan melalui Start Menu dan proses Windows, dengan executable di `%USERPROFILE%\.katalon\packages\KS-11.8.0\katalon.exe`. Trial Studio Enterprise aktif dan jalur GUI memakai lisensi tersebut. Percobaan dengan `katalonc.exe` berhenti dengan kode 2 pada aktivasi Runtime Engine karena belum ada kredensial KRE online atau lisensi offline yang valid. [Perbedaan lisensi GUI dan CLI](https://docs.katalon.com/katalon-studio/katalon-studio-enterprise-and-katalon-runtime-engine-license/katalon-runtime-engine-floating-license)

[Hasil eksekusi aktual dan bukti](HASIL-PENGUJIAN.md)

## Pembaruan implementasi branch affa — 26 Desember 2026

Katalog kini mempunyai preview/import idempotent, status verifikasi harga/opname, 109 referensi produk dan pengambilan foto lokal opt-in. Pada demo terpisah tersedia 51 foto produk; 58 URL lain adalah placeholder sumber. Harga dan saldo demo tetap simulasi.

Custom baru memakai slot tentatif yang dikonfirmasi Kepala Produksi sebelum kesepakatan; jadwal disimpan bersama versi desain dan menjadi tanggal SPK. Transfer bahan membedakan persiapan, pengeluaran dan penerimaan akun Produksi. Pengambilan pelanggan menunggu bukti; output QC final menunggu dokumen Produksi dan penerimaan Gudang sebelum stok bertambah. Log harian terhubung ke pengajuan QC agar jumlah tidak dihitung dua kali. Dokumen baru mendukung A4/PDF dan akses per peran.

Pengujian baru: 76 tes Laravel / 1.190 asersi lulus pada SQLite, 72 Blade terkompilasi, browser Edge lintas peran dan tiga ukuran layar, 14 pemeriksaan integritas E2E, lima simulasi konkurensi serta migrasi/rollback/backup-restore SQLite lulus. MySQL, LAN fisik dan eksekusi Katalon belum diuji ulang. Keyword Katalon disesuaikan; hasil lama bukan hasil baru.

Rincian implementasi, bukti dan fitur yang masih terbatas ada di [AFFA-HASIL-PENGEMBANGAN.md](AFFA-HASIL-PENGEMBANGAN.md). Cara menjalankan dan skenario terbaru ada di [AFFA-PANDUAN-JALANKAN.md](AFFA-PANDUAN-JALANKAN.md). ERD/schema dihasilkan dari demo yang sudah dimigrasikan; Draw.io teman tidak diubah. Stock aktual, harga resmi, kapasitas dan SOP bukti tetap perlu validasi perusahaan.
