@extends('layouts.app')
@section('title','Kartu stok')
@section('content')
@php
    $attention = in_array($item->stock_state, ['empty', 'low'], true);
    $specLine = collect([
        $item->code,
        $item->unit,
        $item->material,
        $item->dimensions,
        $item->color,
    ])->filter()->implode(' · ');
@endphp
<a class="back-link" href="{{ route('inventory.index', Illuminate\Support\Arr::only((array) request('list'), ['kind', 'q', 'filter', 'page', 'view'])) }}"><x-icon name="arrow"/>Kembali ke persediaan</a>

<div class="page-heading">
    <div>
        <div class="detail-title">
            <h1>{{ $item->name }}</h1>
            <x-badge :value="\App\Models\Item::STOCK_LABELS[$item->stock_state]"/>
        </div>
        <p>{{ $specLine }}</p>
    </div>
    <div class="heading-actions">
        @can('warehouse.manage')
            <button type="button" class="btn btn-outline" data-dialog-open="dialog-stock-opname" aria-haspopup="dialog">Stock opname</button>
            @if($item->kind !== 'custom')
                <button type="button" class="btn btn-outline" data-dialog-open="ubah-batas-stok" aria-haspopup="dialog">{{ $item->target == 0 ? 'Atur target stok' : 'Ubah batas stok' }}</button>
            @endif
            @if($item->kind === 'product')
                <button type="button" class="btn btn-primary" data-dialog-open="dialog-restock" aria-haspopup="dialog"><x-icon name="plus"/>Ajukan restock</button>
            @endif
        @endcan
        @can('production.manage')
            @if($item->kind === 'product')
                <a class="btn btn-outline" href="{{ route('bom.edit', $item) }}"><x-icon name="clipboard"/>Atur BOM standar</a>
            @endif
        @endcan
    </div>
</div>

<div class="metric-row report-metrics {{ $item->kind !== 'custom' ? 'is-four' : 'is-three' }}">
    <div class="metric">
        <small>Tersedia</small>
        <strong @class(['tabular-nums', 'text-red' => $attention])>{{ App\Support\Format::qty($item->available) }} {{ $item->unit }}</strong>
    </div>
    <div class="metric">
        <small>Stok fisik layak</small>
        <strong class="tabular-nums">{{ App\Support\Format::qty($item->stock) }} {{ $item->unit }}</strong>
    </div>
    <div class="metric">
        <small>Dialokasikan</small>
        <strong class="tabular-nums">{{ App\Support\Format::qty($item->reserved) }} {{ $item->unit }}</strong>
    </div>
    @if($item->kind !== 'custom')
        <div class="metric">
            <small>Minimum / Target</small>
            <strong class="tabular-nums">{{ App\Support\Format::qty($item->minimum) }} / {{ App\Support\Format::qty($item->target) }}</strong>
        </div>
    @endif
</div>

