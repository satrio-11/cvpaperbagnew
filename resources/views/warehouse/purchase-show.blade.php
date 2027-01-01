
@extends('layouts.app')
@section('title','Detail pengadaan')
@section('content')
@php
    $poRemaining = $purchase->lines->sum(fn ($l) => max(0, (float) $l->quantity - (float) $l->accepted));
    $poDueAlert = App\Support\DeadlineAlert::forDate($purchase->expected_date, ! in_array($purchase->status, App\Models\PurchaseOrder::OPEN_SENT, true) || $poRemaining <= 0, 'Tiba');
@endphp
<a class="back-link" href="{{ route('purchases.index',Illuminate\Support\Arr::only((array) request('list'),['q','status','page'])) }}"><x-icon name="arrow"/>Kembali ke pengadaan</a><div class="page-heading"><div><div class="detail-title"><h1>{{ $purchase->number }}</h1><x-badge :value="$purchase->label"/>@if($poDueAlert)<x-badge :value="$poDueAlert['text']" :tone="$poDueAlert['tone']"/>@endif</div><p>{{ $purchase->supplier->name }} · Perkiraan tiba {{ $purchase->expected_date->translatedFormat('d M Y') }}</p></div>
@can('purchase.financial')
@if($purchase->status === 'supplier' || in_array($purchase->status,App\Models\PurchaseOrder::RELEASED,true))
<a class="btn btn-outline" href="{{ route('documents.show',['purchase',$purchase->id]) }}" target="_blank"><x-icon name="print"/>Cetak PO</a>
@endif
@endcan
</div><div class="detail-layout"><div class="detail-stack"><section class="form-panel"><dl class="detail-overview">
@can('purchase.financial')
<div><dt>Total nilai PO</dt><dd>{{ App\Support\Format::money($purchase->total) }}</dd></div>
@endcan
<div><dt>Kanal pengiriman</dt><dd>{{ $purchase->channel }}</dd></div><div><dt>Waktu penerbitan</dt><dd>{{ $purchase->sent_at ? \Carbon\Carbon::parse($purchase->sent_at)->format('d/m/Y H:i') : 'Belum diterbitkan' }}</dd></div></dl>
@can('purchase.financial')
<p class="inline-note section-gap">Kebutuhan: {{ $purchase->reason }}</p>
@endcan

@if($purchase->workOrder)
    @if(auth()->user()->can('production.view') && auth()->user()->can('work.read', $purchase->workOrder))
        <a class="btn-link section-gap" href="{{ route('production.show',$purchase->workOrder) }}"><x-icon name="link"/>{{ $purchase->workOrder->number }}</a>
    @else
        <p class="subtext section-gap">SPK terkait {{ $purchase->workOrder->number }}</p>
    @endif
@elseif(($relatedWorks ?? collect())->isNotEmpty())
    <div class="section-gap">
        <span class="subtext">Kebutuhan SPK terkait:</span>
        @foreach($relatedWorks as $rw)
            @if(auth()->user()->can('production.view') && auth()->user()->can('work.read', $rw))
                <a class="btn-link" href="{{ route('production.show', $rw) }}"><x-icon name="link"/>{{ $rw->number }}</a>
            @else
                <span class="badge badge-gray">{{ $rw->number }}</span>
            @endif
        @endforeach
    </div>
