# Panduan Pembagian Tugas & Penyusunan Laporan ISCP

**Objek Penelitian:** CV Paperbag Abadi  
**Acuan:** Dokumen SRS, Dokumen SKPL (Model Data Fisik `cvpaperbagnew`), dan Panduan ISCP Prodi Sistem Informasi UTY 2024  
**Anggota Tim:**
1. Satrio Lintang Permono (5230311022), Modul 1 Penjualan
2. Dody Putra Samapta (5230311038), Modul 2 Produksi & QC
3. Afa Al Fajar (5230311054), Modul 3 Gudang & Pengadaan

---

## 1. Judul Final Laporan ISCP (Paket Terintegrasi)

Sesuai Panduan ISCP UTY 2024, proyek berkelompok (2–3 mahasiswa) wajib menggunakan **judul berbeda yang saling terkait dan saling melengkapi**. Singkatan "ISCP" tidak dicantumkan sebagai nama aplikasi pada judul agar tidak rancu dengan nama mata kuliah *Information System Capstone Project*.

* **Modul 1 (Penjualan & Administrasi Inti):**  
  *Pengembangan Modul Manajemen Penjualan dan Pelacakan Pesanan pada Sistem Informasi Operasional Terintegrasi Berbasis Web di CV Paperbag Abadi*
* **Modul 2 (Produksi & QC):**  
  *Pengembangan Modul Perencanaan Produksi dan Pengendalian Mutu (QC) pada Sistem Informasi Operasional Terintegrasi Berbasis Web di CV Paperbag Abadi*
* **Modul 3 (Gudang & Pengadaan):**  
  *Pengembangan Modul Manajemen Gudang, Pengadaan, dan Pemenuhan Pesanan pada Sistem Informasi Operasional Terintegrasi Berbasis Web di CV Paperbag Abadi*

---

## 2. Pembagian Pasti Aktor & Bagian Manajemen

Sistem berjalan pada satu aplikasi Laravel dan satu basis data MySQL bersama (`cvpaperbagnew`, 44 tabel bisnis & otorisasi) dengan **9 aktor internal** (memiliki akun login) dan **2 entitas eksternal** (Pelanggan dan Pemasok yang datanya dicatat petugas).

| Peran / Aktor | Modul 1: Penjualan | Modul 2: Produksi & QC | Modul 3: Gudang & Pengadaan |
| :--- | :--- | :--- | :--- |
| **Admin Penjualan** | **Aktor Utama** | *Hanya baca status/antrean* | *Hanya baca stok & surat jalan* |
| **Kepala Produksi** | *Hanya menerima info revisi* | **Aktor Utama** | *Hanya ajukan jemput hasil* |
| **Operator Produksi** | *Dilarang (data privat)* | **Aktor Utama** | *Hanya terima bahan & retur sisa* |
| **Staf QC** | *Dilarang (data privat)* | **Aktor Utama** | *Tidak ada akses* |
| **Kepala Gudang** | *Hanya baca kurang stok* | *Hanya picu Restock* | **Aktor Utama** |
| **Petugas Gudang** | *Hanya cek otorisasi ambil* | *Tidak ada akses* | **Aktor Utama** |
| **Asisten Pimpinan** | **Aktor Aktif** *(usulan harga, batas negosiasi, DP, ongkir)* | *Tidak masuk* | **Aktor Aktif** *(persetujuan & kirim PO)* |
| **Pimpinan** | **Aktor Aktif** *(memutus usulan harga)* dan pemantau Laporan Penjualan | **Pemantau (*Read-Only*)** *(Laporan Produksi & Efisiensi)* | **Pemantau (*Read-Only*)** *(Laporan Persediaan & Pengadaan)* |
| **Admin Sistem** | **Aktor Aktif** *(akun, peran, profil, master produk standar)* | *Pakai sesi & master (tulis di Batasan)* | *Pakai sesi & master (tulis di Batasan)* |
| **Entitas Eksternal (DFD)** | Pelanggan | *Tidak ada (murni internal)* | Pemasok (*Supplier*) |