@if($purchasePlan)
    <section class="panel section-gap" id="rencana-pasokan">
        <div class="panel-header">
            <div>
                <h2>Rekomendasi pembelian</h2>
                <p>{{ $purchasePlan['suggested'] > 0 ? 'Ajukan '.App\Support\Format::qty($purchasePlan['suggested']).' '.$item->unit : 'Saran pengajuan tambahan 0 '.$item->unit }}</p>
            </div>
            @if($purchasePlan['suggested'] > 0 && auth()->user()->can('purchase.request'))
                <a class="btn btn-primary btn-sm" href="{{ route('purchases.create', ['item_id' => $item->id, 'recommendation' => 1]) }}">Ajukan pembelian</a>
            @endif
        </div>
        <div class="panel-body">
            @foreach(['demand' => 'Sisa kebutuhan SPK', 'ordered' => 'Sisa PO yang sudah dikirim', 'pending' => 'Pengajuan aktif sebelum PO dikirim', 'projection' => 'Proyeksi setelah PO diterima dan kebutuhan SPK dipenuhi'] as $key => $label)
                <div class="summary-row"><span>{{ $label }}</span><strong>{{ App\Support\Format::qty($purchasePlan[$key]) }} {{ $item->unit }}</strong></div>
            @endforeach
            @if($purchasePlan['shortage'] > 0)
                <div class="summary-row"><span>Kekurangan SPK dari stok saat ini</span><strong class="text-red">{{ App\Support\Format::qty($purchasePlan['shortage']) }} {{ $item->unit }}</strong></div>
            @endif
            @if($purchasePlan['deadline_gap'] > 0 || $purchasePlan['overdue'] > 0)
                <div class="alert alert-warning section-gap"><x-icon name="clock"/><span>
                    @if($purchasePlan['deadline_gap'] > 0)Pasokan kurang {{ App\Support\Format::qty($purchasePlan['deadline_gap']) }} {{ $item->unit }} pada tenggat SPK. @endif
                    @if($purchasePlan['overdue'] > 0)PO terlambat {{ App\Support\Format::qty($purchasePlan['overdue']) }} {{ $item->unit }}. @endif
                    Tindak lanjuti jadwal kedatangan.
                </span></div>
            @endif
            @if($item->target == 0)
                <p class="inline-note section-gap">Atur target stok. Saran memakai kebutuhan SPK dan batas minimum yang tercatat.</p>
            @endif
            @if($purchasePlan['purchases']->isNotEmpty())
                <div class="heading-actions section-gap">
                    @foreach($purchasePlan['purchases'] as $purchase)
                        @can('purchase.read', $purchase)
                            <a class="btn btn-outline btn-sm" href="{{ route('purchases.show', $purchase) }}">{{ $purchase->number }}</a>
                        @endcan
                    @endforeach
                </div>
            @endif
        </div>
    </section>
@endif

<section class="panel section-gap" @if(!$purchasePlan) id="rencana-pasokan" @endif>
    <div class="panel-header">
        <div>
            <h2>Riwayat mutasi stok</h2>
        </div>
        @if($item->kind === 'material')
            <span class="subtext">Supplier: <strong>{{ $item->supplier?->name ?? 'Belum ditetapkan' }}</strong></span>
        @elseif($item->kind === 'product' && ($plan['planned'] > 0 || $plan['waiting'] > 0 || $plan['suggested'] > 0))
            <span class="subtext">Restock terencana: <strong>{{ $plan['planned'] }} pcs</strong> · Menunggu: <strong>{{ $plan['waiting'] }} pcs</strong></span>
        @endif
    </div>
    <div class="table-wrap"><table class="wh-compact-table">
        <thead>
            <tr>
                <th>Tanggal</th>
                <th>Jenis / referensi</th>
                <th class="text-right">Masuk / keluar</th>
                <th class="text-right">Saldo setelah</th>
                <th>Pencatat</th>
            </tr>
        </thead>
        <tbody>
            @forelse($movements as $move)
                <tr>
                    <td class="tabular-nums">{{ $move->created_at->format('d/m/Y') }}<span class="subtext">{{ $move->created_at->format('H:i') }}</span></td>
                    <td>
                        <strong>{{ $move->type }}</strong>
                        @if(preg_match('/^(SO|SPK|PO|SJ|KRM|STB|SRB)-/', $move->reference))
                            @php
                                [$docNumber, $docRest] = explode(' · ', $move->reference, 2) + [1 => null];
                            @endphp
                            <span class="subtext"><a class="document-link" href="{{ route('references.show', $docNumber) }}">{{ $docNumber }}</a>{{ $docRest ? ' · '.$docRest : '' }}</span>
                        @else
                            <span class="subtext">{{ $move->reference }}</span>
                        @endif
                        @if($move->notes)
                            <span class="subtext">{{ $move->notes }}</span>
                        @endif
                    </td>
                    <td class="text-right tabular-nums {{ $move->quantity > 0 ? 'text-green' : 'text-red' }}"><strong>{{ $move->quantity > 0 ? '+' : '' }}{{ App\Support\Format::qty($move->quantity) }}</strong></td>
                    <td class="text-right tabular-nums">{{ App\Support\Format::qty($move->balance_after) }}</td>
                    <td>{{ $move->creator->name }}</td>
                </tr>
            @empty
                <tr><td colspan="5"><x-empty title="Belum ada mutasi fisik" description="Catat saldo awal melalui stock opname atau terima barang dari transaksi sumber."/></td></tr>
            @endforelse
        </tbody>
    </table></div>
    {{ $movements->links() }}
