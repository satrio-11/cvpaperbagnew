# Matriks pengujian ISCP

Status pada kolom Laravel/Chrome merujuk hasil yang dijalankan pada lingkungan terpisah. Eksekusi Katalon Studio 11.8.0 dicatat terpisah pada [hasil pengujian aktual](HASIL-PENGUJIAN.md). **Passed** berarti hasil aktual memenuhi pemeriksaan. **Failed** berarti hasil aktual berbeda. **Error** berarti eksekusi berhenti karena kendala teknis. **Not Run** berarti skenario belum dijalankan dalam bentuk yang tercantum.

| ID / modul | Kondisi awal | Langkah dan data | Hasil yang diharapkan | Aktual Laravel/Chrome | Status | Bukti |
|---|---|---|---|---|---|---|
| TC01 · Autentikasi | Sembilan akun aktif | Login, password salah, logout, buka URL di luar role | Login sah dan akses sesuai role. URL lain ditolak | Pemeriksaan Gate dan halaman tiap role lulus | Passed | OperationalFlowTest, browser-workspace |
| TC02 · Master | Master demo | Tambah pelanggan, filter katalog, buka supplier, BOM dan kebijakan | Master dapat disimpan/dibaca oleh peran berizin | Validasi modal, katalog PDF, akses dan simpan BOM lulus | Passed | OperationalFlowTest, browser-workspace |
| TC03 · Ready Stock | Stok 200 pcs | Pesan 100 pcs × Rp2.500, catat lunas, sahkan, ambil | Alokasi 100. Stok turun saat diserahkan dan pesanan selesai | Alur ambil selesai serta saldo diverifikasi | Passed | Browser E2E A |
| TC04 · Custom | BOM acuan dan akun Penjualan | Spesifikasi, bukti, 500 pcs, DP Rp1.000.000, pengesahan | Pemenuhan masuk antrean Produksi | Kesepakatan dan pengesahan terbukti di Chrome | Passed | Browser E2E B |
| TC05 · SPK/BOM | BOM 1,04 lembar per pcs | Target 500, cadangan 5%, ubah kembali. Uji tali 2 × 50 +5% | 520, lalu 546, kembali 520. Tali 105 buah. Hasil disimpan | Hasil sama. Acuan ganda, perubahan BOM, angka invalid dan token ulang diperiksa | Passed | OperationalFlowTest, e2e-bom screenshot |
| TC06 · Produksi | SPK sah menunggu bahan | Serahkan 520 lembar dan ajukan lima tahap | Mulai terkunci sebelum bahan. Hasil tiba di QC setelah pengajuan | Alur berjalan dan rekonsiliasi hasil cocok | Passed | OperationalFlowTest, Browser E2E B |
| TC07 · QC | Hasil diajukan | 480 lolos, 20 gagal, rework 20 dan lulus. Coba kelebihan | 500 lolos unik. Kelebihan ditolak | Perhitungan unik dan kontrol kapasitas lulus | Passed | OperationalFlowTest, browser-e2e-database |
| TC08 · Pengadaan | Bahan kurang dan kebutuhan aktif | Ajukan 250, setujui, terima 240, tolak 10 | Stok hanya bertambah 240. Kewajiban PO tersisa 10 | Browser dan cek database lulus | Passed | Browser E2E B, browser-e2e-database |
| TC09 · Mutasi | Restock dan Custom lolos final | Terima 100 Ready Stock dan 500 Custom | Ready Stock bertambah. Custom tetap pada pesanan asal | Saldo Ready Stock 200 setelah Restock. Barang Custom habis sesuai pesanan terkait | Passed | Browser E2E B/C, browser-e2e-database |
| TC10 · Penyerahan dan retur | Lunas dan stok teralokasi | Ambil sendiri dikonfirmasi Gudang. Antar perusahaan dan ekspedisi dikonfirmasi per surat jalan. | Cetak tidak mengubah stok. Pengeluaran satu kali, pengiriman selesai setelah diterima, dan retur mengikuti penerimaan. | Ready Stock, Custom, dua surat jalan, bukti wajib, hak akses dan retur | Lulus | [Hasil pengujian](riwayat/HASIL-UJI.md) |
| TC11 · Laporan | Pesanan, pengiriman dan saldo tercatat | Periksa filter, nota, surat jalan, CSV dan PDF katalog | Identitas, angka, jenis dokumen dan hak akses benar | CSV, angka nota/surat jalan serta PDF diuji. Ekspor Excel asli belum tersedia | Passed | OperationalFlowTest dan browser-smoke |
| TC12 A–D · End-to-end | Fixture pengujian terpisah | Ready Stock, Custom, Restock, pengadaan memakai data yang sama sepanjang alur | Semua jejak dan saldo cocok | Alur saling terhubung. Chrome D tambahan memeriksa bukti sementara dan refund | Passed | browser-e2e-result dan browser-e2e-database |
| TC13 · Regresi | Suite fungsi kritis | Ulangi tes token, stok, pengadaan, laporan dan izin | Tidak ada duplikasi dan alur tetap jalan | Regresi otomatis lulus setelah perbaikan | Passed | Laravel, concurrency-check |
| TC14 · UI | Browser layar desktop dan ponsel | Validasi form, filter, Escape, fokus, toast dan tombol simpan | Kontrol terlihat dan fokus kembali. Validasi tampil dekat input | Diperiksa di Chrome dengan emulasi | Passed | browser-workspace, browser-smoke |
| Native Excel | Aplikasi menyediakan CSV | Unduh berkas `.xlsx` | Berkas Excel asli | Fitur belum tersedia. CSV dapat dibuka di Excel | Not Run | ReportController |

