# Aturan, usulan, dan pertanyaan SOP tim

Tanggal 26 Desember 2026. Dasar arahan dosen: [ringkasan transkripsi](CATATAN-DOSEN.md). Baseline kode: [analisis](AUDIT-INTEGRASI-TIM.md).

## Teramati pada sumber

- Dosen meminta bukti pengambilan/penerimaan, desain yang disepakati, jadwal lintas bagian, konfirmasi perpindahan fisik dan simulasi pada satu database.
- Dosen meminta QC mengikuti praktik perusahaan; tidak menetapkan penggantian semua QC menjadi final-only.
- Kode sudah memisahkan pembayaran, reservasi dan pengeluaran fisik; Custom mempunyai versi kesepakatan, BOM/rekomendasi dan QC/rework. Penerimaan hasil oleh Gudang dibatasi hasil lolos final.
- Default DP Custom 50% pada demo/kebijakan; itu bukan bukti kebijakan komersial permanen. Ready Stock harus lunas sebelum pengesahan/pengeluaran menurut baseline.
- Snapshot publik memuat nama, kategori, harga referensi dan URL gambar. Tidak memuat kuantitas stok gudang yang terverifikasi.

## Usulan implementasi yang perlu divalidasi

| Topik | Usulan kerja sementara | Pertanyaan perusahaan/dosen |
|---|---|---|
| Bukti pickup | Otorisasi pengambilan dari Penjualan, lalu lembar serah terima bertanda tangan. | Format, pejabat, penerima pengganti/kuasa, bukti alternatif yang diterima? |
| Persetujuan desain | Cetak desain+spesifikasi+jadwal versi aktif dan unggah bukti persetujuan. | Tanda tangan basah/scan atau persetujuan kanal eksternal apa yang dianggap sah? Siapa memverifikasi? |
| Transfer internal | Akun penerima Produksi mengonfirmasi jumlah fisik; bukti manual sesuai SOP bila tidak memakai akun. | Siapa yang mengambil/mengantar? Apakah setiap batch perlu tanda tangan, foto atau cukup audit akun? |
| Jadwal | Manual oleh Kepala Produksi dengan validasi resource/kapasitas; slot tentatif sebelum SPK. | Mesin/lini/kelompok kerja sebenarnya, jam kerja, libur, kapasitas paralel dan masa berlaku slot? |
| Bahan | Kebutuhan final sebelum SPK; tenggat dari mulai dikurangi buffer. | Buffer persiapan, lead time supplier, unit/conversion, BOM/yield/waste asli dan produksi batch parsial? |
| QC | Pertahankan tahap baseline dan final wajib sambil mencocokkan SOP. | Nama/urutan tahap, inspeksi per batch/harian/akhir, toleransi cacat, rework dan otorisasi scrap? |
| Hasil | Produksi mengajukan, Gudang memeriksa dan menerima fisik. | Lokasi hasil, packing, parsial/reject, tanda tangan, pengembalian sisa dan penanganan selisih? |
| Supplier | Referensi bukti eksternal atau pengecualian berizin dengan bukti internal. | Nomor SJ/nota wajib di kejadian apa, siapa menyetujui pengecualian, retur/penggantian/refund? |
| Data katalog | Staging lalu verifikasi sebelum aktif; foto lokal jika diizinkan. | SKU resmi, unit, harga berlaku, izin foto dan apakah box/furing/karton masuk cakupan produksi atau hanya penjualan? |
| Persediaan | Opname disahkan sebagai ledger saldo awal; status belum diverifikasi sampai selesai. | Saldo per item/lokasi/tanggal, siapa pemeriksa dan aturan koreksi? |
| Harga dan pembayaran | Pertahankan Admin Penjualan sebagai pencatat/verifikator, Asisten sebagai pencatat kebijakan harga. | Batas diskon, DP, refund, siapa menetapkan harga dan bukti otorisasi penugasannya? |
| Pengiriman | Pengeluaran dan penerimaan terpisah; bukti per kejadian. | Apakah boleh penerimaan sebagian dalam satu SJ; siapa menangani gagal antar/selisih/bukti terlambat? |

Sebelum jawaban tersedia, tampilkan parameter demonstrasi sebagai simulasi, simpan draf, dan blok hanya tindakan yang memerlukan prasyarat sah. Jangan mengarang identitas penandatangan, saldo, tanggal penerimaan, bukti historis atau nilai BOM. Jangan menambahkan syarat tanda tangan/foto pada setiap log internal tanpa kebutuhan SOP.
