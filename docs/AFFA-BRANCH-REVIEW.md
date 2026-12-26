# Review branch affa dan pengembangan tim

## Identitas dan lingkup

- Repository: [satrio-11/cvpaperbagnew](https://github.com/satrio-11/cvpaperbagnew).
- Branch hasil: `affa`, sudah tersedia di [origin/affa](https://github.com/satrio-11/cvpaperbagnew/tree/affa) dan menjadi upstream lokal.
- Lokal awal: `main`, `4afbac710afbd2a85e67386b6442a7d569a1036c`, bersih.
- Basis `affa`: `origin/main` yang sudah di-fetch, SHA `5561ea2ac8da9c35446144ba9cf3c025ce43d88f`.
- Perbedaan remote terbaru yang sudah disertakan sebagai basis: satu file `docs/ISCP_PERT12_FINAL_2026-12-22.drawio`. Tidak ada perubahan source aplikasi antara kedua SHA tersebut.
- Lingkup sekarang mencakup implementasi katalog/verifikasi, jadwal bersama, dokumen dan penerimaan fisik dua pihak, log harian/QC, tampilan, tiga migrasi additive dan pengujian. [Hasil aktual serta batasnya](AFFA-HASIL-PENGEMBANGAN.md). Diagram Draw.io teman tetap dipertahankan; ERD/schema diperbarui dari database demo terpisah.
- Commit hasil dan status push harus diperiksa dari Git, bukan dari teks rencana ini. SHA commit yang memuat dokumen ini tidak dapat dicantumkan di dalam dirinya sendiri. Laporan akhir pekerjaan menyampaikan hasil push dan verifikasi remote.

Branch mengisolasi source. Branch tidak mengisolasi database atau storage; pengembangan berikutnya memerlukan database dev/test sendiri dan port sendiri bila dua checkout dijalankan bersamaan.

## Riwayat push awal: berhasil

Commit artefak utama: `db1a04d` (`docs: audit lecturer feedback and prepare affa development prompt`). Percobaan pertama ditolak HTTP 403 karena akun `affa54` belum mempunyai izin tulis. Setelah pengguna menyatakan akses sudah diberikan, push ulang `git push -u origin HEAD:refs/heads/affa` berhasil membuat branch remote. Verifikasi `git ls-remote --heads origin affa` menunjukkan SHA `73b46de32d1275831d230a80d38e751ff0725eae`, sama dengan HEAD lokal saat push tersebut. Upstream lokal sekarang `origin/affa`; working tree bersih.

Catatan status ini diperbarui pada commit dokumentasi berikutnya. Gunakan perintah berikut dari branch `affa` untuk memeriksa atau mengunggah pembaruan selanjutnya:

```powershell
git branch --show-current
git push -u origin HEAD:refs/heads/affa
git rev-parse HEAD
git ls-remote --heads origin affa
git status --short --branch
```

Pastikan SHA lokal sama dengan hasil `ls-remote`. Jika remote `affa` diperbarui orang lain, fetch dan review lebih dulu; jangan force-push. Tetap gunakan refspec eksplisit untuk membatasi push ke `affa`. Tidak ada push atau merge ke `main` maupun branch teman.

## Berkas untuk dipakai

| Berkas | Kegunaan |
|---|---|
| `AFFA-AUDIT.md` | Gap nyata source, prioritas, saran UI dan kriteria penerimaan. |
| `AFFA-CATATAN-DOSEN.md` | Ringkasan transkripsi dan pemisahan arahan dosen dari usulan tim. |
| `AFFA-SOP-AND-ASSUMPTIONS.md` | Aturan yang teramati dan pertanyaan perusahaan. |
| `AFFA-CATALOG-IMPORT.md` | Kualitas data, mapping dan batas snapshot. |
| `data/taskainmurah-catalog.snapshot.json` / `.csv` | 109 referensi produk nyata; belum diimpor sebagai master operasional. |
| `../scripts/Export-AffaCatalog.ps1` | Mengambil ulang listing publik; tidak menyentuh database. |
| `PROMPT_CODEX_ISCP_AFFA.txt` | Prompt lengkap untuk menjalankan pengembangan berikutnya, termasuk migrasi, fitur, UI, tes, dokumentasi dan push hanya affa. |

## Pemeriksaan pada pekerjaan analisis

Tabel berikut merupakan riwayat sebelum implementasi. Hasil terbaru: 76 tes / 1.190 asersi, 72 Blade, browser lintas peran dan fitur affa, lima uji konkurensi SQLite serta migrasi/rollback/restore. Bukti tersedia di [affa-test-results](affa-test-results/) dan rincian di [laporan implementasi](AFFA-HASIL-PENGEMBANGAN.md). MySQL/LAN fisik/Katalon belum diuji ulang. Status commit terakhir diperiksa melalui `git log -1` dan kesamaan SHA remote.

| Pemeriksaan | Status / batas |
|---|---|
| HTML katalog | Enam halaman HTTP 200, jumlah 21/21/21/21/21/4, total 109 unik. |
| Metadata katalog | 108 harga, 1 null, 109 URL gambar; satu kelompok nama sama tetap dipertahankan. |
| Data operasional | Tidak ada import DB atau penetapan saldo, BOM, satuan/SKU asli. |
| Parser PowerShell dan konsistensi JSON/CSV | Diperiksa sebelum commit; rincian hasil pada output validasi pekerjaan. |
| Sintaks JavaScript existing | `node --check public/assets/app.js` berhasil; tidak ada perubahan JavaScript. |
| Laravel / browser / PDF / migrasi / MySQL / SQLite / Katalon / LAN | Belum dijalankan ulang. `vendor/autoload.php` belum tersedia. Angka pada laporan 21 Desember adalah historis. Tidak ada perubahan fitur yang dinyatakan lulus pada sesi ini. |
| Screenshot UI baru | Belum dibuat; rekomendasi berdasarkan source, bukan audit visual runtime. |

## Membandingkan pekerjaan teman nanti

Ambil branch teman yang disebutkan kelompok melalui fetch, kemudian baca diff dan bukti pengujiannya. Jangan memilih pemenang dari nama commit, jumlah baris atau jumlah fitur yang diklaim.

```powershell
git fetch origin
git log --oneline --decorate origin/affa -8
git diff --stat 5561ea2ac8da9c35446144ba9cf3c025ce43d88f...origin/affa
git diff --check 5561ea2ac8da9c35446144ba9cf3c025ce43d88f...origin/affa
git diff origin/main...origin/affa
git ls-remote --heads origin affa
```

Untuk branch teman bernama `nama-branch-teman` (ganti placeholder), gunakan:

```powershell
git merge-base origin/affa origin/nama-branch-teman
git diff --stat origin/affa...origin/nama-branch-teman
git diff --stat origin/nama-branch-teman...origin/affa
git diff origin/nama-branch-teman origin/affa -- app resources database routes tests
```

Diff tiga titik memperlihatkan perubahan satu sisi sejak common ancestor; dua arah diperlukan untuk menilai kontribusi masing-masing. Diff dua titik membandingkan isi akhir. Gunakan SHA basis tetap di atas bila `main` sudah bergerak. Implementasi affa sekarang dapat dibandingkan; penilaian terhadap branch teman tetap menunggu nama branch, kode dan bukti pengujiannya.

| Aspek penilaian | Bukti yang diminta sebelum memilih/menggabungkan |
|---|---|
| Kesesuaian dosen | Pemetaan D-01–D-15 dan alur demo nyata dengan bukti barang/desain/jadwal. |
| Integritas kuantitas | Ledger, reservasi, transit, penerimaan, retry dan concurrency; tidak ada saldo ganda/negatif. |
| Keamanan dan peran | Pengujian endpoint/dokumen/lampiran, akun penerima asli dan pembatasan informasi finansial. |
| Katalog nyata | Provenance, handling nilai kosong/varian, import idempotent, stok fisik hasil opname. |
| UI yang mudah dipakai | Tugas per peran, langkah berikutnya jelas, screenshot dan interaksi pada beberapa ukuran. |
| Kompatibilitas | Migrasi data lama, rollback/restore uji, histori bukti dan harga tetap dapat dibaca. |
| Pengujian | Hasil baru beserta artefak; bedakan test gagal, tidak dijalankan dan lulus. |
| Perawatan | Komponen/service existing digunakan, dokumentasi sesuai implementasi dan kode mudah ditelusuri. |

Potensi konflik pengembangan berikutnya ada pada `app/Services/{Sales,Production,Warehouse}.php`, controller dan model terkait, `routes/web.php`, migrasi baru, komponen/layout/CSS, tests dan diagram/laporan. Kerjakan fitur per commit; jangan menyalin seluruh file teman untuk menutupi konflik. Jika kedua branch memiliki migrasi, periksa urutan, nama, backfill dan aturan lama sebelum menjalankan.

Tidak ada merge, rebase atau force-push yang diperlukan untuk menyerahkan analisis ini. Keputusan penggabungan dibuat kelompok setelah kode dan bukti dari kedua branch tersedia.
