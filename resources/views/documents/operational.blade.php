@extends('documents.layout')
@php($authorization = $kind === 'pickup' ? $document->printedPickupAuthorization : null)
@section('document-title', ['pickup'=>'Otorisasi pengambilan', 'agreement'=>'Persetujuan desain Custom', 'transfer'=>'Serah terima bahan', 'return'=>'Pengembalian sisa bahan (SRB)', 'output'=>'Serah hasil produksi'][$kind])
@section('document-number', match($kind) {
    'transfer', 'return', 'output' => $document->number,
    'pickup' => $authorization?->data['number'] ?? 'Arsip pesanan '.$document->number,
    default => 'SPD-'.$document->number.'-V'.$document->version,
})
@section('body')
@if($kind === 'output')
@php($outSig = App\Support\SignatureStorage::dataUri($document->ttd_pengirim_path))
@php($lastOutRec = $document->receipts->last())
@php($recSig = App\Support\SignatureStorage::dataUri($lastOutRec?->ttd_penerima_path))
<p><strong>SPK {{ $document->workOrder->number }}</strong> · {{ $document->workOrder->productionRequest->item->name }}</p><p>Diajukan {{ $document->creator->name }} · {{ $document->created_at->format('d/m/Y H:i') }}<br>Jumlah hasil baik: {{ $document->quantity }} pcs · Belum diterima Gudang: {{ $document->remaining }} pcs</p><p>{{ $document->notes }}</p><table><thead><tr><th>Penerimaan fisik</th><th>Petugas Gudang</th><th>Jumlah</th><th>Catatan</th></tr></thead><tbody>@foreach($document->receipts as $receipt)<tr><td>{{ $receipt->created_at->format('d/m/Y H:i') }}</td><td>{{ $receipt->receiver->name }}</td><td>{{ $receipt->quantity }} pcs</td><td>{{ $receipt->notes }}</td></tr>@endforeach</tbody></table><div class="signatures"><div>Penyerah Produksi<span class="sig-slot">@if($outSig)<img src="{{ $outSig }}" alt="Tanda tangan Penyerah Produksi">@endif</span><strong>{{ $document->creator->name }}</strong><span>{{ $document->created_at->format('d/m/Y H:i') }} WIB</span></div><div>Penerima Gudang<span class="sig-slot">@if($recSig)<img src="{{ $recSig }}" alt="Tanda tangan Penerima Gudang">@endif</span><strong>{{ $lastOutRec?->receiver->name ?? '________________' }}</strong>@if($lastOutRec)<span>{{ $lastOutRec->created_at->format('d/m/Y H:i') }} WIB</span>@endif</div></div>
@elseif($kind === 'transfer')
@php($stbOutSig = App\Support\SignatureStorage::dataUri($document->ttd_pengirim_path))
@php($lastStbRec = $document->lines->flatMap->receipts->sortBy('id')->last())
@php($stbInSig = App\Support\SignatureStorage::dataUri($lastStbRec?->ttd_penerima_path))
<div class="meta">
    <div>
        <span class="label">Penerima Produksi</span>
        <strong>{{ $document->workOrder->operator?->name ?? 'Operator Produksi' }}</strong>
        <span class="muted">SPK: {{ $document->workOrder->number }} · {{ $document->workOrder->productionRequest?->item?->name ?? 'Produksi' }}<br>Status: {{ $document->label }}</span>
    </div>
    <div>
        <span class="label">Penyerah Gudang</span>
        <strong>{{ $document->issuer?->name ?? $document->creator->name }}</strong>
        <span class="muted">Disiapkan: {{ ($document->created_at ?? now())->format('d/m/Y H:i') }}<br>Keluar: {{ $document->issued_at ? $document->issued_at->format('d/m/Y H:i').' WIB' : 'Belum keluar' }}</span>
    </div>
</div>
<table><thead><tr><th>Bahan</th><th>Satuan</th><th>Disiapkan</th><th>Keluar</th><th>Diterima</th><th>Selisih transit</th><th>Sisa transit</th></tr></thead><tbody>
@foreach($document->lines as $line)<tr><td>{{ $line->requirement->item->name }}</td><td>{{ $line->requirement->item->unit }}</td><td>{{ App\Support\Format::qty($line->quantity) }}</td><td>{{ App\Support\Format::qty($document->issued_at ? $line->quantity : 0) }}</td><td>{{ App\Support\Format::qty($line->accepted) }}</td><td>{{ App\Support\Format::qty($line->discrepancy_quantity) }}</td><td>{{ App\Support\Format::qty($document->issued_at ? $line->remaining : 0) }}</td></tr>@endforeach
</tbody></table>
@foreach($document->lines as $line)
    @foreach($line->receipts as $receipt)<p>Diterima {{ $receipt->receiver->name }} · {{ $receipt->created_at->format('d/m/Y H:i') }} · {{ App\Support\Format::qty($receipt->quantity) }} {{ $line->requirement->item->unit }} · {{ $receipt->notes }}</p>@endforeach
    @if((float) $line->discrepancy_quantity > 0)
        <p><strong>Selisih transit diselesaikan:</strong> {{ $line->resolver?->name ?? '—' }} · {{ $line->discrepancy_resolved_at?->format('d/m/Y H:i') ?? '—' }} · {{ App\Support\Format::qty($line->discrepancy_quantity) }} {{ $line->requirement->item->unit }} ({{ $line->discrepancy_label }}) · {{ $line->discrepancy_reason }}</p>
    @endif
