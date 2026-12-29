@extends('layouts.app')
@section('title', $group === 'in' ? 'Barang masuk' : 'Barang keluar')
@section('content')
<div class="page-heading">
    <div>
        <h1>@yield('title')</h1>
        <p>{{ $group === 'in' ? 'Penerimaan pembelian, hasil produksi, sisa bahan, dan retur pelanggan.' : 'Pengeluaran bahan ke Produksi dan penyerahan pesanan pelanggan.' }}</p>
    </div>
</div>

@if($group === 'in')
    <nav class="tabs panel section-gap" aria-label="Kategori barang masuk">
        <a class="tab {{ $tab === 'pembelian' ? 'active' : '' }}" href="{{ route('warehouse.tasks', ['group' => 'in', 'tab' => 'pembelian']) }}">Pembelian <span class="count-pill">{{ $purchases->count() }}</span></a>
        <a class="tab {{ $tab === 'produksi' ? 'active' : '' }}" href="{{ route('warehouse.tasks', ['group' => 'in', 'tab' => 'produksi']) }}">Hasil produksi <span class="count-pill">{{ $outputs->count() }}</span></a>
        <a class="tab {{ $tab === 'sisa' ? 'active' : '' }}" href="{{ route('warehouse.tasks', ['group' => 'in', 'tab' => 'sisa']) }}">Sisa bahan <span class="count-pill">{{ $materialReturns->count() + $returns->count() }}</span></a>
        <a class="tab {{ $tab === 'retur' ? 'active' : '' }}" href="{{ route('warehouse.tasks', ['group' => 'in', 'tab' => 'retur']) }}">Retur pelanggan</a>
    </nav>

    @if($tab === 'pembelian')
        <section class="panel section-gap">
            <div class="panel-header">
                <div><h2>Penerimaan pembelian dari Supplier</h2></div>
                <span class="count-pill">{{ $purchases->count() }}</span>
            </div>
            <div class="table-wrap"><table>
                <thead><tr><th>Dokumen PO</th><th>Supplier</th><th>Status</th><th>Estimasi datang</th><th class="text-right">Tindakan</th></tr></thead>
                <tbody>
                    @forelse($purchases as $po)
                        <tr>
                            <td><a class="document-link" href="{{ route('purchases.show', $po) }}">{{ $po->number }}</a></td>
                            <td>{{ $po->supplier->name }}</td>
                            <td><x-badge :value="$po->label"/></td>
                            <td>{{ $po->expected_date?->translatedFormat('d M Y') ?? '—' }}</td>
                            <td class="text-right">
                                @can('warehouse.execute')
                                    <a class="btn btn-primary btn-sm" href="{{ route('purchases.show', $po) }}">Catat penerimaan</a>
                                @else
                                    <a class="btn btn-outline btn-sm" href="{{ route('purchases.show', $po) }}">Lihat PO</a>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><x-empty title="Tidak ada PO menunggu penerimaan" description="PO berstatus dipesan atau diterima sebagian muncul di sini." icon="truck"/></td></tr>
                    @endforelse
                </tbody>
            </table></div>
        </section>
    @elseif($tab === 'produksi')
        <section class="panel section-gap">
            <div class="panel-header">
                <div><h2>Penerimaan hasil produksi (STH)</h2></div>
                <span class="count-pill">{{ $outputs->count() }}</span>
            </div>
            <div class="table-wrap"><table class="wh-compact-table">
                <thead>
                    <tr>
                        <th>SPK &amp; STH</th>
                        <th>Produk</th>
                        <th>Jenis</th>
                        <th class="text-right">Diserahkan</th>
                        <th class="text-right">Diterima</th>
                        <th class="text-right">Sisa</th>
                        <th>Status</th>
                        <th class="text-right">Tindakan</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($outputs as $w)
                        @php
                            $sthList = $w->outputHandovers;
                            $sthSubmitted = (int) $sthList->sum('quantity');
                            $sthRemaining = (int) $sthList->sum('remaining');
                            $latestSth = $sthList->last();
                            $canReceiveNow = $sthRemaining > 0 || (! $w->requires_material_receipt && $w->final_passed > $w->received);
                            $maxReceivable = $sthRemaining > 0 ? min($sthRemaining, max(0, $w->final_passed - $w->received)) : max(0, $w->final_passed - $w->received);
                            $sthStatus = $sthSubmitted === 0
                                ? ['Menunggu STH', 'yellow']
                                : ($maxReceivable <= 0 ? ['Diterima lengkap', 'green'] : ($w->received > 0 ? ['Diterima sebagian', 'blue'] : ['Menunggu terima', 'yellow']));
                        @endphp
                        <tr>
                            <td>
                                <strong>{{ $w->number }}</strong>
                                @if($latestSth)
                                    <a class="subtext document-link" href="{{ route('documents.show', ['output', $latestSth->id]) }}" target="_blank" rel="noopener">{{ $latestSth->number }}@if($sthList->count() > 1) (+{{ $sthList->count() - 1 }})@endif</a>
                                @else
                                    <span class="subtext">STH belum terbit</span>
                                @endif
                            </td>
                            <td>{{ $w->productionRequest->item->name }}</td>
                            <td>{{ $w->productionRequest->type === 'custom' ? 'Custom' : 'Restock' }}</td>
                            <td class="text-right tabular-nums">{{ $sthSubmitted }} pcs</td>
                            <td class="text-right tabular-nums">{{ $w->received }} pcs</td>
                            <td class="text-right tabular-nums"><strong>{{ $maxReceivable }} pcs</strong></td>
                            <td><x-badge :value="$sthStatus[0]" :tone="$sthStatus[1]"/></td>
                            <td class="text-right">
                                @if($canReceiveNow && $maxReceivable > 0)
                                    @can('warehouse.execute')
                                        <button type="button" class="btn btn-primary btn-sm" data-dialog-open="dialog-wh-sth-{{ $w->id }}">Konfirmasi penerimaan</button>
                                    @else
                                        @if($latestSth)
                                            <a class="btn btn-outline btn-sm" href="{{ route('documents.show', ['output', $latestSth->id]) }}" target="_blank" rel="noopener">Lihat STH</a>
                                        @else
                                            <span class="subtext">Pantau saja</span>
                                        @endif
                                    @endcan
                                @elseif($latestSth)
                                    <a class="btn btn-outline btn-sm" href="{{ route('documents.show', ['output', $latestSth->id]) }}" target="_blank" rel="noopener">Lihat STH</a>
                                @else
                                    <span class="subtext">Menunggu Produksi</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8"><x-empty title="Tidak ada hasil menunggu penerimaan" description="Hasil produksi muncul setelah lolos QC final atau STH diterbitkan." icon="check"/></td></tr>
                    @endforelse
                </tbody>
            </table></div>
        </section>

        @can('warehouse.execute')
            @foreach($outputs as $w)
                @php
                    $sthListM = $w->outputHandovers;
                    $sthRemM = (int) $sthListM->sum('remaining');
                    $maxRecM = $sthRemM > 0 ? min($sthRemM, max(0, $w->final_passed - $w->received)) : (! $w->requires_material_receipt ? max(0, $w->final_passed - $w->received) : 0);
                @endphp
                @if($maxRecM > 0)
                    <x-dialog :id="'dialog-wh-sth-'.$w->id" :title="'Konfirmasi penerimaan · '.$w->number">
                        <form class="form-stack" method="post" action="{{ route('warehouse.output', $w) }}" enctype="multipart/form-data" data-confirm="Konfirmasi jumlah fisik hasil produksi yang diterima Gudang?">
                            <x-token/>
                            <input type="hidden" name="_dialog" value="dialog-wh-sth-{{ $w->id }}">
                            <p class="inline-note">{{ $w->productionRequest->item->name }} · {{ $w->productionRequest->type === 'custom' ? 'Custom (dialokasikan ke pesanan)' : 'Restock (masuk Ready Stock)' }} · Maks. {{ $maxRecM }} pcs.</p>
                            <div class="form-grid">
                                <x-field label="Jumlah diterima (pcs)" name="quantity" :input-id="'wh-sth-qty-'.$w->id" type="number" min="1" :max="$maxRecM" :value="$maxRecM" :dialog="'dialog-wh-sth-'.$w->id" :required="true"/>
                                <x-field label="Bukti terima (opsional)" name="bukti_terima" :input-id="'wh-sth-proof-'.$w->id" type="file" accept=".jpg,.jpeg,.png,.pdf"/>
                            </div>
                            <x-field label="Catatan pemeriksaan fisik" name="notes" :input-id="'wh-sth-notes-'.$w->id" type="textarea" rows="2" minlength="5" :dialog="'dialog-wh-sth-'.$w->id" :required="true"/>
                            <x-dialog-actions><button class="btn btn-primary">Konfirmasi penerimaan</button></x-dialog-actions>
                        </form>
                    </x-dialog>
                @endif
            @endforeach
        @endcan
    @elseif($tab === 'sisa')
        <section class="panel section-gap">
            <div class="panel-header">
                <div><h2>Pengembalian sisa bahan dari Produksi</h2></div>
                <span class="count-pill">{{ $materialReturns->count() }}</span>
            </div>
            <div class="table-wrap"><table>
                <thead><tr><th>Dokumen SRB / SPK</th><th>Pengaju</th><th>Bahan &amp; sisa diajukan</th><th class="text-right">Tindakan</th></tr></thead>
                <tbody>
                    @forelse($materialReturns as $srb)
                        <tr>
                            <td><a class="document-link" href="{{ route('returns.show', $srb) }}">{{ $srb->number }}</a><span class="subtext">{{ $srb->workOrder->number }}</span></td>
                            <td>{{ $srb->creator->name }}</td>
                            <td>@foreach($srb->lines->where('remaining','>',0) as $srbLine)<span class="subtext">{{ $srbLine->requirement->item->name }} · {{ App\Support\Format::qty($srbLine->remaining) }} {{ $srbLine->requirement->item->unit }}</span>@endforeach</td>
                            <td class="text-right">
                                @can('warehouse.execute')
                                    <a class="btn btn-primary btn-sm" href="{{ route('returns.show', $srb) }}">Konfirmasi terima</a>
                                @else
                                    <a class="btn btn-outline btn-sm" href="{{ route('returns.show', $srb) }}">Lihat SRB</a>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4"><x-empty title="Tidak ada pengembalian sisa bahan menunggu" description="Dokumen pengembalian dari Produksi akan muncul di sini."/></td></tr>
                    @endforelse
                </tbody>
            </table></div>
        </section>
        @if($returns->isNotEmpty())
            <section class="panel section-gap">
                <div class="panel-header"><h2>Rekonsiliasi sisa bahan SPK</h2></div>
                <div class="table-wrap"><table>
                    <thead><tr><th>SPK</th><th>Bahan</th><th>Selisih pencatatan</th><th class="text-right">Tindakan</th></tr></thead>
                    <tbody>
                        @foreach($returns as $material)
                            <tr>
                                <td>{{ $material->workOrder->number }}</td>
                                <td>{{ $material->item->name }}</td>
                                <td>{{ App\Support\Format::qty($material->unreconciled) }} {{ $material->item->unit }}</td>
                                <td class="text-right"><a class="btn-link" href="{{ route('production.show', $material->workOrder) }}#realisasi-bahan">Buka penyelesaian SPK</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table></div>
            </section>
        @endif
    @else
        <section class="panel section-gap">
            <div class="panel-header">
                <div><h2>Retur pelanggan</h2><p>Retur wajib melalui pemeriksaan kondisi sebelum menambah stok siap jual.</p></div>
            </div>
            <div class="table-wrap"><table>
                <thead><tr><th>Pesanan</th><th>Pelanggan</th><th>Surat jalan</th><th class="text-right">Tindakan</th></tr></thead>
                <tbody>
                    @forelse($orders as $order)
                        <tr>
                            <td>{{ $order->number }}</td>
                            <td>{{ $order->customer_name }}</td>
                            <td>{{ $order->shipments->pluck('number')->join(', ') }}</td>
                            <td class="text-right"><a class="btn-link" href="{{ route('orders.show', $order) }}#retur-pelanggan">@can('warehouse.execute') Periksa retur @else Lihat pesanan @endcan</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="4"><x-empty title="Belum ada penyerahan" description="Dokumen penyerahan yang dapat dirujuk untuk retur tampil di sini."/></td></tr>
                    @endforelse
                </tbody>
            </table></div>
            {{ $orders->links() }}
        </section>
    @endif