@endif</section><section class="panel"><div class="panel-header"><h2>Bahan & pemenuhan</h2></div><div class="table-wrap"><table><thead><tr><th>Bahan</th><th class="text-right">Dipesan</th><th class="text-right">Diterima baik</th><th class="text-right">Belum terpenuhi</th>
@can('purchase.financial')
<th class="text-right">Harga satuan</th>
@endcan
</tr></thead><tbody>
@foreach($purchase->lines as $line)<tr><td>
@can('warehouse.view')
<a class="document-link" href="{{ route('inventory.show',$line->item) }}">{{ $line->item->name }}</a>
@else
<strong>{{ $line->item->name }}</strong>
@endcan
<span class="subtext">{{ $line->item->unit }}</span></td><td class="text-right">{{ App\Support\Format::qty($line->quantity) }}</td><td class="text-right">{{ App\Support\Format::qty($line->accepted) }}</td><td class="text-right"><strong>{{ App\Support\Format::qty($line->quantity-$line->accepted) }}</strong></td>
@can('purchase.financial')
<td class="text-right">{{ App\Support\Format::money($line->unit_price) }}</td>
@endcan
</tr>
@endforeach</tbody></table></div></section>
@foreach($purchase->lines as $line)<section class="form-panel"><h2>Penerimaan {{ $line->item->name }}</h2>
@forelse($line->receipts as $receipt)<div class="inline-note section-gap"><strong>{{ $receipt->number }}</strong> · {{ $receipt->created_at->format('d/m/Y H:i') }}
@if($receipt->reference)<p>Dokumen supplier {{ $receipt->reference }}</p>@endif
<p>Lolos {{ App\Support\Format::qty($receipt->accepted) }} · Ditolak {{ App\Support\Format::qty($receipt->rejected) }} · Diretur {{ App\Support\Format::qty($receipt->returned) }} {{ $line->item->unit }}</p>
@if($receipt->rejection_reason)<p>Alasan ditolak: {{ $receipt->rejection_reason }}</p>@endif
@if($receipt->notes && $receipt->notes !== $receipt->rejection_reason)<p>{{ $receipt->notes }}</p>@endif
@if($receipt->proof_path)<a class="btn-link" href="{{ route('purchases.receipt.proof',$receipt) }}"><x-icon name="download"/>Unduh bukti penerimaan</a>@endif
@can('warehouse.execute')
@if($receipt->rejected > $receipt->returned)<details class="accordion section-gap"><summary>Catat retur barang ditolak</summary><form class="accordion-content compact-form" method="post" action="{{ route('purchases.return',$receipt) }}" data-confirm="Konfirmasi barang ditolak benar-benar dikembalikan ke supplier?"><x-token/><x-field label="Jumlah dikembalikan" name="quantity" type="number" step="0.001" min="0.001" :max="$receipt->rejected-$receipt->returned" :value="$receipt->rejected-$receipt->returned" :required="true"/><x-field label="Alasan / tanggapan supplier" name="reason" :required="true"/><button class="btn btn-primary full-width">Simpan retur supplier</button></form></details>
@endif
@endcan</div>
@empty<p class="muted section-gap"><small>Belum ada barang datang.</small></p>
@endforelse
@can('warehouse.execute')
@if(in_array($purchase->status,['ordered','partial']) && $line->accepted<$line->quantity)
    <details class="accordion section-gap" open><summary>Catat penerimaan dan pemeriksaan</summary>
        <form method="post" enctype="multipart/form-data" action="{{ route('purchases.receive',$line) }}" class="accordion-content compact-form" data-receipt-form data-confirm="Konfirmasi jumlah sesuai barang fisik yang telah diperiksa?">
            <x-token/>
            <x-field :label="'Jumlah lolos ('.$line->item->unit.')'" name="accepted" :input-id="'accepted-'.$line->id" type="number" step="0.001" min="0" :max="$line->quantity-$line->accepted" value="0" :required="true"/>
            <x-field :label="'Jumlah ditolak ('.$line->item->unit.')'" name="rejected" :input-id="'rejected-'.$line->id" type="number" step="0.001" min="0" :max="$line->quantity-$line->accepted" value="0" :required="true"/>
            <div class="full-width"><x-field label="Alasan penolakan (wajib jika ada yang ditolak)" name="rejection_reason" :input-id="'rejection-'.$line->id" minlength="5"/></div>
            <x-field label="Nomor surat jalan / nota supplier (opsional)" name="reference" :input-id="'supplier-reference-'.$line->id"/>
            <x-field label="Bukti dokumen (opsional)" name="proof" :input-id="'receipt-proof-'.$line->id" type="file" accept=".jpg,.jpeg,.png,.pdf"/>
            <div class="full-width"><x-field label="Catatan tambahan (opsional)" name="notes" :input-id="'receipt-note-'.$line->id" type="textarea"/></div>
            <button class="btn btn-primary full-width">Konfirmasi penerimaan</button>
        </form>
    </details>
