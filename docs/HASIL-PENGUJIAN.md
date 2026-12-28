# Hasil pengujian BOM dan integrasi ISCP

Hasil pengujian penyerahan barang terbaru dicatat pada [matriks manual](pengujian/MATRIKS-MANUAL.md) dan bagian pembaruan di bawah. Angka berikut merangkum riwayat pengujian BOM, integrasi tim, dan regresi otomatis.

## Hasil aktual

| Pemeriksaan | Hasil |
|---|---|
| Baseline Laravel | 56 tes, 987 asersi lulus sebelum perubahan. |
| Regresi Laravel | 59 tes, 1.034 asersi lulus. SQLite di memori. Mencakup validasi pesanan, pembayaran, alokasi, rekomendasi dan snapshot BOM, stok, produksi, QC, pengadaan, pengiriman, retur, laporan, hak akses, bukti, serta retry. |
| Aset | 64 view Blade dapat dikompilasi. Pemeriksaan sintaks aset JavaScript dan skrip browser lulus. Frontend disajikan langsung dari `public/assets`. |
| Chrome end-to-end | Empat skenario lulus. Ready Stock selesai melalui pengambilan. Custom 500 pcs melewati rekomendasi bahan, PO, lima tahap, rework, pelunasan, hingga diterima. Restock menghasilkan stok kembali 200 pcs. Bukti dan refund diverifikasi terpisah. Semua 14 pemeriksaan integritas saldo lulus. |
| Chrome pengiriman | Ekspedisi dua surat jalan lulus. Satu konfirmasi menyisakan pesanan **Dikirim**. Kedua penerimaan menyelesaikan pesanan. |
| Chrome antarmuka | 144 tampilan pada sembilan akun dan halaman login. Ukuran 1366 × 768, 1920 × 1080, dan 390 × 844. Uji tambahan 62 pemeriksaan smoke, tanpa error atau luapan layout yang terdeteksi. Rencana bahan juga diperiksa pada 1366 dan 390 px. |
| Dokumen | Chrome menghasilkan katalog PDF. Teks berkas hasil filter dapat diekstrak dan memuat nama perusahaan, kode serta nama produk. Isi nota, surat jalan dan CSV diperiksa di regresi Laravel. |
| Konkurensi | SQLite dan MySQL uji lulus tiga simulasi proses paralel. Persaingan stok menerima satu pesanan, rekomendasi pengadaan ganda menghasilkan satu pengajuan, dan penerbitan SPK paralel menghasilkan satu SPK dengan satu kebutuhan bahan. |

Artefak utama ada pada `artifacts/browser-e2e-result.json`, `browser-e2e-database.json`, `browser-shipping-result.json`, `browser-workspace-result.json`, `browser-smoke.json` serta `concurrency-mysql-result.json` dan `concurrency-sqlite-result.json`. Skenario manual tersedia di [matriks pengujian](pengujian/MATRIKS-MANUAL.md). Riwayat kegagalan selama pengembangan ada pada [daftar bug](DAFTAR-BUG-DAN-PERBAIKAN.md).

## Migrasi dan data kerja

Cadangan MySQL, SQLite demo, dan lampiran privat dibuat pada 21 Desember 2026. Dump MySQL dipulihkan dan migrasi dicoba pada salinan sebelum diterapkan ke database lokal. Data aktif sebelum dan sesudah mencakup 17 pesanan, lima SPK, enam baris BOM, 17 pembayaran, 26 mutasi stok, agregat fisik 5.548,2 dan agregat alokasi 795. SQLite demo juga berhasil dimigrasikan. Semua simulasi yang menulis transaksi memakai SQLite terpisah atau MySQL uji khusus.

Halaman login pada aplikasi kerja LAN merespons HTTP 200. URL penanda lingkungan pengujian merespons HTTP 404 pada aplikasi kerja dan tersedia pada server uji.

