
@extends('layouts.app')
@section('title','Detail pengadaan')
@section('content')
<a class="back-link" href="{{ route('purchases.index') }}"><x-icon name="arrow"/>Kembali ke pengadaan</a><div class="page-heading"><div><div class="detail-title"><h1>{{ $purchase->number }}</h1><x-badge :value="$purchase->label"/></div><p>{{ $purchase->supplier->name }} · Perkiraan tiba {{ $purchase->expected_date->translatedFormat('d M Y') }}</p></div>
@can('purchase.financial')
<a class="btn btn-outline" href="{{ route('documents.show',['purchase',$purchase->id]) }}" target="_blank"><x-icon name="print"/>Cetak PO</a>
@endcan
</div><div class="detail-layout"><div class="detail-stack"><section class="form-panel"><dl class="detail-overview">
@can('purchase.financial')
<div><dt>Total nilai PO</dt><dd>{{ App\Support\Format::money($purchase->total) }}</dd></div>
@endcan
<div><dt>Kanal pengiriman</dt><dd>{{ $purchase->channel }}</dd></div><div><dt>Waktu penerbitan</dt><dd>{{ $purchase->sent_at ? \Carbon\Carbon::parse($purchase->sent_at)->format('d/m/Y H:i') : 'Belum diterbitkan' }}</dd></div></dl>
@can('purchase.financial')
<p class="inline-note section-gap">Kebutuhan: {{ $purchase->reason }}</p>
@endcan

@if($purchase->workOrder)<a class="btn-link section-gap" href="{{ route('production.show',$purchase->workOrder) }}"><x-icon name="link"/>{{ $purchase->workOrder->number }}</a>
@endif</section><section class="panel"><div class="panel-header"><h2>Bahan & pemenuhan</h2></div><div class="table-wrap"><table><thead><tr><th>Bahan</th><th>Dipesan</th><th>Lolos diterima</th><th>Sisa kewajiban</th>
@can('purchase.financial')
<th>Harga satuan</th>
@endcan
</tr></thead><tbody>
@foreach($purchase->lines as $line)<tr><td><a class="document-link" href="{{ route('inventory.show',$line->item) }}">{{ $line->item->name }}</a><span class="subtext">{{ $line->item->unit }}</span></td><td>{{ App\Support\Format::qty($line->quantity) }}</td><td>{{ App\Support\Format::qty($line->accepted) }}</td><td><strong>{{ App\Support\Format::qty($line->quantity-$line->accepted) }}</strong></td>
@can('purchase.financial')
<td>{{ App\Support\Format::money($line->unit_price) }}</td>
@endcan
</tr>
@endforeach</tbody></table></div></section>
@foreach($purchase->lines as $line)<section class="form-panel"><h2>{{ $line->item->name }}</h2>
@forelse($line->receipts as $receipt)<div class="inline-note section-gap"><strong>{{ $receipt->reference }}</strong> · {{ $receipt->created_at->format('d/m/Y H:i') }}<p>Lolos {{ App\Support\Format::qty($receipt->accepted) }} · Ditolak {{ App\Support\Format::qty($receipt->rejected) }} · Diretur {{ App\Support\Format::qty($receipt->returned) }} {{ $line->item->unit }}</p><p>{{ $receipt->notes }}</p>
@can('warehouse.execute')
@if($receipt->rejected > $receipt->returned)<details class="accordion section-gap"><summary>Catat retur barang ditolak</summary><form class="accordion-content compact-form" method="post" action="{{ route('purchases.return',$receipt) }}" data-confirm="Konfirmasi barang ditolak benar-benar dikembalikan ke supplier?"><x-token/><x-field label="Jumlah dikembalikan" name="quantity" type="number" step="0.001" min="0.001" :max="$receipt->rejected-$receipt->returned" :value="$receipt->rejected-$receipt->returned" :required="true"/><x-field label="Alasan / tanggapan supplier" name="reason" :required="true"/><button class="btn btn-primary full-width">Simpan retur supplier</button></form></details>
@endif
@endcan</div>
@empty<p class="muted section-gap"><small>Belum ada barang datang.</small></p>
@endforelse
@can('warehouse.execute')
@if(in_array($purchase->status,['ordered','partial']) && $line->accepted<$line->quantity)<details class="accordion section-gap" open><summary>Catat penerimaan & inbound QC</summary><form method="post" action="{{ route('purchases.receive',$line) }}" class="accordion-content compact-form" data-confirm="Konfirmasi barang datang dan hasil pemeriksaan? Hanya bahan lolos yang menambah stok."><x-token/><x-field label="Jumlah lolos" name="accepted" type="number" step="0.001" min="0" :max="$line->quantity-$line->accepted" value="0" :required="true"/><x-field label="Jumlah ditolak" name="rejected" type="number" step="0.001" min="0" :max="$line->quantity-$line->accepted" value="0" :required="true"/><div class="full-width"><x-field label="Nomor dokumen supplier / pengiriman pengganti" name="reference" :required="true"/></div><div class="full-width"><x-field label="Kondisi bahan & catatan pemeriksaan" name="notes" type="textarea" :required="true"/></div><button class="btn btn-primary full-width">Konfirmasi penerimaan</button></form></details>
@endif
@endcan</section>
@endforeach

@can('purchase.financial')
<section class="panel"><div class="panel-header"><h2>Riwayat pengadaan</h2></div><div class="panel-body"><x-timeline :events="$events"/></div></section>
@endcan
</div><aside class="detail-stack"><section class="action-panel"><span class="eyebrow">KEWAJIBAN SUPPLIER</span><h3>{{ $purchase->label }}</h3><p>Barang ditolak tetap menyisakan kewajiban penggantian. Retur barang gagal tidak menaikkan stok layak.</p></section>
@can('settings.manage')
@if($purchase->status==='approval')<form class="form-panel" method="post" action="{{ route('purchases.action',[$purchase,'approve']) }}" data-confirm="Setujui pengecualian nominal dan terbitkan PO ini?"><x-token/><h3>Pengecualian nominal PO</h3><p class="muted section-gap"><small>Nilai pembelian melebihi batas kebijakan. Keputusan ini tercatat atas nama Pimpinan.</small></p><button class="btn btn-primary btn-block section-gap">Setujui & terbitkan PO</button></form>
@endif
@endcan 
@can('warehouse.manage')
@if(in_array($purchase->status,['ordered','partial']))<details class="accordion"><summary>Tutup sisa kewajiban PO</summary><form class="accordion-content" method="post" action="{{ route('purchases.action',[$purchase,'close']) }}" data-confirm="Tutup sisa PO dengan alasan ini? Riwayat penerimaan tetap tersimpan."><x-token/><x-field label="Alasan penutupan yang disepakati" name="reason" type="textarea" :required="true"/><button class="btn btn-danger btn-block">Tutup sisa PO</button></form></details>
@endif
@endcan 
@if($purchase->closing_reason && auth()->user()->can('purchase.financial'))<section class="form-panel"><h3>Alasan penutupan</h3><p class="muted section-gap"><small>{{ $purchase->closing_reason }}</small></p></section>
@endif</aside></div>
@endsection
