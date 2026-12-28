# Pengujian manual ISCP

1. Dari folder proyek, gunakan terminal Laragon dengan PHP dan SQLite aktif. Jalankan `composer install` jika dependensi belum tersedia.
2. Jalankan server uji berikut di PowerShell. Biarkan terminal terbuka selama pengujian.

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File scripts/Start-AutomatedTests.ps1 -Port 8010
```

3. Buka [penanda server uji](http://127.0.0.1:8010/__iscp-test). Pastikan muncul `ISCP_AUTOMATED_TEST` sebelum mengubah data. Setiap peluncuran menyiapkan SQLite dan lampiran terpisah. Hindari memakai database kerja.
4. Buka [aplikasi lokal](http://127.0.0.1:8010) dengan [akun demo](../PANDUAN-DEMO.md#akun-demo-lokal). Gunakan profil browser berbeda untuk setiap peran yang aktif bersamaan.
5. Salin [matriks manual](MATRIKS-MANUAL.md) untuk masing-masing penguji dan putaran. Gunakan nama seperti `2026-12-28-andi-01.md` agar hasil tim tidak saling tertimpa. Siapkan kondisi awal tiap kasus dan ikuti [urutan QC](../QC-TIGA-TITIK.md).
6. Catat hasil aktual dan nomor transaksi. Pilih **Lulus** jika sesuai, **Gagal** jika berbeda, atau **Terhambat** jika langkah tidak bisa diselesaikan. Biarkan **Belum diuji** untuk kasus yang belum dicoba. Untuk kegagalan, sertakan langkah reproduksi dan tangkapan layar tanpa data sensitif.
7. Simpan bukti sebelum menghentikan server dengan Ctrl+C. Catat uji ulang pada salinan baru.

## Pemeriksaan tambahan untuk pengembang

[Regresi Laravel dan browser](../PANDUAN-JALANKAN-TIM.md#pengujian-yang-aman) dan [riwayat hasil otomatis](../HASIL-PENGUJIAN.md) tersedia terpisah.