</section>

@can('warehouse.manage')
    <x-dialog id="dialog-stock-opname" title="Saldo awal / stock opname">
        <form method="post" action="{{ route('inventory.action', [$item, 'adjust']) }}" class="form-stack" data-confirm="Validasi hasil hitung fisik dan catat koreksi stok?">
            <x-token/>
            <input type="hidden" name="_dialog" value="dialog-stock-opname">
            <input type="hidden" name="baseline" value="{{ $item->stock }}">
            <p class="inline-note">Saldo acuan <strong>{{ App\Support\Format::qty($item->stock) }} {{ $item->unit }}</strong>. Jika berubah sebelum disimpan, hitung ulang.</p>
            <x-field label="Hasil hitung fisik layak" name="counted" type="number" step="0.001" min="0" :required="true" dialog="dialog-stock-opname"/>
            <x-field label="Alasan & referensi penghitungan" name="reason" type="textarea" rows="2" :required="true" dialog="dialog-stock-opname"/>
            <x-dialog-actions><button class="btn btn-primary">Validasi penyesuaian</button></x-dialog-actions>
        </form>
    </x-dialog>

    @if($item->kind !== 'custom')
        <x-dialog id="ubah-batas-stok" title="Minimum dan target stok">
            <form method="post" action="{{ route('inventory.action', [$item, 'limits']) }}" class="form-stack">
                <x-token/>
                <input type="hidden" name="_dialog" value="ubah-batas-stok">
                <div class="form-grid">
                    <x-field :label="'Batas minimum ('.$item->unit.')'" name="minimum" type="number" :step="$item->kind === 'material' ? '0.001' : '1'" min="0" :value="$item->minimum" :required="true" dialog="ubah-batas-stok"/>
                    <x-field :label="'Target stok ('.$item->unit.')'" name="target" type="number" :step="$item->kind === 'material' ? '0.001' : '1'" min="0" :value="$item->target" :required="true" dialog="ubah-batas-stok"/>
                </div>
                @if(old('_dialog') === 'ubah-batas-stok')
                    @error('operation')<p class="field-error">{{ $message }}</p>@enderror
                @endif
                <x-dialog-actions><button class="btn btn-primary">Simpan batas stok</button></x-dialog-actions>
            </form>
        </x-dialog>
    @endif

    @if($item->kind === 'product')
        <x-dialog id="dialog-restock" title="Permintaan Restock">
            @php
                $unplannedRestock = ($activeRestocks ?? collect())->first(fn ($req) => $req->remaining > 0);
            @endphp
            <form method="post" action="{{ route('inventory.action', [$item, 'restock']) }}" class="form-stack">
                <x-token/>
                <input type="hidden" name="_dialog" value="dialog-restock">
                <p class="inline-note">Terencana: <strong>{{ $plan['planned'] }} pcs</strong> · Menunggu: <strong>{{ $plan['waiting'] }} pcs</strong> · Saran: <strong>{{ $plan['suggested'] }} pcs</strong></p>
                @if($unplannedRestock)
                    <p class="inline-note is-warning">Kebutuhan restock <strong>{{ $unplannedRestock->number }}</strong> ({{ $unplannedRestock->remaining }} pcs) sudah masuk antrean Produksi dan menunggu SPK.</p>
                @endif
                <x-field label="Jumlah produksi (pcs)" name="quantity" type="number" min="1" :value="max(1, $plan['suggested'])" :required="true" dialog="dialog-restock"/>
                <x-field label="Alasan kebutuhan" name="reason" value="Pengisian stok produk standar" :required="true" dialog="dialog-restock"/>
                @if(old('_dialog') === 'dialog-restock')
                    @error('operation')<p class="field-error">{{ $message }}</p>@enderror
                @endif
                <x-dialog-actions><button class="btn btn-primary" @disabled((bool) $unplannedRestock)>Kirim kebutuhan produksi</button></x-dialog-actions>
            </form>
        </x-dialog>
    @endif
@endcan
@endsection