Bukti browser tersimpan dalam folder `artifacts/` pada mesin pengujian. Rincian rekonsiliasi dan batas pengujian ada di [Hasil pengujian aktual](HASIL-PENGUJIAN.md).

## Hasil Katalon Studio 11.8.0 per kasus

Kolom koleksi pertama mencatat semua pengulangan pada suite regresi. Tanda pisah menunjukkan kasus sudah lulus di koleksi dan tidak masuk suite uji ulang.

| Kasus | Koleksi pertama | Uji ulang setelah refresh |
|---|---|---|
| TC01_Akses | Passed, Error | Passed |
| TC02_Master | Failed | Passed |
| TC03_Ready_Stock | Passed, Error | Passed |
| TC04_Custom | Passed | — |
| TC05_SPK | Error, Passed | Passed |
| TC06_Produksi | Passed | — |
| TC07_QC | Error | Passed |
| TC08_Pengadaan | Passed | — |
| TC09_Mutasi | Passed | Passed |
| TC10_Pengiriman | Passed | — |
| TC11_Dokumen | Passed | — |
| TC12A_Ready_End_To_End | Passed | — |
| TC12B_Custom_End_To_End | Failed | Passed |
| TC12C_Restock_End_To_End | Failed | Passed |
| TC12D_Pengadaan_End_To_End | Passed | — |
| TC14_Antarmuka | Passed, Passed | — |

Bukti JUnit dan ringkasan eksekusi tersedia pada [Hasil pengujian](HASIL-PENGUJIAN.md).

## Matriks tambahan affa — 26 Desember 2026

| ID | Cakupan | Aktual | Bukti |
|---|---|---|---|
| AFFA-01 | Impor ulang, nilai kosong, otorisasi, harga/opname dan foto lokal | Lulus pada feature test dan browser; 109 referensi, 51 foto, 58 placeholder | AffaWorkflowTest, browser-affa |
| AFFA-02 | BPB, keluar parsial, bukti wajib, retry dan saldo | Lulus 25+15 pcs pada UI dan tes Laravel | AffaWorkflowTest, browser-affa |
| AFFA-03 | Slot tentatif, konflik, expiry, kesepakatan dan SPK parsial | Lulus; dua proses tidak mendapat slot yang sama | AffaWorkflowTest, concurrency-check |
| AFFA-04 | Persiapan, keluar, penerimaan 18/20, izin operator dan retry | Lulus; penerimaan tidak mengurangi stok lagi | AffaWorkflowTest, concurrency-check |
| AFFA-05 | Log harian, alokasi pengajuan QC, serah hasil parsial | Lulus; 20+30 = 50, stok bertambah saat penerimaan | AffaWorkflowTest, browser-e2e |
| AFFA-06 | PDF dan akses sembilan peran | Lulus MIME/header PDF, akses dan halaman baru | AffaWorkflowTest, browser-affa |
| AFFA-07 | Migrasi lama, rollback dan backup restore SQLite | Lulus, data dan saldo tetap; tanpa bukti historis palsu | verify-affa-migration |
| AFFA-08 | MySQL / LAN fisik / Katalon versi baru | BELUM DIJALANKAN | Batas cakupan pada [hasil historis Affa](riwayat/AFFA-HASIL-PENGEMBANGAN.md) |
