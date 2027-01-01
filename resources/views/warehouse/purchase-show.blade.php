
@extends('layouts.app')
@section('title','Detail pengadaan')
@section('content')
@php
    $poRemaining = $purchase->lines->sum(fn ($l) => max(0, (float) $l->quantity - (float) $l->accepted));
    $canReceive = auth()->user()->can('warehouse.execute') && in_array($purchase->status, ['ordered', 'partial'], true);
    $receipts = $purchase->lines->flatMap(fn ($l) => $l->receipts->each(fn ($r) => $r->setRelation('purchaseLine', $l)))->sortByDesc('id')->values();
    $poDueAlert = App\Support\DeadlineAlert::forDate($purchase->expected_date, ! in_array($purchase->status, App\Models\PurchaseOrder::OPEN_SENT, true) || $poRemaining <= 0, 'Tiba');
@endphp
@if(auth()->user()->can('purchase.financial'))
<a class="back-link" href="{{ route('purchases.index',Illuminate\Support\Arr::only((array) request('list'),['q','status','page'])) }}"><x-icon name="arrow"/>Kembali ke pengadaan</a>
@else
<a class="back-link" href="{{ route('warehouse.tasks', ['group' => 'in', 'tab' => 'pembelian']) }}"><x-icon name="arrow"/>Kembali ke barang masuk</a>
@endif
<div class="page-heading"><div><div class="detail-title"><h1>{{ $purchase->number }}</h1><x-badge :value="$purchase->label"/>@if($poDueAlert)<x-badge :value="$poDueAlert['text']" :tone="$poDueAlert['tone']"/>@endif</div><p>{{ $purchase->supplier->name }} · Perkiraan tiba {{ $purchase->expected_date->translatedFormat('d M Y') }}</p></div>
@can('purchase.financial')
@if($purchase->status === 'supplier' || in_array($purchase->status,App\Models\PurchaseOrder::RELEASED,true))
<a class="btn btn-outline" href="{{ route('documents.show',['purchase',$purchase->id]) }}" target="_blank"><x-icon name="print"/>Cetak PO</a>
@endif
@endcan
</div><div class="detail-layout"><div class="detail-stack">
@can('purchase.financial')
<section class="form-panel"><dl class="detail-overview">
<div><dt>Total nilai PO</dt><dd>{{ App\Support\Format::money($purchase->total) }}</dd></div>
<div><dt>Kanal pengiriman</dt><dd>{{ $purchase->channel }}</dd></div><div><dt>Waktu penerbitan</dt><dd>{{ $purchase->sent_at ? \Carbon\Carbon::parse($purchase->sent_at)->format('d/m/Y H:i') : 'Belum diterbitkan' }}</dd></div></dl>
<p class="inline-note section-gap">Kebutuhan: {{ $purchase->reason }}</p>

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
@endif</section>
@endcan
<section class="panel"><div class="panel-header"><h2>Bahan yang dipesan</h2></div><div class="table-wrap"><table><thead><tr><th>Bahan</th><th class="text-right">Dipesan</th><th class="text-right">Diterima baik</th><th class="text-right">Belum terpenuhi</th>
@can('purchase.financial')
<th class="text-right">Harga satuan</th>
@endcan
@if($canReceive)<th class="text-right">Aksi</th>@endif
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
@if($canReceive)<td class="text-right">@if($line->accepted < $line->quantity)<button type="button" class="btn btn-primary btn-sm" data-dialog-open="dialog-terima-{{ $line->id }}">Konfirmasi penerimaan</button>@else<x-badge value="Lengkap" tone="green"/>@endif</td>@endif
</tr>
@endforeach</tbody></table></div></section>
<section class="panel"><div class="panel-header"><h2>Riwayat penerimaan</h2></div><div class="table-wrap"><table class="wh-compact-table">
    <thead><tr><th>Penerimaan</th><th>Bahan</th><th class="text-right">Lolos</th><th class="text-right">Ditolak</th><th>Diterima oleh</th><th class="text-right">Aksi</th></tr></thead>
    <tbody>
    @forelse($receipts as $receipt)
        @php($canReturnSupplier = auth()->user()->can('warehouse.execute') && $receipt->rejected > $receipt->returned)
        <tr>
            <td><strong>{{ $receipt->number }}</strong>@if($receipt->reference)<span class="subtext">Surat supplier {{ $receipt->reference }}</span>@endif</td>
            <td>{{ $receipt->purchaseLine->item->name }}@if($receipt->notes && $receipt->notes !== $receipt->rejection_reason)<span class="subtext">{{ $receipt->notes }}</span>@endif</td>
            <td class="text-right tabular-nums">{{ App\Support\Format::qty($receipt->accepted) }} {{ $receipt->purchaseLine->item->unit }}</td>
            <td class="text-right tabular-nums">{{ App\Support\Format::qty($receipt->rejected) }}@if($receipt->rejection_reason)<span class="subtext">{{ $receipt->rejection_reason }}</span>@endif @if($receipt->returned > 0)<span class="subtext">{{ App\Support\Format::qty($receipt->returned) }} sudah dikembalikan</span>@endif</td>
            <td>{{ $receipt->receiver?->name ?? '—' }}<span class="subtext">{{ $receipt->created_at->translatedFormat('d M Y H:i') }}</span></td>
            <td class="text-right"><div class="table-actions" style="justify-content:flex-end;flex-wrap:nowrap">
                @if($receipt->proof_path)<a class="btn btn-outline btn-sm" href="{{ route('purchases.receipt.proof', [$receipt, 'preview' => 1]) }}" target="_blank" rel="noopener">Bukti</a>@endif
                @if($canReturnSupplier)<button type="button" class="btn btn-outline btn-sm" data-dialog-open="dialog-retur-supplier-{{ $receipt->id }}">Kembalikan</button>@endif
            </div></td>
        </tr>
    @empty
        <tr><td colspan="6"><x-empty title="Belum ada penerimaan" description="Barang yang sudah diterima Gudang tampil di sini."/></td></tr>
    @endforelse
    </tbody>