@endif
@endcan</section>
@endforeach

@can('purchase.financial')
<section class="panel"><div class="panel-header"><h2>Riwayat pengadaan</h2></div><div class="panel-body"><x-timeline :events="$events"/></div></section>
@endcan
</div><aside class="detail-stack">@if($purchase->status === 'supplier')<section class="action-panel"><p>Asisten Pimpinan dapat mencetak PO, mengirimkannya kepada supplier, lalu mencatat pengirimannya di sini.</p></section>@endif
@if(auth()->user()->can('purchase.approve') && in_array($purchase->status,App\Models\PurchaseOrder::AWAITING_APPROVAL,true))
<form class="form-panel" method="post" action="{{ route('purchases.action',[$purchase,'review']) }}">
    <x-token/>
    <h3>Tinjau permintaan pengadaan</h3>
    @if($purchase->workOrder)
    <p class="inline-note section-gap">SPK {{ $purchase->workOrder->number }} · Tenggat {{ $purchase->workOrder->due_date->format('d/m/Y') }} · Prioritas {{ $purchase->workOrder->priority === 'high' ? 'tinggi' : 'normal' }}</p>
    @endif
    <div class="section-gap"><x-field label="Catatan keputusan" name="reason" type="textarea" :required="true"/></div>
    <div class="heading-actions section-gap">
        <button class="btn btn-primary" name="decision" value="accept">Setujui permintaan</button>
        <button class="btn btn-danger" name="decision" value="reject">Tolak permintaan</button>
    </div>
</form>
@endif
@can('purchase.communicate')
@if(in_array($purchase->status,['requested','approval','verified','supplier','ordered','partial','completed'],true))
<form class="form-panel" method="post" action="{{ route('purchases.action',[$purchase,'contact']) }}">
    <x-token/><h3>{{ $purchase->status === 'supplier' ? 'Kirim PO ke supplier' : 'Catatan komunikasi supplier' }}</h3>
    <p class="subtext">{{ $purchase->supplier->name }} @if($purchase->supplier->phone) · {{ $purchase->supplier->phone }} @endif</p>
    <div class="section-gap">
        <x-field label="Kanal komunikasi" name="channel">
            <select id="channel" name="channel">
                @foreach(['WhatsApp','Email','Telepon','Tatap muka'] as $channel)
                <option @selected($purchase->channel === $channel)>{{ $channel }}</option>
                @endforeach
            </select>
        </x-field>
        <x-field label="Nama kontak supplier (opsional)" name="contact"/>
        <x-field label="Ringkasan atau referensi komunikasi" name="notes" type="textarea"/>
    </div>
    <div class="heading-actions section-gap">
        @if($purchase->status === 'supplier')
        <button class="btn btn-primary" name="intent" value="dispatch">Konfirmasi PO sudah dikirim</button>
        @endif
        <button class="btn btn-outline" name="intent" value="note">Simpan komunikasi</button>
    </div>
</form>
@endif
@endcan
@can('warehouse.manage')
@if(in_array($purchase->status,['ordered','partial']))<details class="accordion"><summary>Tutup sisa kewajiban PO</summary><form class="accordion-content" method="post" action="{{ route('purchases.action',[$purchase,'close']) }}" data-confirm="Tutup sisa PO dengan alasan ini? Riwayat penerimaan tetap tersimpan."><x-token/><x-field label="Alasan penutupan yang disepakati" name="reason" type="textarea" :required="true"/><button class="btn btn-danger btn-block">Tutup sisa PO</button></form></details>
@endif
@endcan 
@if($purchase->closing_reason && auth()->user()->can('purchase.financial'))<section class="form-panel"><h3>{{ $purchase->status === 'rejected' ? 'Alasan penolakan' : 'Alasan penutupan' }}</h3><p class="muted section-gap"><small>{{ $purchase->closing_reason }}</small></p></section>
@endif</aside></div>
@endsection
