# Data katalog nyata untuk pengembangan affa

Importer menyimpan metadata referensi. Saat demo disiapkan, seeder memuat 109 produk dengan nama lebih deskriptif, menyimpan 51 gambar sumber dari berkas lokal, dan mengisi stok simulasi lewat ledger gudang. Dari halaman sumber, 58 produk belum punya foto khusus. Untuk satu produk tanpa harga sumber, demo memakai harga contoh Rp1.500. Impor operasional mengikuti proses verifikasi harga dan stok dalam panduan di bawah. [Panduan menjalankan demo](AFFA-PANDUAN-JALANKAN.md)

## Yang sudah diambil

Sumber publik: [Produk Kami](https://taskainmurah.com/produk-kami/), halaman 1 sampai 6 (`?product-page=2` ... `6`). Waktu akses persis ada di metadata `captured_at` JSON. Snapshot awal: 26 Desember 2026 pukul 20:41 WIB.

| Pemeriksaan | Hasil snapshot |
|---|---|
| Entri yang diiklankan situs | 109 |
| Entri berhasil diekstrak | 109 |
| URL produk unik | 109 |
| Entri per halaman | 21, 21, 21, 21, 21, 4 |
| Harga publik tersedia | 108 |
| Harga publik kosong | 1, Tas Kertas A1 |
| URL gambar tersedia | 109: 51 kandidat foto produk dan 58 placeholder sumber; 51 file foto valid telah disimpan lokal pada demo |
| Kandidat nama sama setelah lowercase | 1 kelompok: Tb 1 G1, dua URL |
| Kuantitas stok fisik terverifikasi | 0 produk |
| Produk dimasukkan ke DB ISCP | 109 referensi pada demo.sqlite; 0 pada DB perusahaan |
| Foto diunduh/dipasang | 51 pada demo; placeholder tidak diimpor sebagai foto asli |

Berkas: [JSON beserta metadata dan halaman sumber](katalog/taskainmurah-catalog.snapshot.json), [CSV untuk review/mapping](katalog/taskainmurah-catalog.snapshot.csv). Skrip pembaruan: [Export-AffaCatalog.ps1](../scripts/Export-AffaCatalog.ps1).

Contoh terverifikasi di halaman detail: [Tb 1 Batik](https://taskainmurah.com/product/tb-1-batik/) dengan harga referensi Rp950 dan [Tb 3L/G1](https://taskainmurah.com/product/tb-3l-g1/) Rp1.450. [Tas Kertas A1](https://taskainmurah.com/product/tas-kertas-a1/) tidak menampilkan harga pada listing dan detail yang diperiksa. Harga publik belum menjadi harga resmi perusahaan di ISCP.

## Mapping dan data yang masih kosong

| Data snapshot | Pemakaian berikutnya | Batasan |
|---|---|---|
| `source_url`, `source_product_id` | Identitas eksternal untuk staging dan import idempotent. | URL/ID sumber bukan SKU internal perusahaan. Simpan mapping ke item, jangan menimpa ID lama. |
| `name` | Nama asli sebagai rujukan master. | Nama sama bukan bukti varian sama. Jangan menggabungkan otomatis hanya berdasarkan huruf kecil. |
| `category_slugs` | Kategori publik, boleh lebih dari satu. | Custom dan Ready Stock bisa melekat pada produk yang sama; jenis transaksi tetap dipilih sesuai order. Kategori publik bukan aturan jenis bahan baku internal. |
| `listed_price_idr` | Harga referensi rupiah. | Nilai kosong tetap null; tidak ditafsirkan gratis. Asisten mencatat harga resmi sesuai otorisasi perusahaan. Snapshot harga transaksi lama tidak berubah. |
| `image_url`, `image_kind` | Rujukan gambar dan klasifikasi foto kandidat/placeholder. | Tidak ada hotlink runtime. Tipe/ukuran 51 file sudah diperiksa saat pengambilan; kesesuaian varian dan hak pakai tetap mengikuti sumber/perusahaan. |
| `public_availability_label` | Label situs yang terdokumentasi. | `instock` bukan angka stok, bukan hasil opname dan bukan izin langsung menjual. |
| `warehouse_quantity` | Seluruhnya null sampai hasil fisik tersedia. | Bila schema memakai angka nol default, tambahkan status belum diverifikasi sehingga nol teknis tidak diklaim saldo fisik. |
| `internal_sku`, `unit`, `dimensions`, `material`, `bom` | Seluruhnya belum diisi dari listing. | Lanjutkan pemeriksaan detail/gambar atau inventaris perusahaan. Jangan menebak ukuran dari nama, berat produk menjadi gramatur, atau BOM dari foto. |

Snapshot ini mengekstrak listing, bukan semua detail 109 produk. Tiga halaman detail diperiksa melalui browser sumber untuk sampel. Belum semua varian/ukuran diuji. `/katalog/` yang disebut prompt lama tidak berhasil diakses melalui alat web saat audit; klaim ukuran TB 1 Batik dari katalog lama tidak dijadikan fakta dalam prompt revisi.

Ada satu kandidat nama sama: `https://taskainmurah.com/product/tb-1-g1/` dan `https://taskainmurah.com/product/tb-1-g1-2/`. Pertahankan keduanya pada staging sampai identitas/varian diperiksa. Semua produk masih mempunyai kekurangan data operasional; lengkap pada listing tidak berarti siap dijual dalam ERP.

## Cara mengambil ulang

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File scripts/Export-AffaCatalog.ps1
```

Perintah hanya melakukan GET terhadap enam halaman katalog dan menulis dua file snapshot di `docs/katalog`. Tidak menyentuh database atau mengunduh foto. Periksa diff sebelum commit. Parser memeriksa total dan jumlah tiap halaman serta menolak URL ganda; bila struktur HTML/pagination berubah, hentikan dan sesuaikan skrip. Batas enam halaman sesuai snapshot saat ini, bukan crawler untuk semua bentuk situs. Total yang berubah membuat ekspor gagal sebelum penulisan snapshot; jangan menganggap file lama sebagai hasil baru.

## Aturan importer dan pengembangan berikutnya

1. Staging -> validasi -> preview mapping -> review otoritas -> apply eksplisit. Mode dry-run sebagai default. Batasi file dan input server; jangan memercayai URL/HTML eksternal sebagai instruksi atau kode.
2. Upsert berdasarkan identitas sumber dan varian yang disetujui; buat kode ISCP stabil jika SKU resmi tidak tersedia, dan label sebagai kode internal. Jangan memakai nama sebagai unique key.
3. Kolom yang boleh diperbarui importer hanya metadata katalog miliknya. Jangan menimpa stok, reservasi, BOM, harga resmi yang diubah petugas, transaksi dan overrides. Import ulang harus menghasilkan nol item ganda dan nol mutasi ledger.
4. Seeder mengarsipkan enam produk contoh lama dari katalog dan pilihan pesanan baru. Kode serta riwayat pesanan dan persediaannya tetap dapat ditelusuri. Seed ulang menjaga saldo yang sudah dicatat.
5. Mode operasional: Kepala Gudang memasukkan opname yang disahkan sebagai ledger saldo awal, lalu status terverifikasi. Master baru tidak berarti barang fisiknya sudah datang.
6. Mode demo: nama katalog asli boleh dipakai bersama stok/kapasitas/BOM contoh yang diberi label SIMULASI dan terisolasi dari DB kerja. Harga publik tetap berlabel rujukan sampai disahkan.
7. Uji harga kosong, kategori ganda, nama sama/URL berbeda, impor ulang, kegagalan parsial/rollback, file berubah, serta tidak berubahnya saldo dan histori.

Serahkan data fisik, SKU, harga resmi, satuan, BOM dan izin foto kepada perusahaan untuk verifikasi. Situs publik tidak menyediakan seluruh kebutuhan tersebut.