**Aturan Privasi Lintas Modul:** Pengguna bagian Produksi (Kepala Produksi, Operator, Staf QC) **diblokir di sisi server** dari mengakses alamat pelanggan dan lampiran bukti pembayaran.

---

## 3. Rincian Tugas Pasti per Anggota

### A. MODUL 1: PENJUALAN & ADMINISTRASI INTI
**Penanggung Jawab:** Satrio Lintang Permono (5230311022)

#### Draf 1.3 Batasan Masalah
1. Sistem yang dikembangkan berfokus pada pengelolaan proses penjualan di CV Paperbag Abadi, meliputi pendataan pelanggan, katalog produk, pencatatan pesanan produk siap jual (*Ready Stock*) dan pesanan khusus (*Custom*), penyimpanan versi spesifikasi dan kesepakatan desain, pencatatan pembayaran dan pengembalian dana (*refund*), revisi pesanan, penerbitan nota serta otorisasi pengambilan barang, dan pencatatan bukti penerimaan kiriman pelanggan.
2. Pengajuan harga resmi serta penetapan batas bawah negosiasi, ketentuan uang muka, dan ongkos kirim oleh Asisten Pimpinan, keputusan atas usulan harga oleh Pimpinan, serta administrasi akun pengguna, hak akses peran, identitas perusahaan, dan data induk produk standar oleh Admin Sistem termasuk dalam cakupan modul ini.
3. Pengguna yang berinteraksi langsung dengan sistem adalah pegawai internal (Admin Penjualan, Asisten Pimpinan, Admin Sistem, dan Pimpinan sebagai pemutus usulan harga sekaligus pemantau laporan); pelanggan tidak memiliki akun masuk dan seluruh interaksinya dicatat oleh Admin Penjualan.
4. Proses penjadwalan produksi, penerbitan Surat Perintah Kerja (SPK), pemeriksaan mutu (*Quality Control*), pengelolaan stok fisik gudang, pengeluaran surat jalan, dan pengadaan bahan baku ke pemasok berada di luar fokus pembahasan utama modul ini dan hanya terhubung melalui antarmuka data terintegrasi.
5. Fitur pembukuan akuntansi penuh, penggajian, verifikasi mutasi bank secara otomatis, dan pelacakan kurir secara langsung tidak termasuk dalam ruang lingkup sistem yang dibangun.

#### Porsi Teknis yang Wajib Dikerjakan
* **Kebutuhan Fungsional (20 FR):** `FR-PJ-01` s.d. `FR-PJ-14`, `FR-UM-05`, `FR-UM-06`, serta `FR-UM-01`, `FR-UM-02`, `FR-UM-03`, `FR-UM-04`, `FR-UM-07` *(khusus lingkup Penjualan & Administrasi)*.
* **Diagram (Bab IV):** Diagram Konteks khusus Penjualan, DFD Level 1 (`1.0` + pelaporan `4.0`), DFD Level 2 (`1.1`–`1.4`), ERD Penjualan (Gambar 2.7 SKPL).
* **Antarmuka (SKPL):** Halaman Masuk (2.10), Ringkasan (2.11), Katalog (2.13), Daftar dan Pembuatan Pesanan (2.14–2.16), Detail & Pelacakan (2.17), Pembayaran (2.18), Konfirmasi Penerimaan (2.19), Laporan (2.31), Harga dan Kebijakan (2.32–2.34), Pengguna & Peran (2.36), Nota Pesanan (2.37).
* **Berkas diagram:** `docs/diagram/ISCP-Penjualan-Satrio.drawio`.
* **Laporan:** `docs/word/LAPORAN-ISCP-Satrio-Penjualan.docx`.
* **Tabel Inti — Wajib DDL & DML (9 tabel):** `pelanggan`, `pesanan`, `detail_pesanan`, `kesepakatan_custom`, `revisi_pesanan`, `riwayat_harga`, `pembayaran`, `pengguna`, `pengaturan`.
* **Tabel Integrasi (5 tabel):** `barang`, `alokasi_stok`, `kebutuhan_produksi`, `penyerahan`, `detail_penyerahan`.
* **Tabel Pendukung Bersama (3 tabel):** `jejak_audit`, `token_operasi`, `notifikasi_antardivisi`.

