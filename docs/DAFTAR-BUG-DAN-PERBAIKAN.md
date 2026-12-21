# Bug dan perbaikan ISCP

| Area | Gejala awal | Penyebab | Perbaikan dan pemeriksaan |
|---|---|---|---|
| Fungsional · Penghitungan BOM | SPK memakai pecahan lembar untuk hasil standar, misalnya 32,4 lembar. | Semua bahan memakai pembulatan ke 0,001. | Rekomendasi untuk lembar, buah dan pcs membulatkan ke satuan utuh. Uji lama diperbarui agar mengharapkan 33 lembar. Ketelitian bahan timbang diuji terpisah. |
| Integrasi · Custom | Pesanan yang cocok masih memerlukan pemilihan BOM manual. | Produk acuan dan standar spesifikasi belum tersimpan. | Pencocokan memakai enam atribut dari kesepakatan. Acuan berbeda harus ditinjau. Kesamaan lebih dari satu BOM dan data kosong mengarah ke pilihan manual. |
| Integrasi · Persediaan | Stok di formulir SPK terlihat tersedia meski sudah diperlukan SPK lain. | Formulir membaca saldo fisik dikurangi alokasi formal saja. | Rencana mengurangi komitmen SPK aktif yang belum diserahkan. Pengadaan menghitung kebutuhan saat SPK terbit melalui tabel kebutuhan yang sama. |
| Fungsional · Penyimpanan Custom | Percobaan Chrome pertama menerima HTTP 500 setelah menambah pilihan acuan. | Impor kelas validasi `Rule` belum ada di controller Penjualan. | Impor ditambahkan. Uji POST Laravel dan alur Chrome yang sama lulus. |
| Regresi · Satuan manual | Pembatasan awal menolak realisasi rencana bahan yang memakai potongan lembar. | Ketentuan pembulatan rekomendasi ikut diberlakukan pada entri manual lembar. | Perhitungan rekomendasi tetap bulat. Entri manual potongan lembar menerima tiga desimal. Uji lama dengan kebutuhan pecahan tetap lulus. |
| Integritas lampiran | Mengirim ulang bukti kesepakatan dengan token sama dapat meninggalkan file baru tanpa transaksi terkait. | HTTP menyimpan upload sebelum layanan memeriksa token. | Upload yang tidak dipakai baris kesepakatan dibersihkan. Regresi mengirim ulang bukti dan desain serta memeriksa jumlah file dan izin pratinjau. |
| Infrastruktur · Katalon | Tidak ada hasil suite Katalon. | Runtime Studio/KRE belum ditemukan di lokasi instalasi yang diperiksa. | Proyek, launcher dan panduan GUI tersedia. Struktur dan sintaks diverifikasi. Status runtime **Blocked**. |