Migrasi `2026_12_21_000060_add_material_planning_standards.php` menambah lima atribut pada `items`, `boms`, `orders`, dan `material_requirements`. Basis BOM serta rincian penggunaan historis tetap dapat dibaca. [Schema aktual](schema-aktual.json)

## Batas cakupan

Pencocokan spesifikasi Custom menggunakan enam atribut yang dicatat Kepala Produksi. Produk dengan standar belum lengkap atau lebih dari satu kecocokan perlu ditinjau manual. Kebutuhan kertas berasal dari rasio pemakaian yang disusun berdasarkan pola potong aktual. Optimasi pola potong otomatis belum tersedia. Laporan menyediakan CSV yang bisa dibuka di Excel. Ekspor XLSX asli belum tersedia.

## Pembaruan implementasi tim — 26 Desember 2026

Katalog kini mempunyai preview/import idempotent, status verifikasi harga/opname, 109 referensi produk dan pengambilan foto lokal opt-in. Pada demo terpisah tersedia 51 foto produk; 58 URL lain adalah placeholder sumber. Harga dan saldo demo tetap simulasi.

Sejak penyederhanaan 28 Desember 2026, Admin Penjualan bersifat *read-only* di `Jadwal produksi` (`POST` ditolak `403`), kesepakatan dan pengesahan Custom tidak lagi diblokir slot pra-SPK, dan Kepala Produksi menetapkan jadwal langsung berstatus `confirmed` melalui modal **+ Tetapkan jadwal** atau langsung saat menerbitkan SPK (Custom & Restock). Transfer bahan membedakan persiapan, pengeluaran dan penerimaan akun Produksi. Pengambilan pelanggan menunggu bukti; output QC final menunggu dokumen Produksi dan penerimaan Gudang sebelum stok bertambah. Log harian terhubung ke pengajuan QC agar jumlah tidak dihitung dua kali. Dokumen baru mendukung A4/PDF dan akses per peran.

Pengujian dasar tim (26 Desember 2026) mencapai 76 tes Laravel / 1.190 asersi pada SQLite dan 72 Blade; hasil terbaru 28 Desember 2026 tercantum pada tabel **Pembaruan pengujian penyederhanaan alur & UI/UX — 28 Desember 2026** di bawah (**96 tes / 1.903 asersi** SQLite, **15 tes kritis / 543 asersi + 21 migrasi** MySQL, **88 view Blade**, browser 3 resolusi, serta smoke LAN 9 peran).

Rincian implementasi, bukti dan fitur yang masih terbatas ada di [HASIL-PENGEMBANGAN-TIM.md](HASIL-PENGEMBANGAN-TIM.md). Cara menjalankan dan skenario terbaru ada di [PANDUAN-DEMO.md](PANDUAN-DEMO.md). ERD/schema (**41 tabel bisnis/otorisasi**) dihasilkan dari skema ter-migrasi terbaru (`schema-aktual.json` & `ERD-detail.mmd`). Stock aktual, harga resmi, kapasitas dan SOP bukti tetap perlu validasi perusahaan.

