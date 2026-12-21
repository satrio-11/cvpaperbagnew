# Proyek pengujian Katalon Studio

Buka [ISCP.prj](../katalon/ISCP.prj) melalui **File → Open Project** di Katalon Studio untuk Windows. Proyek mencakup 16 test case, 14 test suite, satu koleksi berurutan, dua profil, objek antarmuka, keyword Groovy, tabel peran CSV, dan gambar bukti simulasi. Struktur proyek mengikuti contoh WebUI resmi. [Panduan membuka proyek Katalon](https://docs.katalon.com/katalon-studio/manage-projects/manage-test-projects/open-a-test-project-in-katalon-studio)

1. Siapkan server pengujian mengikuti [Panduan menjalankan testing](PANDUAN-JALANKAN-TESTING.md).
2. Pilih profil **Lokal** untuk `http://127.0.0.1:8010`. Untuk laptop lain, pilih **LAN** dan isi `baseUrl` dengan alamat server uji. Koleksi memakai profil Lokal per suite. Untuk LAN, ubah profil setiap suite di editor koleksi. [Profil eksekusi Katalon](https://docs.katalon.com/katalon-studio/data-driven-testing/global-variables-and-execution-profile)
3. Buka **Test Suites → TS01_Autentikasi_dan_Hak_Akses**, lalu pilih **Run → Chrome**. Lanjutkan ke **TS12_End_To_End** atau **Koleksi_ISCP_Lokal**. Pilih mode berurutan agar hasil dari transaksi tiap suite mudah ditelusuri. [Panduan eksekusi suite](https://docs.katalon.com/katalon-studio/execute-tests/how-to-execute-test-cases)
4. Buka **Reports** atau **Log Viewer** setelah eksekusi. Screenshot kegagalan disimpan melalui keyword Katalon. Untuk pengujian ulang dengan data yang sama, hentikan server uji dan jalankan launcher lagi. Aplikasi membuat database dan folder lampiran uji baru.

Suite bekerja melalui UI Laravel, menggunakan nomor pesanan dan SPK yang diterbitkan. Sebelum membuka formulir, suite memeriksa penanda database pengujian pada URL yang dipilih. Akun berasal dari seeder demo dan pemilihan peran pada layar login.

Katalon Studio dan Runtime Engine belum ditemukan pada pemeriksaan instalasi lokal. Installer tersedia di folder unduhan. Struktur XML, referensi, serta sintaks Groovy diperiksa, sedangkan eksekusi dalam aplikasi Katalon masih berstatus **Blocked**. Hasil Laravel dan Chrome dicatat secara terpisah. [Hasil pengujian aktual](HASIL-PENGUJIAN.md)