---

### B. MODUL 2: PRODUKSI & PENGENDALIAN MUTU (QC)
**Penanggung Jawab:** Dody Putra Samapta (5230311038)

#### Draf 1.3 Batasan Masalah
1. Sistem yang dikembangkan berfokus pada proses perencanaan, pelaksanaan produksi, dan pengendalian mutu (*Quality Control*) di CV Paperbag Abadi, meliputi pengelolaan kebutuhan produksi (*Custom* dan *Restock*), penetapan jadwal dan kapasitas harian lini, penerbitan Surat Perintah Kerja (SPK), pengelolaan standar bahan (*Bill of Materials*), permintaan bahan awal dan tambahan, pencatatan log hasil kerja harian, inspeksi mutu bertahap, penanganan perbaikan (*rework*) dan keputusan barang rusak permanen, hingga rekonsiliasi serta penutupan SPK.
2. Aktor internal yang menggunakan modul ini terdiri atas Kepala Produksi, Operator Produksi, Staf QC, dan Pimpinan sebagai pemantau laporan kinerja produksi dan efisiensi.
3. Pengelolaan akun pengguna, hak akses peran, identitas perusahaan, kebijakan harga, serta pencatatan transaksi penjualan dan pembayaran pelanggan berada di luar fokus pembahasan modul ini karena ditangani pada modul Penjualan; pengguna produksi tidak diberikan akses terhadap alamat dan bukti pembayaran pelanggan.
4. Pengelolaan pengadaan bahan baku (*Purchase Order*), penerimaan pemasok, *stock opname*, dan penyerahan barang jadi kepada pelanggan ditangani pada modul Gudang dan Pengadaan; interaksi modul ini terbatas pada konfirmasi penerimaan bahan, pengajuan pengembalian sisa bahan, dan penerbitan dokumen serah hasil produksi.
5. Perhitungan akuntansi biaya produksi, penggajian operator, dan optimasi pola potong bahan secara otomatis berada di luar ruang lingkup sistem yang dibangun.

#### Porsi Teknis yang Wajib Dikerjakan
* **Kebutuhan Fungsional (17 FR):** `FR-PD-01` s.d. `FR-PD-09`, `FR-PJ-08` *(sisi penerimaan info revisi oleh Kepala Produksi)*, `FR-GD-06` *(sisi terima & retur sisa bahan)*, `FR-GD-07` *(sisi serah hasil)*, serta `FR-UM-01`, `FR-UM-02`, `FR-UM-03`, `FR-UM-04`, `FR-UM-07` *(khusus lingkup Produksi & QC)*.
* **Diagram (Bab IV):** Diagram Konteks khusus Produksi & QC, DFD Level 1 (`3.0` + pelaporan `4.0`), DFD Level 2 (`3.1`–`3.4`), DFD Level 3 QC (`3.3.1`–`3.3.5`), ERD Produksi (Gambar 2.9 SKPL).
* **Antarmuka (SKPL):** Halaman Masuk (2.10), Jadwal Produksi (2.20), Riwayat Pekerjaan (2.21), Terbitkan SPK (2.22), Pekerjaan Operator (2.23), Pemeriksaan QC (2.24), Penerimaan Bahan oleh Operator (2.29), Laporan (2.31), Cetak SPK (2.38), Lembar Hasil QC (2.39). Ringkasan Produksi dan QC perlu ditangkap tersendiri.
* **Tabel Inti — Wajib DDL & DML (17 tabel):** `standar_bahan_bom`, `kebutuhan_produksi`, `spk_produksi`, `lini_produksi`, `jadwal_produksi`, `alokasi_jadwal_produksi`, `tahap_produksi`, `kebutuhan_bahan_spk`, `tambahan_bahan_spk`, `penerimaan_serah_bahan`, `log_produksi_harian`, `alokasi_log_produksi`, `pengajuan_qc`, `pemeriksaan_qc`, `serah_hasil_produksi`, `pengembalian_bahan`, `detail_pengembalian_bahan`.
* **Tabel Integrasi (7 tabel):** `barang`, `pesanan`, `detail_pesanan`, `kesepakatan_custom`, `revisi_pesanan`, `serah_bahan`, `detail_serah_bahan`.
* **Tabel Pendukung Bersama (5 tabel):** `pengguna`, `pengaturan`, `jejak_audit`, `token_operasi`, `notifikasi_antardivisi`.