## Arsip regresi Laravel dan browser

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
| TC10 · Penyerahan dan retur | Lunas dan stok teralokasi | Ambil sendiri dikonfirmasi Gudang. Antar perusahaan dan ekspedisi dikonfirmasi per surat jalan. | Cetak tidak mengubah stok. Pengeluaran satu kali, pengiriman selesai setelah diterima, dan retur mengikuti penerimaan. | Ready Stock, Custom, dua surat jalan, bukti wajib, hak akses dan retur | Lulus | OperationalFlowTest, browser-shipping |
| TC11 · Laporan | Pesanan, pengiriman dan saldo tercatat | Periksa filter, nota, surat jalan, CSV dan PDF katalog | Identitas, angka, jenis dokumen dan hak akses benar | CSV, angka nota/surat jalan serta PDF diuji. Ekspor Excel asli belum tersedia | Passed | OperationalFlowTest dan browser-smoke |
| TC12 A–D · End-to-end | Fixture pengujian terpisah | Ready Stock, Custom, Restock, pengadaan memakai data yang sama sepanjang alur | Semua jejak dan saldo cocok | Alur saling terhubung. Chrome D tambahan memeriksa bukti sementara dan refund | Passed | browser-e2e-result dan browser-e2e-database |
| TC13 · Regresi | Suite fungsi kritis | Ulangi tes token, stok, pengadaan, laporan dan izin | Tidak ada duplikasi dan alur tetap jalan | Regresi otomatis lulus setelah perbaikan | Passed | Laravel, concurrency-check |
| TC14 · UI | Browser layar desktop dan ponsel | Validasi form, filter, Escape, fokus, toast dan tombol simpan | Kontrol terlihat dan fokus kembali. Validasi tampil dekat input | Diperiksa di Chrome dengan emulasi | Passed | browser-workspace, browser-smoke |
| Native Excel | Aplikasi menyediakan CSV | Unduh berkas `.xlsx` | Berkas Excel asli | Fitur belum tersedia. CSV dapat dibuka di Excel | Not Run | ReportController |

Bukti browser tersimpan dalam folder `artifacts/` pada mesin pengujian.

## Matriks tambahan integrasi tim — 26 Desember 2026

| ID | Cakupan | Aktual | Bukti |
|---|---|---|---|
| TIM-01 | Impor ulang, nilai kosong, otorisasi, harga/opname dan foto lokal | Lulus pada feature test dan browser; 109 referensi, 51 foto, 58 placeholder | AffaWorkflowTest, browser-affa |
| TIM-02 | BPB, keluar parsial, bukti wajib, retry dan saldo | Lulus 25+15 pcs pada UI dan tes Laravel | AffaWorkflowTest, browser-affa |
| TIM-03 | Jadwal lurus, *read-only* Penjualan (`POST 403`), konflik antrean, langsung `confirmed` & SPK parsial | Lulus; dua proses tidak mendapat slot yang sama, Custom bisa sepakat/disahkan tanpa slot pra-SPK | AffaWorkflowTest, ProductionWorkflowScenariosTest |
| TIM-04 | Persiapan, keluar, penerimaan 18/20, izin operator dan retry | Lulus; penerimaan tidak mengurangi stok lagi | AffaWorkflowTest, concurrency-check |
| TIM-05 | Log harian, alokasi pengajuan QC, serah hasil parsial | Lulus; 20+30 = 50, stok bertambah saat penerimaan | AffaWorkflowTest, browser-e2e |
| TIM-06 | PDF dan akses sembilan peran | Lulus MIME/header PDF, akses dan halaman baru | AffaWorkflowTest, browser-affa |
| TIM-07 | Migrasi lama, rollback dan backup restore SQLite | Lulus, data dan saldo tetap; tanpa bukti historis palsu | `scripts/verify-affa-migration.php` |
| TIM-08 | MySQL dan uji smoke LAN multi-akun | Lulus pada MySQL uji (21 migrasi + 15 tes kritis / 543 asersi) & smoke LAN 9 akun `http://192.168.1.6:8000` HTTP 200 | `artifacts/phpunit-mysql.xml`, `artifacts/lan-smoke.php` |

## Pembaruan pengujian penyederhanaan alur & UI/UX — 28 Desember 2026

