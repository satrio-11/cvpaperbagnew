
@props(['value'=>null,'tone'=>null])
@php
$text=$value ?? trim($slot);
$resolved=$tone ?? (match(true) {
    in_array($text,['Selesai','Lunas','Terverifikasi','Terkonfirmasi','Diterima','Dikembalikan','DP diterima','Siap diserahkan','Siap serah hasil','Tersedia','Aktif','Hasil diterima Gudang'])=>'green',
    in_array($text,['Dibatalkan','Ditolak','Permintaan ditolak','Stok habis'])=>'red',
    str_starts_with($text,'Menunggu ') || in_array($text,['Perlu perbaikan','Revisi ditinjau','Diterima sebagian'])=>'yellow',
    in_array($text,['Draf','Nonaktif','Ditutup'])=>'gray',
    default=>'blue',
});
@endphp
<span {{ $attributes->class(['badge','badge-'.$resolved]) }}><span class="badge-dot"></span>{{ $text }}</span>
