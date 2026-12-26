
@extends('layouts.app')
@section('title','Kartu stok')
@section('content')
<a class="back-link" href="{{ route('inventory.index',Illuminate\Support\Arr::only((array) request('list'),['kind','q','filter','page'])) }}"><x-icon name="arrow"/>Kembali ke persediaan</a>
<div class="page-heading"><div><h1>{{ $item->name }}</h1><p>{{ $item->code }} · {{ $item->unit }} · {{ $item->location }}</p></div><x-badge :value="\App\Models\Item::STOCK_LABELS[$item->stock_state]"/></div>
<div class="metric-row"><div class="metric"><small>Tersedia</small><strong @class(['text-red'=>in_array($item->stock_state,['empty','low'])])>{{ App\Support\Format::qty($item->available) }} <small>{{ $item->unit }}</small></strong></div><div class="metric"><small>Stok fisik layak</small><strong>{{ App\Support\Format::qty($item->stock) }}</strong></div><div class="metric"><small>Dialokasikan</small><strong>{{ App\Support\Format::qty($item->reserved) }}</strong></div></div>
@if($purchasePlan)
    <section class="panel section-gap" id="rencana-pasokan">
        <div class="panel-header">
            <div><h2>Rekomendasi pembelian</h2><p>{{ $purchasePlan['suggested'] > 0 ? 'Ajukan '.App\Support\Format::qty($purchasePlan['suggested']).' '.$item->unit : 'Saran pengajuan tambahan 0 '.$item->unit }}</p></div>
            @if($purchasePlan['suggested'] > 0 && auth()->user()->can('purchase.request'))
                <a class="btn btn-primary" href="{{ route('purchases.create',['item_id'=>$item->id,'recommendation'=>1]) }}">Ajukan pembelian</a>
            @endif
        </div>
        <div class="panel-body">
            @foreach(['demand'=>'Sisa kebutuhan SPK','ordered'=>'Sisa PO yang sudah dikirim','pending'=>'Pengajuan aktif sebelum PO dikirim','projection'=>'Proyeksi setelah PO diterima dan kebutuhan SPK dipenuhi'] as $key=>$label)
                <div class="summary-row"><span>{{ $label }}</span><strong>{{ App\Support\Format::qty($purchasePlan[$key]) }} {{ $item->unit }}</strong></div>
            @endforeach
            @if($purchasePlan['shortage'] > 0)<div class="summary-row"><span>Kekurangan SPK dari stok saat ini</span><strong>{{ App\Support\Format::qty($purchasePlan['shortage']) }} {{ $item->unit }}</strong></div>@endif
            @if($purchasePlan['deadline_gap'] > 0 || $purchasePlan['overdue'] > 0)
                <div class="alert alert-warning section-gap"><x-icon name="clock"/><span>
                    @if($purchasePlan['deadline_gap'] > 0)Pasokan kurang {{ App\Support\Format::qty($purchasePlan['deadline_gap']) }} {{ $item->unit }} pada tenggat SPK. @endif
                    @if($purchasePlan['overdue'] > 0)PO terlambat {{ App\Support\Format::qty($purchasePlan['overdue']) }} {{ $item->unit }}. @endif
                    Tindak lanjuti jadwal kedatangan.
                </span></div>
            @endif
            @if($item->target == 0)<p class="inline-note section-gap">Atur target stok. Saran memakai kebutuhan SPK dan batas minimum yang tercatat.</p>@endif
            @if($purchasePlan['purchases']->isNotEmpty())
                <div class="heading-actions section-gap">
                    @foreach($purchasePlan['purchases'] as $purchase)
                        @can('purchase.read',$purchase)<a class="btn btn-outline btn-sm" href="{{ route('purchases.show',$purchase) }}">{{ $purchase->number }}</a>@endcan
                    @endforeach
                </div>
            @endif
        </div>
    </section>