---

### C. MODUL 3: GUDANG & PENGADAAN
**Penanggung Jawab:** Afa Al Fajar (5230311054)

#### Draf 1.3 Batasan Masalah
1. Sistem yang dikembangkan berfokus pada proses manajemen persediaan, pengadaan bahan baku, dan pergerakan fisik barang di CV Paperbag Abadi, meliputi pengelolaan data master bahan dan pemasok, pemantauan kartu stok (fisik, alokasi, dan tersedia), *stock opname* dan koreksi saldo, rekomendasi pembelian dan pengisian stok (*Restock*), pengajuan dan persetujuan pesanan pembelian (*Purchase Order*), penerimaan serta retur bahan ke pemasok, penjadwalan dan penyerahan bahan ke Produksi, penerimaan hasil produksi dan sisa bahan, hingga pengeluaran barang jadi beserta surat jalan dan penanganan retur pelanggan.
2. Aktor internal yang menggunakan modul ini terdiri atas Kepala Gudang, Petugas Gudang, Asisten Pimpinan (khusus persetujuan dan pencatatan pengiriman PO), serta Pimpinan sebagai pemantau laporan persediaan dan pengadaan; pemasok tidak masuk ke dalam sistem dan seluruh datanya dicatat oleh petugas terkait.
3. Pengelolaan akun pengguna, hak akses peran, identitas perusahaan, kebijakan harga, serta pencatatan transaksi penjualan dan pembayaran pelanggan berada di luar fokus pembahasan modul ini karena ditangani pada modul Penjualan; modul ini hanya membaca status pelunasan dan otorisasi pengambilan sebagai syarat pengeluaran barang.
4. Proses penjadwalan SPK, pencatatan hasil kerja operator, dan pemeriksaan mutu produksi berada pada modul Produksi dan Pengendalian Mutu; interaksi modul ini terbatas pada pengiriman bahan baku, pengajuan kebutuhan *Restock*, serta konfirmasi penerimaan fisik hasil jadi dan sisa bahan.
5. Pembukuan akuntansi persediaan, verifikasi mutasi bank pembayaran pemasok, dan pelacakan kurir secara langsung berada di luar ruang lingkup sistem yang dibangun.

#### Porsi Teknis yang Wajib Dikerjakan
* **Kebutuhan Fungsional (18 FR):** `FR-GD-01` s.d. `FR-GD-11`, `FR-PJ-09` *(sisi pantau kurang stok)*, `FR-PJ-14` *(sisi verifikasi otorisasi ambil)*, serta `FR-UM-01`, `FR-UM-02`, `FR-UM-03`, `FR-UM-04`, `FR-UM-07` *(khusus lingkup Gudang & Pengadaan)*.
* **Diagram (Bab IV):** Diagram Konteks khusus Gudang & Pengadaan, DFD Level 1 (`2.0` + pelaporan `4.0`), DFD Level 2 (`2.1`–`2.5`), ERD Gudang (Gambar 2.8 SKPL).
* **Antarmuka (SKPL):** Halaman Masuk (2.10), Ringkasan Kepala Gudang (2.12), Persediaan (2.25), Pengajuan Pembelian (2.26), Barang Masuk (2.27), Pengiriman Bahan (2.28), Barang Keluar (2.30), Laporan (2.31), Peninjauan Pembelian (2.35), Surat Jalan (2.40).
* **Berkas diagram:** `docs/diagram/ISCP-Gudang-Afa.drawio`.
* **Laporan:** `docs/word/LAPORAN-ISCP-Afa-Gudang.docx`.
* **Tabel Inti — Wajib DDL & DML (15 tabel):** `pemasok`, `barang`, `alokasi_stok`, `mutasi_persediaan`, `penyerahan`, `detail_penyerahan`, `pengiriman_bahan`, `detail_pengiriman_bahan`, `serah_bahan`, `detail_serah_bahan`, `penerimaan_hasil_produksi`, `penerimaan_pengembalian_bahan`, `pesanan_pembelian`, `detail_pembelian`, `penerimaan_pembelian`.
* **Tabel Integrasi (10 tabel):** `pesanan`, `detail_pesanan`, `pembayaran`, `kebutuhan_produksi`, `spk_produksi`, `kebutuhan_bahan_spk`, `tambahan_bahan_spk`, `serah_hasil_produksi`, `pengembalian_bahan`, `detail_pengembalian_bahan`.
* **Tabel Pendukung Bersama (5 tabel):** `pengguna`, `pengaturan`, `jejak_audit`, `token_operasi`, `notifikasi_antardivisi`.