@else
    <nav class="tabs panel section-gap" aria-label="Kategori barang keluar">
        <a class="tab {{ $tab === 'pelanggan' ? 'active' : '' }}" href="{{ route('warehouse.tasks', ['group' => 'out', 'tab' => 'pelanggan']) }}">Pesanan pelanggan <span class="count-pill">{{ $orders->count() }}</span></a>
        <a class="tab {{ $tab === 'bahan' ? 'active' : '' }}" href="{{ route('warehouse.tasks', ['group' => 'out', 'tab' => 'bahan']) }}">Bahan ke Produksi <span class="count-pill">{{ $materials->count() }}</span></a>
    </nav>

    @if($tab === 'bahan')
        <section class="panel section-gap">
            <div class="panel-header">
                <div><h2>Serahkan bahan ke Produksi</h2><p>Mengikuti kebutuhan SPK dan tenggat kesiapan bahan.</p></div>
                <span class="count-pill">{{ $materials->count() }}</span>
            </div>
            <div class="table-wrap"><table class="wh-compact-table">
                <thead><tr><th>SPK &amp; jadwal</th><th>Bahan</th><th class="text-right">Stok</th><th>Status</th><th class="text-right">Tindakan</th></tr></thead>
                <tbody>
                    @forelse($materials as $m)
                        @php
                            $matStart = $m->workOrder->scheduleSlot?->start_date ?? $m->workOrder->start_date;
                            $matDue = $m->workOrder->scheduleSlot?->material_due_date ?? $m->workOrder->start_date;
                            $matRemaining = max(0, (float) $m->quantity - (float) $m->issued);
                            $matShort = max(0, $matRemaining - (float) $m->item->available);
                            $matIssueStatus = (float) $m->issued <= 0 ? 'Menunggu serah' : ($matRemaining > 0 ? 'Diserahkan sebagian' : 'Sudah diserahkan');
                            $matExtra = (float) $m->quantity - (float) $m->initial;
                            $showStartSeparately = $matStart && (! $matDue || $matStart->toDateString() !== $matDue->toDateString());
                        @endphp
                        <tr>
                            <td>
                                <a class="document-link" href="{{ route('production.show', $m->workOrder) }}">{{ $m->workOrder->number }}</a>
                                <span class="subtext">{{ $m->workOrder->productionRequest?->item?->name ?? '—' }}</span>
                                @if($matDue)
                                    <span class="subtext">Tenggat: {{ $matDue->translatedFormat('d M Y') }}@if($showStartSeparately) · Mulai: {{ $matStart->translatedFormat('d M Y') }}@endif</span>
                                @elseif($matStart)
                                    <span class="subtext">Mulai: {{ $matStart->translatedFormat('d M Y') }}</span>
                                @endif
                            </td>
                            <td>
                                <strong>{{ $m->item->name }}</strong>
                                <span class="subtext">Butuh {{ App\Support\Format::qty($m->quantity) }} {{ $m->item->unit }}@if($matExtra > 0) (tambahan {{ App\Support\Format::qty($matExtra) }})@endif</span>
                            </td>
                            <td class="text-right tabular-nums">
                                <strong>{{ App\Support\Format::qty($m->item->available) }} {{ $m->item->unit }}</strong>
                                @if($matShort > 0)
                                    <span class="subtext text-red">Kurang {{ App\Support\Format::qty($matShort) }} {{ $m->item->unit }}</span>
                                @else
                                    <span class="subtext">Cukup</span>
                                @endif
                            </td>
                            <td>
                                <x-badge :value="$matIssueStatus"/>
                                @if((float) $m->issued > 0)
                                    <span class="subtext">{{ App\Support\Format::qty($m->issued) }} / {{ App\Support\Format::qty($m->quantity) }} diserahkan</span>
                                @endif
                            </td>
                            <td class="text-right">
                                @can('warehouse.execute')
                                    @if($m->initial_remaining > 0)
                                        @include('warehouse.material-issue',['issueUrl'=>route('warehouse.material',[$m,'issue']),'quantity'=>$m->initial_remaining,'item'=>$m->item])
                                    @endif
                                    @foreach($m->additions->filter(fn ($addition) => $addition->remaining > 0) as $addition)
                                        <div class="table-actions" style="margin-top:6px;justify-content:flex-end">
                                            <button type="button" class="btn btn-outline btn-sm" data-dialog-open="wh-add-dialog-{{ $addition->id }}">
                                                {{ App\Models\MaterialAddition::REASONS[$addition->reason] }} · {{ App\Support\Format::qty($addition->remaining) }} {{ $m->item->unit }}
                                            </button>
                                        </div>
                                    @endforeach
                                @else
                                    <span class="subtext">Pelaksanaan Petugas Gudang</span>
                                @endcan
                                @if($matShort > 0)
                                    @if(($purchasePlans->get($m->item_id)['suggested'] ?? 0) > 0 && auth()->user()->can('purchase.request'))
                                        <a class="btn-link section-gap" href="{{ route('purchases.create',['item_id'=>$m->item_id,'recommendation'=>1]) }}">Ajukan pembelian <x-icon name="arrow"/></a>
                                    @else
                                        <a class="btn-link section-gap" href="{{ route('inventory.show',$m->item) }}#rencana-pasokan">Lihat rencana pasokan <x-icon name="arrow"/></a>
                                    @endif
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><x-empty title="Tidak ada bahan menunggu penyerahan" description="Kebutuhan bahan muncul dari SPK yang diterbitkan."/></td></tr>
                    @endforelse
                </tbody>
            </table></div>
            @foreach($materials as $m)
                @foreach($m->additions->filter(fn ($addition) => $addition->remaining > 0) as $addition)
                    <x-dialog :id="'wh-add-dialog-'.$addition->id" :title="'Serahkan Bahan Tambahan · '.$m->workOrder->number">
                        <div class="form-stack">
                            <p class="inline-note">
                                <strong>{{ $m->item->name }}</strong> · {{ App\Models\MaterialAddition::REASONS[$addition->reason] }} · {{ $addition->stage->name }}{{ $addition->qc_submission_id ? ' · QC #'.$addition->qc_submission_id : '' }}
                                @if($addition->notes)<br>{{ $addition->notes }}@endif
                            </p>
                            @if($m->initial_remaining > 0)
                                <p class="subtext text-red">Serahkan bahan awal terlebih dahulu sebelum mengeluarkan tambahan ini.</p>
                            @else
                                @include('warehouse.material-issue',['issueUrl'=>route('warehouse.material.addition',$addition),'quantity'=>$addition->remaining,'item'=>$m->item])
                            @endif
                        </div>
                    </x-dialog>
                @endforeach
            @endforeach
        </section>
    @else
        <section class="panel section-gap" id="pengiriman">
            <div class="panel-header">
                <div><h2>Penyerahan pesanan pelanggan</h2><p>Pesanan siap diserahkan tampil lebih dahulu.</p></div>
            </div>
            <x-filter-bar :action="route('warehouse.tasks').'#pengiriman'" :reset="request()->filled('q') ? route('warehouse.tasks',['group'=>'out','tab'=>'pelanggan']).'#pengiriman' : null" :count="$orders->count().' pesanan'" label="Cari pesanan untuk diserahkan">
                <input type="hidden" name="group" value="out">
                <input type="hidden" name="tab" value="pelanggan">
                <x-search-input label="Nomor pesanan atau pelanggan" placeholder="Nomor atau pelanggan" :value="request('q')"/>
            </x-filter-bar>
            <div class="table-wrap"><table class="outbound-order-table" role="table">
                <thead role="rowgroup"><tr role="row"><th role="columnheader">Pesanan / produk</th><th role="columnheader">Pelanggan</th><th role="columnheader" class="text-right">Teralokasi</th><th role="columnheader">Status penyerahan</th><th role="columnheader">Metode</th><th role="columnheader" class="text-right">Tindakan</th></tr></thead>
                <tbody role="rowgroup">
                    @forelse($orders as $order)
                        @php
                            $readyToShip = $order->outstanding === 0 && $order->available_to_ship > 0;
                            $inTransit = $order->shipments->contains(fn ($shipment) => $shipment->awaiting_receipt);
                            $detail = route('orders.show',['order'=>$order,'list'=>['group'=>'out','tab'=>'pelanggan'] + request()->only('q')]);
                        @endphp
                        <tr role="row" class="outbound-order">
                            <td role="cell"><a class="document-link" href="{{ $detail }}#pengiriman">{{ $order->number }}</a><span class="subtext">{{ $order->lines->pluck('name')->join(', ') }}</span></td>
                            <td role="cell" class="outbound-customer">{{ $order->customer_name }}</td>
                            <td role="cell" class="text-right"><span class="outbound-mobile-label">Teralokasi </span>{{ App\Support\Format::qty($order->available_to_ship) }} pcs</td>
                            <td role="cell"><x-badge :value="$readyToShip ? 'Siap diserahkan' : ($inTransit ? 'Dikirim' : ($order->outstanding > 0 ? 'Menunggu pelunasan' : 'Menunggu alokasi'))"/>
                                @if($readyToShip && $inTransit)<span class="subtext">Ada pengiriman menunggu penerimaan</span>@endif
                            </td>
                            <td role="cell">{{ $order->delivery_label }}</td>
                            <td role="cell" class="text-right"><a class="btn btn-outline btn-sm" href="{{ $detail }}{{ ! $readyToShip && $inTransit ? '#retur-pelanggan' : '#pengiriman' }}">{{ $readyToShip && auth()->user()->can('sales.ship') ? 'Serahkan pesanan' : 'Lihat status' }}</a></td>
                        </tr>
                    @empty
                        <tr role="row"><td role="cell" colspan="6"><x-empty title="Tidak ada pesanan yang sesuai" :description="request()->filled('q') ? 'Periksa nomor pesanan atau nama pelanggan.' : 'Pesanan muncul setelah disahkan oleh Penjualan.'" icon="bag"/></td></tr>
                    @endforelse
                </tbody>
            </table></div>
        </section>
    @endif
@endif
@endsection
