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
<p><strong>SPK {{ $document->workOrder->number }}</strong> · {{ $document->workOrder->productionRequest->item->name }}</p><p>Diajukan {{ $document->creator->name }} · {{ $document->created_at->format('d/m/Y H:i') }}<br>Jumlah hasil baik: {{ $document->quantity }} pcs · Belum diterima Gudang: {{ $document->remaining }} pcs</p><p>{{ $document->notes }}</p><table><thead><tr><th>Penerimaan fisik</th><th>Petugas Gudang</th><th>Jumlah</th><th>Catatan</th></tr></thead><tbody>@foreach($document->receipts as $receipt)<tr><td>{{ $receipt->created_at->format('d/m/Y H:i') }}</td><td>{{ $receipt->receiver->name }}</td><td>{{ $receipt->quantity }} pcs</td><td>{{ $receipt->notes }}</td></tr>@endforeach</tbody></table><div class="signatures"><div>Penyerah Produksi<strong>{{ $document->creator->name }}</strong></div><div>Penerima Gudang<strong>________________</strong></div></div>
@elseif($kind === 'transfer')
<p><strong>SPK {{ $document->workOrder->number }}</strong> · {{ $document->label }}</p>
<p>Disiapkan: {{ $document->creator->name }} · {{ $document->created_at->format('d/m/Y H:i') }}<br>Keluar: {{ $document->issuer?->name ?? 'Belum keluar' }} · {{ $document->issued_at?->format('d/m/Y H:i') ?? '—' }}</p>
<table><thead><tr><th>Bahan</th><th>Satuan</th><th>Disiapkan</th><th>Keluar</th><th>Diterima</th><th>Selisih transit</th><th>Sisa transit</th></tr></thead><tbody>
@foreach($document->lines as $line)<tr><td>{{ $line->requirement->item->name }}</td><td>{{ $line->requirement->item->unit }}</td><td>{{ App\Support\Format::qty($line->quantity) }}</td><td>{{ App\Support\Format::qty($document->issued_at ? $line->quantity : 0) }}</td><td>{{ App\Support\Format::qty($line->accepted) }}</td><td>{{ App\Support\Format::qty($line->discrepancy_quantity) }}</td><td>{{ App\Support\Format::qty($document->issued_at ? $line->remaining : 0) }}</td></tr>@endforeach
</tbody></table>
@foreach($document->lines as $line)
    @foreach($line->receipts as $receipt)<p>Diterima {{ $receipt->receiver->name }} · {{ $receipt->created_at->format('d/m/Y H:i') }} · {{ App\Support\Format::qty($receipt->quantity) }} {{ $line->requirement->item->unit }} · {{ $receipt->notes }}</p>@endforeach
    @if((float) $line->discrepancy_quantity > 0)
        <p><strong>Selisih transit diselesaikan:</strong> {{ $line->resolver?->name ?? '—' }} · {{ $line->discrepancy_resolved_at?->format('d/m/Y H:i') ?? '—' }} · {{ App\Support\Format::qty($line->discrepancy_quantity) }} {{ $line->requirement->item->unit }} ({{ $line->discrepancy_label }}) · {{ $line->discrepancy_reason }}</p>
    @endif
@endforeach
<p>{{ $document->notes }}</p>
<div class="signatures"><div>Penyerah Gudang<strong>{{ $document->issuer?->name ?? '________________' }}</strong></div><div>Penerima Produksi<strong>________________</strong></div></div>
@elseif($kind === 'return')
<p><strong>SPK {{ $document->workOrder->number }}</strong> · {{ $document->workOrder->productionRequest->item->name }} · {{ $document->label }}</p>
<p>Diajukan: {{ $document->creator->name }} · {{ $document->created_at->format('d/m/Y H:i') }}</p>
<table><thead><tr><th>Bahan</th><th>Satuan</th><th>Diajukan kembali</th><th>Diterima Gudang</th><th>Menunggu terima</th></tr></thead><tbody>
@foreach($document->lines as $line)<tr><td>{{ $line->requirement->item->name }}</td><td>{{ $line->requirement->item->unit }}</td><td>{{ App\Support\Format::qty($line->quantity) }}</td><td>{{ App\Support\Format::qty($line->received) }}</td><td>{{ App\Support\Format::qty($line->remaining) }}</td></tr>@endforeach
</tbody></table>
@foreach($document->lines as $line)
    @foreach($line->receipts as $receipt)<p>Diterima Gudang {{ $receipt->receiver->name }} · {{ $receipt->created_at->format('d/m/Y H:i') }} · {{ App\Support\Format::qty($receipt->quantity) }} {{ $line->requirement->item->unit }} · {{ $receipt->notes }}</p>@endforeach
@endforeach
<p>{{ $document->notes }}</p>
<div class="signatures"><div>Penyerah Produksi<strong>{{ $document->creator->name }}</strong></div><div>Penerima Gudang<strong>________________</strong></div></div>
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
@if($kind === 'agreement')<p>Total termasuk ongkir: <strong>{{ App\Support\Format::money($document->total) }}</strong><br>DP minimum: {{ App\Support\Format::money($document->confirmation_amount) }} · Sisa tagihan saat cetak: {{ App\Support\Format::money($document->outstanding) }}<br>Target selesai: {{ $document->due_date->format('d/m/Y') }}</p><p>Perubahan desain, jumlah, spesifikasi atau jadwal yang memengaruhi kesepakatan memerlukan persetujuan versi baru. Tanggal persetujuan: __________________</p>@endif
@if($kind !== 'pickup')
<div class="signatures"><div>Petugas Penjualan<strong>{{ auth()->user()->name }}</strong></div><div>Pelanggan yang menyetujui<strong>{{ $document->customer_name }}</strong></div></div>
@endif
@endif
@endsection