@endforeach
<div class="note">{{ $document->notes ?: 'Fisik bahan baku diperiksa dan diserahterimakan antara Gudang dan Produksi.' }}</div>
<div class="signatures"><div>Penyerah Gudang<span class="sig-slot">@if($stbOutSig)<img src="{{ $stbOutSig }}" alt="Tanda tangan Penyerah Gudang">@endif</span><strong>{{ $document->issuer?->name ?? '________________' }}</strong>@if($document->issued_at)<span>{{ $document->issued_at->format('d/m/Y H:i') }} WIB</span>@endif</div><div>Penerima Produksi<span class="sig-slot">@if($stbInSig)<img src="{{ $stbInSig }}" alt="Tanda tangan Penerima Produksi">@endif</span><strong>{{ $lastStbRec?->receiver->name ?? '________________' }}</strong>@if($lastStbRec)<span>{{ $lastStbRec->created_at->format('d/m/Y H:i') }} WIB</span>@endif</div></div>
@elseif($kind === 'return')
@php($srbOutSig = App\Support\SignatureStorage::dataUri($document->ttd_pengirim_path))
@php($lastSrbRec = $document->lines->flatMap->receipts->sortBy('id')->last())
@php($srbInSig = App\Support\SignatureStorage::dataUri($lastSrbRec?->ttd_penerima_path))
<p><strong>SPK {{ $document->workOrder->number }}</strong> · {{ $document->workOrder->productionRequest->item->name }} · {{ $document->label }}</p>
<p>Diajukan: {{ $document->creator->name }} · {{ $document->created_at->format('d/m/Y H:i') }}</p>
<table><thead><tr><th>Bahan</th><th>Satuan</th><th>Diajukan kembali</th><th>Diterima Gudang</th><th>Menunggu terima</th></tr></thead><tbody>
@foreach($document->lines as $line)<tr><td>{{ $line->requirement->item->name }}</td><td>{{ $line->requirement->item->unit }}</td><td>{{ App\Support\Format::qty($line->quantity) }}</td><td>{{ App\Support\Format::qty($line->received) }}</td><td>{{ App\Support\Format::qty($line->remaining) }}</td></tr>@endforeach
</tbody></table>
@foreach($document->lines as $line)
    @foreach($line->receipts as $receipt)<p>Diterima Gudang {{ $receipt->receiver->name }} · {{ $receipt->created_at->format('d/m/Y H:i') }} · {{ App\Support\Format::qty($receipt->quantity) }} {{ $line->requirement->item->unit }} · {{ $receipt->notes }}</p>@endforeach