</table></div></section>

@can('warehouse.execute')
    @foreach($receipts->filter(fn ($r) => $r->rejected > $r->returned) as $receipt)
        @php($returnDialog = 'dialog-retur-supplier-'.$receipt->id)
        <x-dialog :id="$returnDialog" title="Kembalikan barang ditolak" class="dialog-payment">
            <form class="payment-modal-form" method="post" action="{{ route('purchases.return', $receipt) }}">
                <x-token/>
                <input type="hidden" name="_dialog" value="{{ $returnDialog }}">
                <x-field :label="'Jumlah dikembalikan ('.$receipt->purchaseLine->item->unit.')'" name="quantity" :input-id="'retur-jumlah-'.$receipt->id" type="number" step="0.001" min="0.001" :max="$receipt->rejected - $receipt->returned" :value="$receipt->rejected - $receipt->returned" :dialog="$returnDialog" :required="true"/>
                <x-field label="Alasan atau tanggapan supplier" name="reason" :input-id="'retur-alasan-'.$receipt->id" minlength="5" :dialog="$returnDialog" :required="true"/>
                <x-dialog-actions><button class="btn btn-primary">Simpan pengembalian</button></x-dialog-actions>
            </form>
        </x-dialog>
    @endforeach
@endcan

@if($canReceive)
    @foreach($purchase->lines->filter(fn ($l) => $l->accepted < $l->quantity) as $line)
        @php($receiveDialog = 'dialog-terima-'.$line->id)
        @php($openQty = round($line->quantity - $line->accepted, 3))
        <x-dialog :id="$receiveDialog" :title="'Terima pembelian · '.$line->item->name" class="dialog-payment">
            <form class="payment-modal-form" method="post" enctype="multipart/form-data" action="{{ route('purchases.receive', $line) }}" data-receipt-form data-proof-form="purchase-receipt" data-sample-url="{{ route('purchases.receipt.sample-proof', $line) }}" data-order-number="{{ $purchase->number }}">
                <x-token/>
                <input type="hidden" name="_dialog" value="{{ $receiveDialog }}">
                <input type="hidden" name="use_sample_proof" value="0" data-use-sample-proof>
                <div class="form-grid">
                    <x-field :label="'Jumlah lolos ('.$line->item->unit.')'" name="accepted" :input-id="'accepted-'.$line->id" type="number" step="0.001" min="0" :max="$openQty" :value="$openQty" :dialog="$receiveDialog" :required="true"/>
                    <x-field :label="'Jumlah ditolak ('.$line->item->unit.')'" name="rejected" :input-id="'rejected-'.$line->id" type="number" step="0.001" min="0" :max="$openQty" value="0" :dialog="$receiveDialog" :required="true"/>
                </div>
                <x-field label="Alasan ditolak" name="rejection_reason" :input-id="'rejection-'.$line->id" minlength="5" :dialog="$receiveDialog"/>
                <div class="form-grid">
                    <x-field label="Nomor surat supplier (opsional)" name="reference" :input-id="'supplier-reference-'.$line->id" maxlength="150" :dialog="$receiveDialog"/>
                    <x-field label="Catatan (opsional)" name="notes" :input-id="'receipt-note-'.$line->id" maxlength="2000" :dialog="$receiveDialog"/>
                </div>
                <x-proof-field name="proof" :inputId="'receipt-proof-'.$line->id" label="Bukti terima atau surat jalan supplier" :required="true" :sampleEnabled="App\Support\SampleHandoverProof::enabled()" :dialog="$receiveDialog" alt="Pratinjau bukti terima pembelian"/>
                <x-dialog-actions><button class="btn btn-primary">Konfirmasi penerimaan</button></x-dialog-actions>
            </form>
        </x-dialog>
    @endforeach
@endif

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