---

## 4. Aturan Titik Temu Antarmodul (*Integration Handshake*)

Agar tidak ada salah paham saat demo Expo atau sidang, berikut batas serah-terima data antaranggota:

1. **Penjualan ↔ Gudang:**  
   Penjualan mengesahkan pesanan lunas (memicu reservasi `alokasi_stok`), menerbitkan otorisasi ambil sendiri, dan mencatat konfirmasi terima pelanggan. Gudang mengeksekusi pengeluaran fisik, mencetak surat jalan (`penyerahan`), memotong stok + alokasi (`mutasi_persediaan`), serta memeriksa retur fisik pelanggan.
2. **Penjualan ↔ Produksi:**  
   Penjualan membuat pemicu `kebutuhan_produksi` (tipe *Custom*) setelah desain (`kesepakatan_custom`) dan DP terpenuhi, serta mencatat `revisi_pesanan` selama tagihan belum lunas, SPK belum terbit, dan belum ada barang keluar. Produksi membaca spesifikasi tersebut, dan Kepala Produksi menerima pemberitahuan ketika pesanan *Custom* yang sudah disahkan direvisi.
3. **Produksi ↔ Gudang:**  
   Gudang memicu `kebutuhan_produksi` (tipe *Restock*) serta mengeksekusi `pengiriman_bahan` dan `serah_bahan`. Operator Produksi mencatat penerimaan fisik di `penerimaan_serah_bahan`. Sebaliknya, Produksi menerbitkan `serah_hasil_produksi` (setelah lolos QC) dan `pengembalian_bahan`, lalu Gudang mengonfirmasi masuknya stok fisik lewat `penerimaan_hasil_produksi` dan `penerimaan_pengembalian_bahan`.

---

## 5. Daftar Periksa Pembentukan Laporan (Panduan ISCP UTY 2024)

Setiap anggota wajib menyusun laporan individu lengkap sesuai sistematika berikut:

| Bab / Bagian | Sub-bab Wajib | Status & Instruksi Pengerjaan |
| :--- | :--- | :--- |
| **Bagian Awal** | Halaman Judul, Pengesahan (kertas logo UTY kuning), Pernyataan Orisinalitas (meterai 10.000), Surat Keterangan Instansi (cap basah), Kata Pengantar, Abstrak (ID & EN *italic*, maks 200 kata, min 3 kata kunci), Daftar Isi, Daftar Tabel, Daftar Gambar, Daftar Singkatan, Daftar Istilah. | **Buat mandiri per anggota.** Abstrak merangkum masalah, metode, hasil, dan simpulan modul masing-masing. |
| **BAB I PENDAHULUAN** | `1.1` Latar Belakang, `1.2` Rumusan Masalah, `1.3` Batasan Masalah, `1.4` Tujuan ISCP, `1.5` Manfaat ISCP, `1.6` Metode ISCP, `1.7` Sistematika Penulisan. | **Tulis ulang per modul.** `1.1` pakai fakta masalah spesifik modul; `1.2` kalimat tanya sinkron dengan judul; `1.3` pakai draf di Bagian 3 file ini; `1.6` wajib sebut metode pengembangan (misal *Waterfall*/*Prototype*) + metode pengujian (misal *Black-Box Testing*). |
| **BAB II KAJIAN HASIL PENELITIAN & LANDASAN TEORI** | `2.1` Kajian Hasil Penelitian, `2.2` Landasan Teori. | **Buat baru per anggota (tidak boleh sama).** `2.1` minimal **5 jurnal/prosiding** usia maks **3 tahun** (2024–2027), ditelaah & dibandingkan perbedaannya; `2.2` sumber buku usia maks **5 tahun** (2022–2027), wajib mencakup teori **metode pengujian** dari `1.6`. |
| **BAB III TINJAUAN UMUM INSTANSI** | `3.1` Gambaran Umum, `3.2` Struktur Organisasi, `3.3` Produk / Jasa. | **Parafrase mandiri.** Data instansi sama (profil, lokasi, visi-misi, produk), tetapi pada `3.2` tiap anggota wajib mengulas lebih detail divisi yang sesuai modulnya serta hubungannya dengan dua divisi lain. |
| **BAB IV ANALISIS & PERANCANGAN** | `4.1` Analisis Sistem, `4.2` Analisis Kebutuhan, `4.3` Perancangan Sistem (`4.3.1` Model Proses, `4.3.2` Model Data, `4.3.3` Fisik Basis Data, `4.3.4` Relasi Antar Tabel, `4.3.5` Antarmuka). | **~75% siap dari SRS/SKPL.** Tambahan wajib: *flowchart*/*flowmap* sistem berjalan (`4.1`), spesifikasi *hardware*/*software* + Bagan Umum Sistem (`4.2`), pemecahan Diagram Konteks agar aktor internal eksplisit (`4.3.1`), diagram relasi fisik MySQL (`4.3.4`), dan struktur menu (`4.3.5`). |
| **BAB V IMPLEMENTASI & PEMBAHASAN** | `5.1` Implementasi (`5.1.1` Basis Data/DDL, `5.1.2` Sistem/Kode Inti), `5.2` Pembahasan (`5.2.1` Basis Data/DML, `5.2.2` Sistem/Tampilan Jadi, `5.2.3` Pengujian). | **Buat baru per modul.** `5.1.1` DDL tabel inti modul; `5.1.2` cuplikan kode inti Laravel (Courier New 10 pt); `5.2.1` DML data riil CV Paperbag Abadi; `5.2.2` *screenshot* & penjelasan layar; `5.2.3` *query* `JOIN`/`subquery` + tabel uji *Black-Box* (adaptasi dari kolom *Kriteria Penerimaan* di SRS). |
| **BAB VI PENUTUP** | `6.1` Simpulan, `6.2` Saran. | **Buat mandiri.** Simpulan wajib menjawab Rumusan Masalah (`1.2`). |
| **Bagian Akhir** | Daftar Pustaka, Lampiran, Logbook ISCP (bertanda tangan instansi). | **Wajib APA Reference Style** (gunakan Mendeley/Zotero). Siapkan juga poster/infografis untuk Seminar & Expo serta CD Yudisium (naskah, pengesahan, program, basis data, infografis). |

---

## 6. Aturan Format Penulisan Wajib (UTY)

* **Kertas & Margin:** A4 80 gsm, tidak bolak-balik, margin **Atas 4 cm, Kiri 4 cm, Bawah 3 cm, Kanan 3 cm**.
* **Font & Spasi:** Times New Roman 12 pt, spasi 1,5 (kecuali abstrak, judul tabel/gambar, isi tabel, daftar isi/tabel/gambar, kutipan langsung = spasi 1). Cuplikan *source code* memakai **Courier New 10 pt**.
* **Bahasa Ilmiah:** Wajib kalimat pasif, **dilarang** memakai kata ganti orang pertama/kedua (*saya, aku, kami, kita, kamu*), dilarang singkatan nonbaku (*yg, dg, dsb, dll, &*), dan istilah asing wajib dicetak miring (*italic*).
* **Penomoran Halaman:** Bagian Awal memakai angka Romawi (i, ii, iii) di bawah-tengah; Bagian Utama & Akhir memakai angka Arab (1, 2, 3) di kanan-atas, kecuali halaman awal setiap Bab diletakkan di bawah-tengah.