| Pemeriksaan | Hasil aktual |
|---|---|
| PHPUnit penuh (SQLite in-memory) | **96 tes, 1.903 asersi lulus** (`FinalPolishWorkflowTest`, `FinalizationIterationTest`, `ProductionWorkflowScenariosTest`, `ExpoPresentationTest`, `AffaWorkflowTest`, `OperationalFlowTest`, `ExampleTest`) — durasi 22,61 detik. Termasuk Penjualan *read-only* (`GET 200`, `POST 403`), Custom sepakat/sah tanpa slot pra-SPK, jadwal langsung `confirmed` anti-bentrok, dan harga Custom batas bawah tanpa batas atas. |
| Verifikasi MySQL (`cvpaperbagnew_verify`) | Seluruh **21 migrasi** dan **15 tes kritis (543 asersi)** lulus 100% (`27,58 detik`). |
| Blade View & JS Linter | **88 view Blade** dikompilasi (`php scripts/lint-views.php`: 0 gagal); `node --check public/assets/app.js` lulus. |
| Skema aktual (`scripts/schema-docs.php`) | **41 tabel bisnis/otorisasi** disinkronkan ke [schema-aktual.json](schema-aktual.json) dan [ERD-detail.mmd](ERD-detail.mmd). |
| Headless Browser Chromium (3 resolusi) | Uji `1366×768`, `1920×1080`, dan `390×844` pada Dashboard lintas peran, `/jadwal-produksi` (`sales` *read-only* vs `production` modal `+ Tetapkan jadwal`), Detail Pesanan Custom & Ready Stock (stepper 8 langkah 4×2 / 8×1), Detail SPK 4 tab (`1. Kerja & Tahap`, `2. Bahan & Gudang`, `3. Mutu (QC) & Hasil Jadi (STH)`, `4. Desain, Rekonsiliasi & Tutup SPK`), serta Gudang Barang Masuk/Keluar/STB: **`overflow: false`**, **`rightGapRatio <= 0,036`**, dan 0 error konsol/jaringan. Tinggi scroll `/jadwal-produksi` turun dari `1.316 px` ke **`832 px`** (`sales`, −36,8%) dan `1.458 px` ke **`832 px`** (`production`, −42,9%). |
| Uji smoke LAN multi-akun | `9` dari `9` akun peran (`sales`, `production`, `operator`, `qc`, `warehouse`, `clerk`, `assistant`, `leader`, `admin`) terautentikasi dan mengakses halaman kerja pada `http://192.168.1.6:8000` dengan HTTP `200`, serta isolasi lintas peran mengembalikan HTTP `403`. |

## Pembaruan pengujian Login, Ready Stock UI, Custom & Pembayaran — 28 Desember 2026

