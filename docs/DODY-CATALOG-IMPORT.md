# Dokumentasi Ekstraksi Data Asli `https://taskainmurah.com/` (Branch `dody`)

Tanggal pengambilan: 26 Desember 2026  
Sumber:
- Halaman profil & kontak: `/`, `/tentang-kami/`, `/hubungi-kami/`, `/produk-kami/`, `/shop/`
- Sitemap produk: `https://taskainmurah.com/product-sitemap.xml` (seluruh **109** halaman detail `/product/...`)

## 1. Identitas Perusahaan Asli

- **Nama:** CV Paperbag Abadi · TasKainMurah.com
- **Alamat:** Jl. Ring Road Utara No.88, Trini, Trihanggo, Kec. Gamping, Kabupaten Sleman, Daerah Istimewa Yogyakarta 55291
- **Telepon / WhatsApp:** `089682023547` (Novita)
- **Email:** `taskertas@yahoo.co.id`
- **Lini Produk:** Tas kertas (paperbag) ready stock & custom, box/kardus/dos kemasan, dan tas kain spunbond/furing.

## 2. Ringkasan Dataset yang Diekstrak

Berkas hasil ekstraksi yang tersimpan di repositori:
- JSON lengkap terstruktur: [taskainmurah-dody-catalog.json](data/taskainmurah-dody-catalog.json)
- CSV ringkas untuk review: [taskainmurah-dody-catalog.csv](data/taskainmurah-dody-catalog.csv)

| Metrik | Jumlah | Keterangan |
|---|---|---|
| Halaman detail produk diekstrak | 109 | Seluruh URL dari `product-sitemap.xml` |
| Produk unik setelah deduplikasi nama persis | **107** | Menggabungkan duplikat persis `Tb 1 G1` (2 URL) dan `Ap3+ POLKADOT GARIS` (2 URL) dengan mengambil metadata paling lengkap |
| Produk memiliki harga referensi | **106** | Rentang **Rp450** (`DOS KRAFT A`) s.d. **Rp14.500** (`BOX KARTON STR 3`) |
| Produk belum memiliki harga di sumber | **1** | `Tas Kertas A1` (`Rp0`) → diset `active_default = false` / status `staging` menunggu penetapan harga Asisten |
| Produk memiliki dimensi P×L×T | **96** | Diambil langsung dari tabel atribut *Additional information* tiap halaman detail produk |
| Produk memiliki berat (`weight_kg`) | **82** | Diambil langsung dari atribut `Weight` (rentang `0,018 kg` s.d. `2,966 kg`) |
| Produk memiliki URL foto asli (`image_url`) | **52** | Foto JPG/scaled di `taskainmurah.com/wp-content/uploads/...` (serta 1 URL di `grosirtaskertas.com`) |

### Distribusi Kategori Bisnis
1. **Tas Kertas (`87` item unik):** Seri `TB` (`TB 1`–`TB 6`), Seri `AP` (`AP2T`, `AP3T`, `AP3+`, `AP4`, `AP5`), Seri `AS` (`AS 02`–`AS 24`, `AS BUNGA 02`), Seri `ASR` (`ASR 2`, `ASR 3`), serta seri khusus (`Tas Kecil 3`, `Tas Mug`, `Tasku`, `Tas Tutup`, `Brownies L`, `Tas Idul Fitri`).
2. **Box & Kemasan (`16` item):** `Box Parfum`, `Kotak E-Flute`, `Box Pizza`, `KARDUS PIZZA`, `DOS BAKPIA ISI 4/6/10`, `KERANJANG PARCEL L/M/S` *(perbaikan typo sumber `KERANJANG PACEL S`)*, `DOS KRAFT A/B`, `MIKA 5 G1 & G2`, `BOX KARTON STR 1/2/3`. *(Catatan review: `Box Pizza` dan `KARDUS PIZZA` sama-sama berharga Rp2.950 dan dapat ditinjau pengelola master apakah varian berbeda atau duplikat.)*
3. **Spunbond / Furing (`4` item):** `FURING 5 POLOS`, `FURING 6 POLOS`, `FURING DOS NASI`, `FURING SERUT`.

## 3. Batasan Data Publik & Aturan Pemakaian

- Website publik WooCommerce hanya menampilkan label `instock`, **bukan angka saldo fisik gudang**. Karena itu, pengisian saldo awal pada seeder wajib dicatat sebagai saldo simulasi awal (`SALDO-AWAL-REAL`) atau diverifikasi melalui **Stock Opname** saat pemakaian operasional nyata.
- Foto `*-scaled-1.jpg` pada WordPress umumnya berdimensi hingga `2560px`, sedangkan `MasterController::save()` membatasi foto maksimal `2400 × 2400 px`. Saat mengunduh foto ke `storage/app/private/product-photos/` lewat `app:fetch-product-photos`, resize gambar ke maks `1600px` dengan GD agar aman di katalog web dan PDF A4.