@endforeach
<p>{{ $document->notes }}</p>
<div class="signatures"><div>Penyerah Produksi<span class="sig-slot">@if($srbOutSig)<img src="{{ $srbOutSig }}" alt="Tanda tangan Pengaju Produksi">@endif</span><strong>{{ $document->creator->name }}</strong><span>{{ $document->created_at->format('d/m/Y H:i') }} WIB</span></div><div>Penerima Gudang<span class="sig-slot">@if($srbInSig)<img src="{{ $srbInSig }}" alt="Tanda tangan Penerima Gudang">@endif</span><strong>{{ $lastSrbRec?->receiver->name ?? '________________' }}</strong>@if($lastSrbRec)<span>{{ $lastSrbRec->created_at->format('d/m/Y H:i') }} WIB</span>@endif</div></div>
@else
<p><strong>Pesanan {{ $document->number }}</strong> · {{ $document->customer_name }} · Versi {{ $document->version }}</p>
<p>{{ $document->address }}</p>
@if($kind === 'pickup')
@if($authorization)
<p>Tanggal terbit: {{ $authorization->created_at->format('d/m/Y H:i') }} WIB<br>Admin Penjualan penerbit: {{ $authorization->data['issuer_name'] }}</p>
@else
<p>Arsip historis. Tanggal terbit dan identitas penerbit tidak tercatat.</p>
@endif
<div class="note">LUNAS · Dokumen ini memberi otorisasi pengambilan, bukan bukti barang sudah diterima. Gudang memeriksa sisa alokasi saat penyerahan. Tidak berlaku bila pesanan dibatalkan atau tidak lagi lunas.</div>
@if($document->status==='completed')<p><strong>ARSIP · Pesanan telah selesai. Cetak ulang tidak memberikan otorisasi barang tambahan.</strong></p>@endif
@else
<div class="note">{{ $document->current_agreement ? 'Referensi versi yang kesepakatannya telah dicatat. Bukti asli tersimpan terpisah.' : 'DRAF UNTUK PERSETUJUAN · Tanda tangani lalu serahkan bukti kepada Penjualan.' }}</div>
@if($designImage)<img src="{{ $designImage }}" alt="Desain versi {{ $document->version }}" style="display:block;max-width:100%;max-height:350px;margin:20px auto;object-fit:contain">@else<p>Desain: {{ $document->draft_design_path ? 'Lihat lampiran PDF desain yang terpisah.' : 'Belum diunggah. Dokumen belum lengkap untuk persetujuan desain.' }}</p>@endif
<table><tbody>@foreach($document->specification ?? [] as $key=>$value)<tr><th>{{ ['material'=>'Bahan','grammage'=>'Gramatur (gsm)','dimensions'=>'Ukuran','print'=>'Cetak','handle'=>'Tali','finishing'=>'Finishing'][$key] ?? $key }}</th><td>{{ $value }}</td></tr>@endforeach</tbody></table>
@endif
<table><thead><tr><th>Produk</th><th>Jumlah</th>@if($kind === 'pickup')<th>Sudah keluar</th><th>Sisa otorisasi</th>@else<th>Harga</th><th>Subtotal</th>@endif</tr></thead><tbody>
@foreach($document->lines as $line)<tr><td>{{ $line->name }}</td><td>{{ $line->quantity }} pcs</td>@if($kind === 'pickup')<td>{{ $line->delivered }} pcs</td><td>{{ max(0,min($line->quantity-$line->delivered,$line->reservation?->quantity ?? 0)) }} pcs</td>@else<td>{{ App\Support\Format::money($line->unit_price) }}</td><td>{{ App\Support\Format::money($line->quantity*$line->unit_price) }}</td>@endif</tr>@endforeach
</tbody></table>
@if($kind === 'agreement')<p>Total termasuk ongkir: <strong>{{ App\Support\Format::money($document->total) }}</strong><br>DP minimum: {{ App\Support\Format::money($document->confirmation_amount) }} · Sisa tagihan saat cetak: {{ App\Support\Format::money($document->outstanding) }}<br>Target selesai: {{ $document->due_date?->format('d/m/Y') ?? 'Belum ditentukan' }}</p><p>Perubahan desain, jumlah, spesifikasi atau jadwal yang memengaruhi kesepakatan memerlukan persetujuan versi baru. Tanggal persetujuan: __________________</p>@endif
@if($kind !== 'pickup')
<div class="signatures"><div>Petugas Penjualan<span class="sig-slot"></span><strong>{{ auth()->user()->name }}</strong></div><div>Pelanggan yang menyepakati<span class="sig-slot"></span><strong>{{ $document->customer_name }}</strong></div></div>
@else
@php($lastPickup = $document->shipments->last())
@php($pickupGudangSig = App\Support\SignatureStorage::dataUri($lastPickup?->ttd_gudang_path))
@php($pickupRecSig = App\Support\SignatureStorage::dataUri($lastPickup?->ttd_penerima_path))
<div class="signatures">
    <div>Penerbit Penjualan<span class="sig-slot"></span><strong>{{ $authorization->data['issuer_name'] ?? auth()->user()->name }}</strong>@if($authorization)<span>{{ $authorization->created_at->format('d/m/Y H:i') }} WIB</span>@endif</div>
    <div>Petugas Gudang<span class="sig-slot">@if($pickupGudangSig)<img src="{{ $pickupGudangSig }}" alt="Tanda tangan Petugas Gudang">@endif</span><strong>{{ $lastPickup?->creator?->name ?? '________________' }}</strong>@if($lastPickup?->waktu_kirim)<span>{{ $lastPickup->waktu_kirim->format('d/m/Y H:i') }} WIB</span>@endif</div>
    <div>Pengambil / Pelanggan<span class="sig-slot">@if($pickupRecSig)<img src="{{ $pickupRecSig }}" alt="Tanda tangan Pengambil">@endif</span><strong>{{ $lastPickup?->diterima_oleh ?? $document->customer_name }}</strong>@if($lastPickup?->waktu_diterima)<span>{{ $lastPickup->waktu_diterima->format('d/m/Y H:i') }} WIB</span>@endif</div>
</div>
@endif
@endif
@endsection