@endif
<div class="detail-layout"><section class="panel"><div class="panel-header"><div><h2>Kartu stok</h2><p>Mutasi fisik tidak dapat dihapus. Koreksi melalui transaksi tercatat.</p></div></div><div class="table-wrap"><table><thead><tr><th>Tanggal</th><th>Jenis / referensi</th><th>Masuk / keluar</th><th>Saldo setelah</th><th>Pencatat</th></tr></thead><tbody>
@forelse($movements as $move)<tr><td>{{ $move->created_at->format('d/m/Y') }}<span class="subtext">{{ $move->created_at->format('H:i') }}</span></td><td><strong>{{ $move->type }}</strong>
@if(preg_match('/^(SO|SPK|PO|SJ)-/',$move->reference))<a class="subtext document-link" href="{{ route('references.show',$move->reference) }}">{{ $move->reference }}</a>
@else<span class="subtext">{{ $move->reference }}</span>
@endif<span class="subtext">{{ $move->notes }}</span></td><td class="{{ $move->quantity>0 ? 'text-green':'text-red' }}">{{ $move->quantity>0 ? '+':'' }}{{ App\Support\Format::qty($move->quantity) }}</td><td>{{ App\Support\Format::qty($move->balance_after) }}</td><td>{{ $move->creator->name }}</td></tr>
@empty<tr><td colspan="5"><x-empty title="Belum ada mutasi fisik" description="Catat saldo awal melalui opname atau terima barang dari transaksi sumber."/></td></tr>
@endforelse</tbody></table></div>{{ $movements->links() }}</section><aside class="detail-stack">
@can('warehouse.manage')<details class="accordion"><summary>Saldo awal / stock opname</summary><form method="post" action="{{ route('inventory.action',[$item,'adjust']) }}" class="accordion-content" data-confirm="Validasi hasil hitung fisik dan catat koreksi stok?"><x-token/><input type="hidden" name="baseline" value="{{ $item->stock }}"><p class="inline-note" style="margin-bottom:17px">Saldo acuan {{ App\Support\Format::qty($item->stock) }} {{ $item->unit }}. Jika berubah sebelum disimpan, hitung ulang.</p><x-field label="Hasil hitung fisik layak" name="counted" type="number" step="0.001" min="0" :required="true"/><x-field label="Alasan & referensi penghitungan" name="reason" type="textarea" :required="true"/><button class="btn btn-primary btn-block">Validasi penyesuaian</button></form></details>
@if($item->kind !== 'custom')
    <button type="button" class="btn btn-outline" data-dialog-open="ubah-batas-stok" aria-haspopup="dialog">{{ $item->target == 0 ? 'Atur target stok' : 'Ubah minimum dan target stok' }}</button>
    <x-dialog id="ubah-batas-stok" title="Minimum dan target stok">
        <form method="post" action="{{ route('inventory.action',[$item,'limits']) }}">
            <x-token/><input type="hidden" name="_dialog" value="ubah-batas-stok">
            <div class="form-grid">
            <x-field :label="'Batas minimum ('.$item->unit.')'" name="minimum" type="number" :step="$item->kind === 'material' ? '0.001' : '1'" min="0" :value="$item->minimum" :required="true"/>
            <x-field :label="'Target stok ('.$item->unit.')'" name="target" type="number" :step="$item->kind === 'material' ? '0.001' : '1'" min="0" :value="$item->target" :required="true"/>
            </div>
            @if(old('_dialog') === 'ubah-batas-stok') @error('operation')<p class="field-error">{{ $message }}</p>@enderror @endif
            <x-dialog-actions><button class="btn btn-primary">Simpan batas stok</button></x-dialog-actions>
        </form>
    </x-dialog>
@endif
@if($item->kind==='product')<details class="accordion" open><summary>Permintaan Restock</summary><p class="inline-note" style="margin:0 16px 15px">Pasokan terencana {{ $plan['planned'] }} pcs; pesanan menunggu {{ $plan['waiting'] }} pcs; saran {{ $plan['suggested'] }} pcs.</p><form method="post" action="{{ route('inventory.action',[$item,'restock']) }}" class="accordion-content"><x-token/><x-field label="Jumlah produksi (pcs)" name="quantity" type="number" min="1" :value="max(1,$plan['suggested'])" :required="true"/><x-field label="Alasan kebutuhan" name="reason" value="Pengisian stok produk standar" :required="true"/><button class="btn btn-primary btn-block">Kirim kebutuhan produksi</button></form></details>
@endif
@endcan 
@can('production.manage')
@if($item->kind==='product')<a class="btn btn-outline" href="{{ route('bom.edit',$item) }}"><x-icon name="clipboard"/>Atur BOM standar</a>
@endif
@endcan<section class="form-panel"><h3>Informasi item</h3>
<div class="summary-row"><span>Kategori</span><strong>{{ $item->category ?? ($item->kind === 'material' ? 'Bahan Baku' : 'Tas Kertas') }}</strong></div>
@if($item->weight_kg)<div class="summary-row"><span>Berat satuan</span><strong>{{ App\Support\Format::qty($item->weight_kg) }} kg</strong></div>@endif
@can('hpp.view')<div class="summary-row"><span>Biaya standar / HPP</span><strong>{{ App\Support\Format::money($item->cost_price ?? 0) }}</strong></div>@endcan
@if($item->kind !== 'custom')
    <div class="summary-row"><span>Batas minimum</span><strong>{{ App\Support\Format::qty($item->minimum) }} {{ $item->unit }}</strong></div>
    <div class="summary-row"><span>Target stok</span><strong>{{ App\Support\Format::qty($item->target) }} {{ $item->unit }}</strong></div>
@endif
@if($item->kind === 'material')<div class="summary-row"><span>Supplier utama</span><strong>{{ $item->supplier?->name ?? 'Belum ditetapkan' }}</strong></div>@endif
<p class="inline-note">Stok tersedia adalah stok fisik layak dikurangi alokasi.</p></section></aside></div>
@endsection
