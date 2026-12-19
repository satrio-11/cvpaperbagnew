
@props(['value'=>null,'tone'=>null])
@php
$text=$value ?? trim($slot);
$resolved=$tone ?? (match(true) {
    in_array($text,['Selesai','Lunas','Terverifikasi','Siap diserahkan','Siap serah hasil','Tersedia','verified','completed'])=>'green',
    in_array($text,['Dibatalkan','Ditolak','Perlu perbaikan','Stok habis','cancelled','rejected'])=>'red',
    in_array($text,['Menunggu pembayaran','Menunggu bahan','Menunggu QC','Menunggu kesepakatan','Diterima sebagian','Menunggu pengecualian'])=>'yellow',
    in_array($text,['Dalam produksi','Diproses','Custom','custom'])=>'purple',
    default=>'blue',
});
@endphp
<span {{ $attributes->class(['badge','badge-'.$resolved]) }}><span class="badge-dot"></span>{{ $text }}</span>