| Pemeriksaan | Hasil aktual |
|---|---|
| PHPUnit penuh (SQLite in-memory) | **110 tes, 2.116 asersi lulus** sebelumnya, ditambah `OrderDateRulesTest` (**5 tes baru** mencakup aturan tanggal Ready Stock `pickup` opsional, `delivery` wajib H+1, Custom wajib H+7, estimasi restock dari `ScheduleSlot`, revisi bolak-balik, dan tidak ada penyelesaian otomatis dari tanggal). |
| Blade View & JS Linter | **92 view Blade** dikompilasi (`php scripts/lint-views.php`: 0 gagal); `node --check public/assets/app.js` lulus. |
| Headless Chrome (`1366×768` & `390×844`) | **0 error konsol/jaringan** pada seluruh pemeriksaan: `/login`, `/penjualan/pesanan/buat` (Ready Stock & Custom), `/master/products/buat` (kode otomatis, `pcs`, 3 input dimensi, tanpa lokasi/sidebar), `/penjualan/pesanan/11` (`Nota pesanan` tunggal, `Revisi pesanan` terpadu, `Pelacakan pesanan` 5 tahap, modal pembayaran ringkas dengan tombol **Pilih berkas** & **Gunakan contoh bukti** sejajar tepi `417–935px` / `44px`), `/penjualan/pesanan/13` (ringkasan grid 5 kolom, `Diambil sendiri · Ambil di pabrik`, tabel angka rata kanan `PRODUK` 42%, strip total horizontal penuh 4×`260px` desktop / 2×2 ponsel, **Riwayat pembayaran** collapsible `129px` tertutup / `251px` terbuka, `overflowX = 0` desktop), `/dokumen/quotation/11` (kop & logo resmi CV Paperbag Abadi), `/penjualan/pesanan/12` sebagai `warehouse` (baca-saja, tanpa tombol keluar) dan `clerk` (modal **Catat barang keluar** ringkas dengan tombol bukti sejajar `417–935px` / `44px` + lonceng notifikasi). |
| Gudang · Surat jalan khusus pengantaran | Tombol **Cetak surat jalan** di modal **Catat barang keluar** serta instruksi banner Gudang otomatis disembunyikan untuk `Diambil sendiri` (`pickup`), dan label tautan dokumen arsip menampilkan `Bukti serah terima` / `Cetak bukti` (bukan `Surat jalan`). Untuk `Diantar perusahaan` (`delivery`), **Cetak surat jalan** tetap tersedia. |
| Penyerahan & retur · Accordion & pratinjau bukti | **Penyerahan & retur** di `/penjualan/pesanan/12` (`delivery`, menunggu diterima) dan `/penjualan/pesanan/13` (`pickup`, selesai) lulus uji browser headless (`1366×768` & `390×844`) dengan **`overflowX = 0`** pada kondisi tertutup maupun terbuka, `0` error konsol, tautan **Lihat bukti** memakai pratinjau langsung (`preview=1`), serta `ExpoPresentationTest` lulus (`3 passed`, `258 assertions`). |
| Dokumen · Nota pesanan tanpa TTD | `/dokumen/invoice/13` diverifikasi melalui lint Blade dan browser headless: tanpa blok tanda tangan `Perusahaan`/`Pelanggan`, tanpa titik `·` kosong di bawah nama produk, tanpa baris `Ongkos kirim` pada `pickup` `Rp0`, `Sisa tagihan` tampil `Lunas`, serta catatan elektronik sah tanpa tanda tangan. |
| Custom · Produk katalog acuan ringkas | Dropdown **Produk katalog acuan (opsional)** dikembalikan tanpa kotak pencarian `data-select-search` dan disambungkan ke dropdown **Bahan**, **Gramatur (gsm)**, **Jenis cetakan**, **Warna cetak**, **Jenis tali**, serta **Finishing**. `OperationalFlowTest` & `CustomDesignReferenceTest` lulus. |
| Custom · Dropdown Bahan & Gramatur dinamis | **Bahan**, **Gramatur (gsm)** (tersaring otomatis sesuai bahan), **Jenis cetakan**, **Warna cetak**, **Jenis tali** (tanpa kotak pencarian), dan **Finishing** diubah menjadi dropdown `<select>` bersih; memilih bahan Box otomatis menyembunyikan **Jenis tali** (`Tanpa tali` di frontend & backend). Diverifikasi lewat `node --check`, lint Blade, PHPUnit, dan browser headless. |
| Custom · Referensi desain ringkas | Bagian **03 Referensi desain (opsional)** dipadatkan: narasi panjang dihapus, batas `Maks. 6 berkas · 5 MB` sejajar di baris tombol, thumbnail horizontal kompak (`68×50px`), dan catatan `rows="2"`. |
| Custom · Modal Kesepakatan & Contoh | Modal **Kesepakatan pelanggan v1** & **Contoh lembar kesepakatan** di `/penjualan/pesanan/14` diverifikasi di browser headless (`1366×768` & `390×844`), tombol `Pilih berkas` & `Lihat contoh bukti` sejajar `44px`, tanpa `&amp;`, dan tombol **Tutup** tampil utuh tanpa terpotong. |
| Custom · Penyederhanaan alur & integrasi | `CustomWorkflowSimplificationTest` (**3 tes end-to-end baru, 61 asersi**) lulus. Suite regresi penuh Laravel: **118/118 lulus** (115 lulus langsung pada run penuh + 3 kasus setelah perbaikan kompilasi `@php(...)` di `sales/show.blade.php` & penyelarasan label `40/40 pcs siap di Gudang` di `FinalPolishWorkflowTest`), total **2.275 asersi**. |
| Penjualan · Pemadatan teks bantuan UI | Teks bantuan panjang di formulir & modal Penjualan dipersingkat; diverifikasi lewat `node --check`, lint Blade, dan `SimplifiedPaymentFlowTest`. |
| Produksi · Tabel kebutuhan tanpa scroll horizontal | `/produksi#needs` diringkas dari 7 kolom menjadi 4 kolom bertumpuk; diverifikasi di browser headless `1366×768` & `390×844` serta lint Blade. |
| Produksi · Form Terbitkan SPK & BOM kategori | `/produksi/kebutuhan/4/spk` terisi otomatis **3 bahan** dari **`BOM kategori Paperbag`** (`Lem paperbag 2,625 kg`, `Kertas Art Paper / Ivory 210 gsm 525 lembar`, `Tali kur katun 446,25 meter`) dalam **5 kolom** permintaan bahan tanpa `Tersedia bebas`/`Kurang`/`Status` stok Gudang (`node --check public/assets/app.js` lulus, tanpa `data-available` di HTML), menampilkan peringatan bahan ambigu `Art Paper / Ivory`, dan tahap produksi/QC dinamis per produk. |
| Produksi · Isolasi akses, status & suite regresi penuh | `php artisan view:clear` + `php scripts/lint-views.php`: **93/93 view Blade lulus (`0` gagal)**. PHPUnit: suite penuh **122 tes** dijalankan — **112 lulus** pada run awal, lalu setelah perbaikan `@php ... @endphp` (`production/index.blade.php` & `production/schedule.blade.php`), `requires_qc` tahap QC terpasang, dan method test `Sales::create()`/`agreement()`/`payment()`: **seluruh 10 kasus gagal terverifikasi ulang lulus** (`ProductionAccessAndBomTest` **4/4 lulus, 54 asersi**; `FinalizationIterationTest`, `ExpoPresentationTest`, `FinalPolishWorkflowTest`, `ProductionWorkflowScenariosTest`, `OperationalFlowTest` **6/6 lulus, 561 asersi**). `CategoryBomDemoSeeder` diuji 2× idempoten (`11` bahan, `3` template, `14` baris BOM di `database/demo.sqlite`). Browser headless (`1366×768` & `390×844`) pada `/produksi/kebutuhan/4`, `/produksi/kebutuhan/4/spk`, dan `/bom`: **`overflowX = 0`**, `0` error konsol/jaringan, tanpa `Rp`/DP/pelunasan/alamat/nota di sisi Kepala Produksi. |
| Penjualan · Layout Opsi B Detail Pesanan + kartu Pelacakan pesanan | `php artisan view:clear` + `php scripts/lint-views.php`: **92/92 view Blade lulus (`0` gagal)**. PHPUnit (`CustomWorkflowSimplificationTest`, `FinalPolishWorkflowTest`, `OperationalFlowTest`, `ExpoPresentationTest`, `OrderDateRulesTest`): **69/72 lulus** pada run penuh; 3 kasus `OperationalFlowTest` yang gagal (`ready stock appears in outbound queue`, `sales and warehouse only see related data`, `custom avoids automatically using bom`) diperbaiki lalu diverifikasi ulang lulus. Browser headless `/penjualan/pesanan/14` (Custom, `pageHeight: 1120px`), `/penjualan/pesanan/13` (Ready Stock), dan ponsel `390×844`: **`overflowX = 0`**, `0` error konsol/jaringan, keempat tab berfungsi mulus, desain kartu **Pelacakan pesanan** tampil utuh (7 tahap Custom / 5 tahap Ready Stock). |
| Belum dijalankan | Pengujian Katalon dan uji manual popup native `<select>` fisik tidak dijalankan pada sesi ini. |
