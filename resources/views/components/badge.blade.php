
@props(['value'=>null,'tone'=>null])
@php
$text=$value ?? trim($slot);
$resolved=$tone ?? (match(true) {
    in_array($text,['Selesai','Lunas','Terverifikasi','Terkonfirmasi','Diterima','Diserahkan','Dikembalikan','DP diterima','Siap diserahkan','Siap serah hasil','Tersedia','Aktif','Hasil diterima Gudang','Aman','Diterima Produksi'])=>'green',
    in_array($text,['Dibatalkan','Ditolak','Permintaan ditolak','Stok habis','Habis','Stok rendah','Selisih penerimaan','Kiriman gagal / kembali ke Gudang'])=>'red',
    str_starts_with($text,'Menunggu ') || in_array($text,['Perlu perbaikan','Revisi ditinjau','Diterima sebagian','Batas minimum','Dijadwalkan ulang'])=>'yellow',
    in_array($text,['Draf','Nonaktif','Ditutup','staging'])=>'gray',
    in_array($text,['Berjalan'])=>'purple',
    default=>'blue',
});
@endphp
<span {{ $attributes->class(['badge','badge-'.$resolved]) }}><span class="badge-dot"></span>{{ $text }}</span>
