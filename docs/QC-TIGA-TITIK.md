# QC pada tiga titik pemeriksaan

Perubahan 27 Desember 2026 mengikuti koreksi proses dari pengguna. Untuk **SPK baru**, QC wajib dilakukan pada:

1. **Setoran barang dari finishing pelipat**: Operator menyetor hasil pelipatan/perekatan, lalu Staf QC mencatat jumlah lolos dan gagal.
2. **Setoran barang dari finishing penali**: hanya hasil lolos dari titik sebelumnya yang bisa diteruskan dan disetor untuk diperiksa.
3. **Sebelum packing**: hasil akhir diperiksa sebelum dinyatakan lolos final dan diajukan kepada Gudang.

Potong dan cetak tetap tersedia sebagai tahap opsional, dengan pencatatan hasil oleh Operator. Kedua tahap ini tidak menambah antrean maupun riwayat pemeriksaan QC. Detail SPK menampilkan **Catat hasil tahap** untuk tahap tersebut dan **Kirim hasil ke QC** untuk titik pemeriksaan wajib.

Ketiga titik wajib tidak bisa dihapus pada formulir SPK. Server juga memeriksa kelengkapannya dan menyusun urutannya, sehingga pengubahan form/request tidak dapat melewati pemeriksaan. Rework tetap merujuk setoran yang gagal; hanya jumlah yang lolos dapat dilanjutkan. Pengajuan dan penerimaan hasil tetap dibatasi jumlah lolos QC final. QC sendiri tidak menambah stok: stok bertambah ketika Gudang mencatat penerimaan fisik setelah dokumen serah hasil diterbitkan.

## SPK lama dan migrasi

Migrasi menambahkan `stages.requires_qc`. Nilai bawaan `true` mempertahankan rencana pemeriksaan SPK yang sudah ada, termasuk riwayat dan setoran yang sedang berjalan. SPK lama tidak otomatis dikonversi menjadi alur baru. SPK yang diterbitkan melalui aplikasi setelah pembaruan menggunakan tiga titik di atas.

Database demo lokal sudah dicadangkan sebelum migrasi. Pada instalasi lain, lakukan backup sesuai prosedur instalasi lalu jalankan `php artisan migrate --force`. ERD dan `schema-aktual.json` sudah diperbarui dari skema aktual. Seeder demo baru memakai alur yang baru; menjalankan ulang seeder tidak mereset transaksi demo yang sudah ada.

## Pemeriksaan

- Hasil finalisasi terbaru (28 Desember 2026): **89 pengujian PHPUnit dan 1.529 asersi lulus** pada SQLite (`9/9` skenario kritis / `202` asersi + `19` migrasi juga lulus pada MySQL), serta kompilasi **85 Blade view** lulus tanpa error.
- PHPUnit menguji kelengkapan dan urutan ketiga titik, hasil potong/cetak tanpa pemeriksaan QC, batas jumlah antar tahap, rework pada ketiga titik, penyelesaian selisih transit STB, pengembalian sisa bahan dua pihak (SRB), Reschedule slot, serta stok yang baru berubah setelah penerimaan Gudang.
- Pada pengujian awal, browser memeriksa Ready Stock, Custom dengan dua tahap tanpa QC dan tiga pemeriksaan QC, Restock, serta pembayaran, pembatalan, dan refund. Form SPK, penanda tahap, dan petunjuk antrean juga diperiksa di desktop dan ponsel.
- Periksa ketiga titik secara manual sesuai [matriks pengujian](pengujian/MATRIKS-MANUAL.md).

Pemeriksaan versi sekarang tersedia di [hasil pengujian](HASIL-PENGUJIAN.md).

Untuk mengulang pengujian browser, jalankan `scripts/Start-AutomatedTests.ps1 -Port 8012`, atur `BROWSER_BASE_URL=http://127.0.0.1:8012` dan `CHROME_PATH`, lalu jalankan `node scripts/browser-e2e.mjs` diikuti `node scripts/browser-qc-checkpoints.mjs`. Pengujian ini memakai fixture terpisah dari database demo utama.
