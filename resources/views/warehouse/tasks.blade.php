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
        <a class="tab {{ $tab === 'sisa' ? 'active' : '' }}" href="{{ route('warehouse.tasks', ['group' => 'in', 'tab' => 'sisa']) }}">Sisa bahan <span class="count-pill">{{ $materialReturns->count() }}</span></a>
        <a class="tab {{ $tab === 'retur' ? 'active' : '' }}" href="{{ route('warehouse.tasks', ['group' => 'in', 'tab' => 'retur']) }}">Retur pelanggan</a>
    </nav>

    @php
        $inTabs = [
            'pembelian' => ['Penerimaan pembelian', 'Perlu diterima', $purchases->count()],
            'produksi' => ['Penerimaan hasil produksi', 'Perlu diterima', $outputs->count()],
            'sisa' => ['Pengembalian sisa bahan', 'Perlu diterima', $materialReturns->count()],
            'retur' => ['Retur pelanggan', 'Pesanan terkirim', $orders->total()],
        ][$tab];
    @endphp
    <section class="panel section-gap">
        <div class="panel-header"><div><h2>{{ $inTabs[0] }}</h2></div></div>
        <nav class="tabs" aria-label="Status {{ strtolower($inTabs[0]) }}">
            <a class="tab {{ $sub === 'aktif' ? 'active' : '' }}" href="{{ route('warehouse.tasks', ['group' => 'in', 'tab' => $tab]) }}">{{ $inTabs[1] }} <span class="count-pill">{{ $inTabs[2] }}</span></a>
            <a class="tab {{ $sub === 'riwayat' ? 'active' : '' }}" href="{{ route('warehouse.tasks', ['group' => 'in', 'tab' => $tab, 'sub' => 'riwayat']) }}">Riwayat <span class="count-pill">{{ $inboundHistoryCount }}</span></a>
        </nav>
    @if($sub === 'riwayat')
        @include('warehouse.inbound-history')
    @elseif($tab === 'pembelian')
            <div class="table-wrap"><table>
                <thead><tr><th>Dokumen PO</th><th>Supplier</th><th>Status</th><th>Estimasi datang</th><th class="text-right">Aksi</th></tr></thead>
                <tbody>
                    @forelse($purchases as $po)
                        <tr>
                            <td><a class="document-link" href="{{ route('purchases.show', $po) }}">{{ $po->number }}</a></td>
                            <td>{{ $po->supplier->name }}</td>
                            <td><x-badge :value="$po->label"/></td>
                            <td>{{ $po->expected_date?->translatedFormat('d M Y') ?? '—' }}</td>
                            <td class="text-right">
                                @can('warehouse.execute')
                                    <a class="btn btn-primary btn-sm" href="{{ route('purchases.show', $po) }}">Konfirmasi penerimaan</a>
                                @else
                                    <a class="btn btn-outline btn-sm" href="{{ route('purchases.show', $po) }}">Lihat PO</a>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><x-empty title="Tidak ada pembelian yang perlu diterima" description="Pembelian yang sudah diterima ada di tab Riwayat." icon="truck"/></td></tr>
                    @endforelse
                </tbody>
            </table></div>
    @elseif($tab === 'produksi')
            <div class="table-wrap"><table class="wh-compact-table">
                <thead>
                    <tr>
                        <th>SPK &amp; nomor surat</th>
                        <th>Produk</th>
                        <th>Jenis</th>
                        <th class="text-right">Diserahkan</th>
                        <th class="text-right">Diterima</th>
                        <th class="text-right">Sisa</th>
                        <th>Status</th>
                        <th class="text-right">Aksi</th>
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
                                ? ['Menunggu pengajuan', 'yellow']
                                : ($maxReceivable <= 0 ? ['Diterima lengkap', 'green'] : ($w->received > 0 ? ['Diterima sebagian', 'blue'] : ['Menunggu terima', 'yellow']));
                        @endphp
                        <tr>
                            <td>
                                <strong>{{ $w->number }}</strong>
                                @if($latestSth)
                                    <a class="subtext document-link" href="{{ route('documents.show', ['output', $latestSth->id]) }}" target="_blank" rel="noopener">{{ $latestSth->number }}@if($sthList->count() > 1) (+{{ $sthList->count() - 1 }})@endif</a>
                                    @if($latestSth->bukti_serah_path)
                                        <a class="subtext document-link" href="{{ route('attachments.show', ['handover-proof', $latestSth->id, 'preview' => 1]) }}" target="_blank" rel="noopener">Bukti jemput Produksi</a>
                                    @endif
                                @else
                                    <span class="subtext">Belum diajukan Produksi</span>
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
                                            <a class="btn btn-outline btn-sm" href="{{ route('documents.show', ['output', $latestSth->id]) }}" target="_blank" rel="noopener">Lihat surat</a>
                                        @else
                                            <span class="subtext">Pantau saja</span>
                                        @endif
                                    @endcan
                                @elseif($latestSth)
                                    <a class="btn btn-outline btn-sm" href="{{ route('documents.show', ['output', $latestSth->id]) }}" target="_blank" rel="noopener">Lihat surat</a>
                                @else
                                    <span class="subtext">Menunggu Produksi</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8"><x-empty title="Tidak ada hasil yang perlu diterima" description="Hasil yang sudah diterima ada di tab Riwayat." icon="check"/></td></tr>
                    @endforelse
                </tbody>
            </table></div>

        @can('warehouse.execute')
            @foreach($outputs as $w)
                @php
                    $sthListM = $w->outputHandovers->loadMissing('creator');
                    $sthRemM = (int) $sthListM->sum('remaining');
                    $maxRecM = $sthRemM > 0 ? min($sthRemM, max(0, $w->final_passed - $w->received)) : (! $w->requires_material_receipt ? max(0, $w->final_passed - $w->received) : 0);
                    $latestPendingWhSth = $sthListM->first(fn ($h) => $h->remaining > 0) ?? $sthListM->last();
                    $whSthProofId = 'wh-sth-proof-'.$w->id;
                    $whSampleEnabled = App\Support\SampleHandoverProof::enabled();
                    $whPrev = [];
                    if ($latestPendingWhSth) {
                        $whPrev[] = [
                            'label' => 'Bukti serah hasil ('.$latestPendingWhSth->number.')',
                            'signer' => $latestPendingWhSth->creator?->name,
                            'time' => $latestPendingWhSth->created_at->format('d/m/Y H:i'),
                            'url' => $latestPendingWhSth->bukti_serah_path ? route('attachments.show', ['handover-proof', $latestPendingWhSth->id, 'preview' => 1]) : null,
                            'downloadUrl' => $latestPendingWhSth->bukti_serah_path ? route('attachments.show', ['handover-proof', $latestPendingWhSth->id]) : null,
                            'isPdf' => $latestPendingWhSth->bukti_serah_path && str_ends_with(strtolower($latestPendingWhSth->bukti_serah_path), '.pdf'),
                            'empty' => 'Produksi belum melampirkan berkas bukti penjemputan pada permintaan ini.',
                        ];
                        if ($latestPendingWhSth->ttd_pengirim_path) {
                            $whPrev[] = [
                                'label' => 'Tanda tangan penyerah Produksi ('.$latestPendingWhSth->number.')',
                                'signer' => $latestPendingWhSth->creator?->name,
                                'time' => $latestPendingWhSth->created_at->format('d/m/Y H:i'),
                                'url' => route('attachments.show', ['handover-sender-sig', $latestPendingWhSth->id, 'preview' => 1]),
                                'downloadUrl' => route('attachments.show', ['handover-sender-sig', $latestPendingWhSth->id]),
                                'isPdf' => false,
                            ];
                        }
                    }
                @endphp
                @if($maxRecM > 0)
                    <x-dialog :id="'dialog-wh-sth-'.$w->id" :title="'Terima hasil · '.$w->number" class="dialog-payment">
                        <x-evidence-panel :previous="$whPrev" empty="Produksi belum melampirkan bukti serah hasil."/>
                        <form class="payment-modal-form" method="post" action="{{ route('warehouse.output', $w) }}" enctype="multipart/form-data" data-proof-form="sth-receipt" data-sample-url="{{ route('warehouse.output.sample-proof', $w) }}" data-order-number="{{ $w->number }}" data-confirm="Konfirmasi jumlah fisik hasil produksi yang dijemput dan diterima Gudang?">
                            <x-token/>
                            <input type="hidden" name="_dialog" value="dialog-wh-sth-{{ $w->id }}">
                            <input type="hidden" name="use_sample_proof" value="0" data-use-sample-proof>
                            <p class="subtext">{{ $w->productionRequest->item->name }} · {{ $w->productionRequest->type === 'custom' ? 'Custom untuk pesanan' : 'Restock ke stok siap jual' }}</p>
                            <div class="form-grid">
                                <x-field label="Jumlah diterima (pcs)" name="quantity" :input-id="'wh-sth-qty-'.$w->id" type="number" min="1" :max="$maxRecM" :value="$maxRecM" :dialog="'dialog-wh-sth-'.$w->id" :required="true"/>
                                <x-field label="Catatan (opsional)" name="notes" :input-id="'wh-sth-notes-'.$w->id" maxlength="2000" placeholder="Kondisi atau selisih barang" :dialog="'dialog-wh-sth-'.$w->id"/>
                            </div>
                            <x-proof-field
                                name="bukti_terima"
                                :inputId="$whSthProofId"
                                label="Bukti terima hasil"
                                :required="true"
                                :sampleEnabled="$whSampleEnabled"
                                :dialog="'dialog-wh-sth-'.$w->id"
                                alt="Pratinjau bukti terima hasil Gudang"
                            />
                            <x-dialog-actions><button class="btn btn-primary">Konfirmasi penerimaan</button></x-dialog-actions>
                        </form>
                    </x-dialog>
                @endif
            @endforeach
        @endcan
    @elseif($tab === 'sisa')
            <div class="table-wrap"><table>
                <thead><tr><th>Pengembalian / SPK</th><th>Pengaju</th><th>Bahan &amp; sisa diajukan</th><th class="text-right">Aksi</th></tr></thead>
                <tbody>
                    @forelse($materialReturns as $srb)
                        <tr>
                            <td><a class="document-link" href="{{ route('returns.show', $srb) }}">{{ $srb->number }}</a><span class="subtext">{{ $srb->workOrder->number }}</span></td>
                            <td>{{ $srb->creator->name }}</td>
                            <td>@foreach($srb->lines->where('remaining','>',0) as $srbLine)<span class="subtext">{{ $srbLine->requirement->item->name }} · {{ App\Support\Format::qty($srbLine->remaining) }} {{ $srbLine->requirement->item->unit }}</span>@endforeach</td>
                            <td class="text-right">
                                @can('warehouse.execute')
                                    <a class="btn btn-primary btn-sm" href="{{ route('returns.show', $srb) }}">Konfirmasi penerimaan</a>
                                @else
                                    <a class="btn btn-outline btn-sm" href="{{ route('returns.show', $srb) }}">Lihat detail</a>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4"><x-empty title="Tidak ada sisa bahan yang perlu diterima" description="Pengembalian yang sudah diterima ada di tab Riwayat."/></td></tr>
                    @endforelse
                </tbody>
            </table></div>
    @else
            <div class="table-wrap"><table>
                <thead><tr><th>Pesanan</th><th>Pelanggan</th><th>Surat jalan</th><th class="text-right">Aksi</th></tr></thead>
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
                @endif
    </section>
@else
    @php
        $workGroups = $materials->groupBy('work_order_id');
    @endphp
    <nav class="tabs panel section-gap" aria-label="Kategori barang keluar">
        <a class="tab {{ $tab === 'pelanggan' ? 'active' : '' }}" href="{{ route('warehouse.tasks', ['group' => 'out', 'tab' => 'pelanggan']) }}">Pesanan pelanggan <span class="count-pill">{{ $orders->count() }}</span></a>
        <a class="tab {{ $tab === 'bahan' ? 'active' : '' }}" href="{{ route('warehouse.tasks', ['group' => 'out', 'tab' => 'bahan']) }}">Bahan ke Produksi <span class="count-pill">{{ $workOverviews->count() + $activeDeliveries->count() }}</span></a>
    </nav>

    @if($tab === 'bahan')
        <section class="panel section-gap">
            <div class="panel-header">
                <div>
                    <h2>Bahan ke Produksi</h2>
                    <p>Atur jadwal kirim bahan untuk SPK, lalu pantau sampai diterima Operator.</p>
                </div>
                @if($sub === 'kebutuhan' && $workOverviews->isNotEmpty() && auth()->user()->can('warehouse.manage'))
                    <div class="table-actions">
                        <button type="button" class="btn btn-primary" data-dialog-open="dialog-schedule-delivery">Buat jadwal kirim</button>
                    </div>
                @endif
            </div>

            <nav class="tabs" aria-label="Submenu bahan ke produksi">
                <a class="tab {{ $sub === 'kebutuhan' ? 'active' : '' }}" href="{{ route('warehouse.tasks', ['group' => 'out', 'tab' => 'bahan', 'sub' => 'kebutuhan']) }}">Perlu dijadwalkan <span class="count-pill">{{ $workOverviews->count() }}</span></a>
                <a class="tab {{ $sub === 'pengiriman' ? 'active' : '' }}" href="{{ route('warehouse.tasks', ['group' => 'out', 'tab' => 'bahan', 'sub' => 'pengiriman']) }}">Terjadwal &amp; dikirim <span class="count-pill">{{ $activeDeliveries->count() }}</span></a>
                <a class="tab {{ $sub === 'riwayat' ? 'active' : '' }}" href="{{ route('warehouse.tasks', ['group' => 'out', 'tab' => 'bahan', 'sub' => 'riwayat']) }}">Riwayat <span class="count-pill">{{ $historyDeliveries->count() + $legacyTransfers->count() }}</span></a>
            </nav>

            @if($sub === 'pengiriman')
                <div class="table-wrap"><table class="wh-compact-table material-tab-table">
                    <thead>
                        <tr>
                            <th>Jadwal kirim</th>
                            <th>Jumlah SPK</th>
                            <th>Petugas Gudang</th>
                            <th>Status</th>
                            <th class="text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($activeDeliveries as $delivery)
                            <tr>
                                <td>
                                    <a class="document-link" href="{{ route('warehouse.deliveries.show', $delivery) }}">{{ $delivery->number }}</a>
                                    <span class="subtext">{{ $delivery->scheduled_date->translatedFormat('d M Y') }} · {{ $delivery->scheduled_time }} WIB · {{ $delivery->time_remaining_label }}</span>
                                </td>
                                <td>
                                    <strong>{{ $delivery->spk_count }} SPK</strong>
                                    <span class="subtext">{{ $delivery->material_kind_count }} jenis bahan</span>
                                </td>
                                <td>{{ $delivery->assignee?->name ?? 'Belum ditugaskan' }}</td>
                                <td>
                                    <x-badge :value="$delivery->label" :tone="$delivery->tone"/>
                                    @if($delivery->has_transit_discrepancy)
                                        <span class="subtext text-red">Terdapat selisih transit</span>
                                    @endif
                                </td>
                                <td class="text-right">
                                    @php
                                        $mustSend = ! $delivery->dispatched_at && auth()->user()->can('warehouse.execute') && (int) $delivery->assigned_to === (int) auth()->id();
                                    @endphp
                                    <a class="btn {{ $mustSend ? 'btn-primary' : 'btn-outline' }} btn-sm" href="{{ route('warehouse.deliveries.show', $delivery) }}">{{ $mustSend ? 'Kirim bahan' : (auth()->user()->can('warehouse.manage') ? 'Pantau' : 'Lihat status') }}</a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5"><x-empty title="Belum ada jadwal kirim" description="Jadwal yang dibuat Kepala Gudang dari tab Perlu dijadwalkan tampil di sini."/></td></tr>
                        @endforelse
                    </tbody>
                </table></div>
            @elseif($sub === 'riwayat')
                <div class="table-wrap"><table class="wh-compact-table material-tab-table">
                    <thead>
                        <tr>
                            <th>Nomor pengiriman</th>
                            <th>Jumlah SPK</th>
                            <th>Petugas Gudang</th>
                            <th>Status</th>
                            <th class="text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($historyDeliveries as $delivery)
                            <tr>
                                <td>
                                    <a class="document-link" href="{{ route('warehouse.deliveries.show', $delivery) }}">{{ $delivery->number }}</a>
                                    <span class="subtext">{{ ($delivery->dispatched_at ?? $delivery->scheduled_date)->translatedFormat('d M Y') }} · {{ $delivery->scheduled_time }} WIB</span>
                                </td>
                                <td>
                                    <strong>{{ $delivery->spk_count }} SPK</strong>
                                    <span class="subtext">{{ $delivery->material_kind_count }} jenis bahan</span>
                                </td>
                                <td>{{ $delivery->dispatcher?->name ?? $delivery->assignee?->name ?? '—' }}</td>
                                <td>
                                    <x-badge :value="$delivery->label" :tone="$delivery->tone"/>
                                    @if($delivery->has_transit_discrepancy)
                                        <span class="subtext text-red">Ada selisih transit</span>
                                    @endif
                                </td>
                                <td class="text-right">
                                    <div class="table-actions" style="justify-content:flex-end">
                                        <a class="btn btn-outline btn-sm" href="{{ route('documents.show', ['material-delivery', $delivery->id]) }}" target="_blank" rel="noopener"><x-icon name="print"/>Cetak</a>
                                        <a class="btn btn-outline btn-sm" href="{{ route('warehouse.deliveries.show', $delivery) }}">Detail</a>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                        @foreach($legacyTransfers as $transfer)
                            @php
                                $hasTransit = $transfer->lines->contains(fn ($l) => $l->remaining > 0);
                            @endphp
                            <tr>
                                <td>
                                    <a class="document-link" href="{{ route('transfers.show', $transfer) }}">{{ $transfer->number }}</a>
                                    <span class="subtext">Arsip kiriman langsung · {{ $transfer->workOrder->number }}</span>
                                    @if($transfer->issued_at)<span class="subtext">{{ $transfer->issued_at->translatedFormat('d M Y H:i') }}</span>@endif
                                </td>
                                <td><strong>1 SPK</strong><span class="subtext">{{ $transfer->lines->count() }} jenis bahan</span></td>
                                <td>{{ $transfer->issuer?->name ?? 'Gudang' }}</td>
                                <td>
                                    <x-badge :value="$transfer->label" :tone="$hasTransit ? 'yellow' : 'green'"/>
                                    @if($transfer->bukti_keluar_path)
                                        <div><a class="btn-link" href="{{ route('attachments.show', ['transfer-dispatch-proof', $transfer->id, 'preview' => 1]) }}" target="_blank" rel="noopener">Lihat bukti kirim</a></div>
                                    @endif
                                </td>
                                <td class="text-right">
                                    <div class="table-actions" style="justify-content:flex-end">
                                        <a class="btn btn-outline btn-sm" href="{{ route('documents.show', ['transfer', $transfer->id]) }}" target="_blank" rel="noopener"><x-icon name="print"/>Cetak</a>
                                        <a class="btn btn-outline btn-sm" href="{{ route('transfers.show', $transfer) }}">Detail</a>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                        @if($historyDeliveries->isEmpty() && $legacyTransfers->isEmpty())
                            <tr><td colspan="5"><x-empty title="Belum ada riwayat pengiriman" description="Pengiriman yang telah diterima lengkap atau dibatalkan tampil di sini."/></td></tr>
                        @endif
                    </tbody>
                </table></div>
            @else
                <div class="table-wrap"><table class="wh-compact-table material-tab-table">
                    <thead>
                        <tr>
                            <th>Produk &amp; nomor SPK</th>
                            <th>Jenis bahan</th>
                            <th>Tenggat</th>
                            <th>Status</th>
                            <th class="text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($workOverviews as $ov)
                            @php
                                $work = $ov['work'];
                                $deadline = $ov['deadline_date'];
                            @endphp
                            <tr>
                                <td>
                                    <button type="button" class="spk-title-btn" data-dialog-open="dialog-spk-detail-{{ $work->id }}">{{ $work->productionRequest?->item?->name ?? '—' }}</button>
                                    <span class="subtext">{{ $work->number }} · Operator: {{ $work->operator?->name ?? 'Produksi' }}</span>
                                </td>
                                <td>
                                    <strong>{{ $ov['material_kind_count'] }} jenis bahan</strong>
                                    @if($ov['addition_pending_count'] > 0)
                                        <span class="subtext">+ {{ $ov['addition_pending_count'] }} tambahan bahan</span>
                                    @endif
                                </td>
                                <td class="tabular-nums">
                                    @if($deadline)
                                        <strong>Tenggat: {{ $deadline->translatedFormat('d M Y') }}</strong>
                                        <span class="subtext">Rek. kirim: {{ $ov['recommended_date']->translatedFormat('d M Y') }}</span>
                                    @else
                                        <span class="subtext">Rek. kirim: {{ $ov['recommended_date']->translatedFormat('d M Y') }}</span>
                                    @endif
                                </td>
                                <td>
                                    <x-badge :value="$ov['readiness_label']" :tone="$ov['readiness_tone']"/>
                                    @if(! empty($ov['shortfall_labels']))
                                        <span class="subtext text-red">{{ implode(' · ', $ov['shortfall_labels']) }}</span>
                                    @endif
                                    @if($ov['has_scheduled'])
                                        <span class="subtext">Sebagian sudah dijadwalkan</span>
                                    @endif
                                </td>
                                <td class="text-right">
                                    <button type="button" class="btn btn-outline btn-sm" data-dialog-open="dialog-spk-detail-{{ $work->id }}">Detail</button>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5"><x-empty title="Tidak ada bahan yang perlu dijadwalkan" description="SPK yang sudah dijadwalkan ada di tab Terjadwal & dikirim."/></td></tr>
                        @endforelse
                    </tbody>
                </table></div>
            @endif

            @foreach($workOverviews as $ov)
                @php
                    $work = $ov['work'];
                    $urgentAdditions = collect($ov['lines'])->filter(fn ($row) => $row['kind'] === 'addition' && $row['requirement']->initial_remaining <= 0 && $row['remaining'] > 0 && $row['free_stock'] > 0);
                @endphp
                <x-dialog :id="'dialog-spk-detail-'.$work->id" :title="'Rincian kebutuhan bahan · '.$work->number" class="dialog-wide">
                    <div class="payment-summary-strip" style="margin-bottom:12px">
                        <div>
                            <span>Produk</span>
                            <strong>{{ $work->productionRequest?->item?->name ?? 'Produksi' }}</strong>
                        </div>
                        <div>
                            <span>Operator tujuan</span>
                            <strong>{{ $work->operator?->name ?? 'Produksi' }}</strong>
                        </div>
                        <div class="is-highlight">
                            <span>Kesiapan</span>
                            <strong>{{ $ov['readiness_label'] }}</strong>
                        </div>
                    </div>

                    <div class="table-wrap"><table class="wh-compact-table">
                        <thead>
                            <tr>
                                <th>Bahan baku</th>
                                <th class="text-right">Kebutuhan</th>
                                <th class="text-right">Stok bebas</th>
                                <th class="text-right">Sudah diserahkan</th>
                                <th class="text-right">Sisa kebutuhan</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($ov['lines'] as $row)
                                @php
                                    $item = $row['item'];
                                    $short = max(0.0, round($row['unscheduled'] - $row['free_stock'], 3));
                                @endphp
                                <tr>
                                    <td>
                                        <strong>{{ $row['name'] }}</strong>
                                        @if($row['reason_label'])
                                            <span class="subtext">{{ $row['reason_label'] }}</span>
                                        @endif
                                        @if($short > 0)
                                            <span class="subtext text-red">Kurang {{ App\Support\Format::qty($short) }} {{ $row['unit'] }}</span>
                                            @if(($purchasePlans->get($item->id)['suggested'] ?? 0) > 0 && auth()->user()->can('purchase.request'))
                                                <a class="btn-link" href="{{ route('purchases.create', ['item_id' => $item->id, 'recommendation' => 1]) }}">Ajukan pengadaan <x-icon name="arrow"/></a>
                                            @else
                                                <a class="btn-link" href="{{ route('inventory.show', $item) }}#rencana-pasokan">Rencana pasokan <x-icon name="arrow"/></a>
                                            @endif
                                        @endif
                                    </td>
                                    <td class="text-right tabular-nums">{{ App\Support\Format::qty($row['need']) }} {{ $row['unit'] }}</td>
                                    <td class="text-right tabular-nums">{{ App\Support\Format::qty($row['free_stock']) }} {{ $row['unit'] }}</td>
                                    <td class="text-right tabular-nums">{{ App\Support\Format::qty($row['issued']) }} {{ $row['unit'] }}</td>
                                    <td class="text-right tabular-nums">
                                        {{ App\Support\Format::qty($row['remaining']) }} {{ $row['unit'] }}
                                        @if($row['scheduled'] > 0)
                                            <span class="subtext">Terjadwal: {{ App\Support\Format::qty($row['scheduled']) }} {{ $row['unit'] }}</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table></div>

                    @can('warehouse.execute')
                        @if($urgentAdditions->isNotEmpty())
                            @foreach($urgentAdditions as $uRow)
                                @php
                                    $addition = $uRow['addition'];
                                    $uItem = $uRow['item'];
                                    $uQty = min((float) $addition->remaining, (float) $uItem->available);
                                @endphp
                                <form method="post" action="{{ route('warehouse.material.addition', $addition) }}" style="margin-top:12px;padding-top:12px;border-top:1px solid var(--border, #e5e7eb)">
                                    <x-token/>
                                    <p style="margin-bottom:8px"><strong>Tambahan mendesak: {{ $uItem->name }}</strong> · {{ $uRow['reason_label'] }} ({{ App\Support\Format::qty($addition->remaining) }} {{ $uRow['unit'] }})</p>
                                    <div class="form-grid">
                                        <x-field :dialog="'dialog-spk-detail-'.$work->id" :label="'Serahkan tambahan ('.$uRow['unit'].')'" name="quantity" :input-id="'detail-add-'.$addition->id" type="number" step="0.001" min="0.001" :max="$uQty" :value="$uQty" required/>
                                        <x-field :dialog="'dialog-spk-detail-'.$work->id" label="Catatan (opsional)" name="notes" :input-id="'detail-add-note-'.$addition->id" maxlength="2000"/>
                                    </div>
                                    <div class="form-actions" style="margin-top:8px">
                                        <button class="btn btn-primary btn-sm" type="submit">Serahkan tambahan</button>
                                    </div>
                                </form>
                            @endforeach
                        @endif
                    @endcan

                    <div class="form-actions dialog-actions" style="margin-top:14px">
                        <button type="button" class="btn btn-outline" data-dialog-close>Tutup</button>
                        @can('production.view')
                            <a class="btn btn-outline" href="{{ route('production.show', $work) }}">Buka halaman SPK</a>
                        @endcan
                    </div>
                </x-dialog>
            @endforeach

            @if($sub === 'kebutuhan' && auth()->user()->can('warehouse.manage'))
                @php
                    $hasSelectedPartial = collect($workOverviews)->contains(
                        fn ($ov) => ! $ov['can_schedule_full'] && in_array($ov['work']->id, (array) old('work_order_ids', []))
                    ) || (bool) old('allow_partial');
                @endphp
                <x-dialog id="dialog-schedule-delivery" title="Buat jadwal kirim bahan" class="dialog-wide">
                    <form method="post" action="{{ route('warehouse.deliveries.schedule') }}" class="payment-modal-form delivery-modal-stack"
                        data-schedule-delivery-form>
                        <x-token/>
                        <input type="hidden" name="_dialog" value="dialog-schedule-delivery">

                        <div class="delivery-date-row">
                            <x-field dialog="dialog-schedule-delivery" label="Tanggal pengiriman" name="scheduled_date" input-id="sched-date" type="date" :value="$defaultScheduleDate" required/>
                            <x-field dialog="dialog-schedule-delivery" label="Waktu" name="scheduled_time" input-id="sched-time" type="time" value="08:00" required/>
                            <div class="field">
                                <label for="sched-clerk">Petugas Gudang yang ditugaskan</label>
                                <select id="sched-clerk" name="assigned_to" required>
                                    @foreach($clerks as $clerk)
                                        <option value="{{ $clerk->id }}" @selected(old('assigned_to') == $clerk->id)>{{ $clerk->name }}</option>
                                    @endforeach
                                </select>
                                @error('assigned_to')<p class="field-error">{{ $message }}</p>@enderror
                            </div>
                        </div>

                        <div class="field">
                            <label>Pilih SPK</label>
                            <div class="delivery-spk-scroll"><table class="wh-compact-table">
                                <thead>
                                    <tr>
                                        <th style="width:36px"></th>
                                        <th>SPK &amp; Produk</th>
                                        <th>Jenis</th>
                                        <th>Tenggat &amp; Rek. kirim</th>
                                        <th>Kesiapan</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($workOverviews as $ov)
                                        @php
                                            $work = $ov['work'];
                                            $selectable = $ov['can_schedule_full'] || $ov['can_schedule_partial'];
                                        @endphp
                                        <tr>
                                            <td>
                                                <input type="checkbox" name="work_order_ids[]" value="{{ $work->id }}"
                                                    data-needs-partial="{{ $ov['can_schedule_full'] ? '0' : '1' }}"
                                                    @disabled(! $selectable)
                                                    @checked(in_array($work->id, (array) old('work_order_ids', $ov['can_schedule_full'] ? [$work->id] : [])) )
                                                    aria-label="Pilih {{ $work->number }}">
                                            </td>
                                            <td>
                                                <strong>{{ $work->number }}</strong>
                                                <span class="subtext">{{ $work->productionRequest?->item?->name ?? '—' }} · {{ $work->operator?->name ?? 'Operator' }}</span>
                                            </td>
                                            <td>{{ $ov['material_kind_count'] }} jenis</td>
                                            <td class="tabular-nums">
                                                <span>{{ $ov['deadline_date']?->translatedFormat('d M') ?? '—' }}</span>
                                                <span class="subtext">Rek. {{ $ov['recommended_date']->translatedFormat('d M') }}</span>
                                            </td>
                                            <td>
                                                <x-badge :value="$ov['readiness_label']" :tone="$ov['readiness_tone']"/>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="5"><span class="subtext">Tidak ada SPK dengan kebutuhan bahan yang siap dijadwalkan.</span></td></tr>
                                    @endforelse
                                </tbody>
                            </table></div>
                            @error('work_order_ids')<p class="field-error">{{ $message }}</p>@enderror
                        </div>

                        <div class="delivery-options-stack" data-delivery-options-stack @unless($hasSelectedPartial) hidden @endunless>
                            <div data-partial-wrap @unless($hasSelectedPartial) hidden @endunless>
                                <label class="checkbox-line">
                                    <input type="checkbox" name="allow_partial" value="1" @checked(old('allow_partial'))>
                                    <span>Izinkan penjadwalan sebagian untuk SPK yang stoknya belum penuh</span>
                                </label>
                            </div>
                        </div>

                        <x-field dialog="dialog-schedule-delivery" label="Catatan pengiriman (opsional)" name="notes" input-id="sched-notes" type="textarea" rows="2" maxlength="2000" placeholder="Contoh: kirim lebih dulu, bahan ditunggu Operator"/>

                        @if(old('_dialog') === 'dialog-schedule-delivery')
                            @error('operation')<p class="field-error">{{ $message }}</p>@enderror
                        @endif

                        <div class="form-actions dialog-actions">
                            <button type="button" class="btn btn-outline" data-dialog-close>Batal</button>
                            <button type="submit" class="btn btn-primary" @disabled($workOverviews->isEmpty() || $clerks->isEmpty())>Simpan jadwal</button>
                        </div>
                    </form>
                </x-dialog>
            @endif
        </section>
    @else
        <section class="panel section-gap" id="pengiriman">
            <div class="panel-header">
                <div>
                    <h2>Penyerahan pesanan pelanggan</h2>
                    <p>Pesanan yang menunggu diserahkan dan yang sudah selesai diterima.</p>
                </div>
            </div>
            <nav class="tabs" aria-label="Submenu penyerahan pelanggan">
                <a class="tab {{ $sub === 'aktif' ? 'active' : '' }}" href="{{ route('warehouse.tasks', ['group' => 'out', 'tab' => 'pelanggan', 'sub' => 'aktif'] + request()->only('q')) }}">Aktif <span class="count-pill">{{ $orders->count() }}</span></a>
                <a class="tab {{ $sub === 'riwayat' ? 'active' : '' }}" href="{{ route('warehouse.tasks', ['group' => 'out', 'tab' => 'pelanggan', 'sub' => 'riwayat'] + request()->only('q')) }}">Riwayat <span class="count-pill">{{ $outboundHistory->count() }}</span></a>
            </nav>
            <x-filter-bar :action="route('warehouse.tasks')" :reset="request()->filled('q') ? route('warehouse.tasks',['group'=>'out','tab'=>'pelanggan','sub'=>$sub]) : null" :count="($sub === 'riwayat' ? $outboundHistory->count().' riwayat' : $orders->count().' pesanan')" :label="$sub === 'riwayat' ? 'Cari riwayat barang keluar' : 'Cari pesanan untuk diserahkan'">
                <input type="hidden" name="group" value="out">
                <input type="hidden" name="tab" value="pelanggan">
                <input type="hidden" name="sub" value="{{ $sub }}">
                <x-search-input label="Nomor dokumen, pesanan, atau pelanggan" placeholder="Nomor atau pelanggan" :value="request('q')"/>
            </x-filter-bar>
            @if($sub === 'riwayat')
                <div class="table-wrap"><table class="outbound-order-table" role="table" aria-label="Riwayat penyerahan pesanan">
                    <thead role="rowgroup"><tr role="row"><th role="columnheader">Pesanan / produk</th><th role="columnheader">Pelanggan</th><th role="columnheader" class="text-right">Jumlah</th><th role="columnheader">Status</th><th role="columnheader">Metode</th><th role="columnheader" class="text-right">Aksi</th></tr></thead>
                    <tbody>
                        @forelse($outboundHistory as $shipment)
                            @php
                                $order = $shipment->order;
                                $detail = route('orders.show', ['order' => $order, 'list' => ['group' => 'out', 'tab' => 'pelanggan', 'sub' => 'riwayat'] + request()->only('q')]);
                                $shippedQty = (int) $shipment->lines->sum('quantity');
                                $receiver = $shipment->diterima_oleh ?: $shipment->recipient;
                                $productNames = $shipment->lines->map(fn ($sl) => $sl->orderLine?->name)->filter()->unique()->join(', ');
                                $proofUrl = $shipment->bukti_penerimaan_path
                                    ? route('attachments.show', ['shipment-receipt-proof', $shipment->id, 'preview' => 1])
                                    : ($shipment->bukti_keluar_path ? route('attachments.show', ['shipment-dispatch-proof', $shipment->id, 'preview' => 1]) : null);
                            @endphp
                            <tr role="row" class="outbound-order">
                                <td role="cell">
                                    <a class="document-link" href="{{ $detail }}#penyerahan">{{ $order->number }}</a>
                                    <span class="subtext">{{ $productNames ?: $order->title }}</span>
                                    <span class="subtext">{{ $shipment->number }}</span>
                                </td>
                                <td role="cell" class="outbound-customer">
                                    {{ $order->customer_name }}
                                    @if($receiver && $receiver !== $order->customer_name)<span class="subtext">Diterima {{ $receiver }}</span>@endif
                                </td>
                                <td role="cell" class="text-right"><span class="outbound-mobile-label">Jumlah </span>{{ App\Support\Format::qty($shippedQty) }} pcs</td>
                                <td role="cell">
                                    <x-badge :value="$order->status === 'completed' ? 'Selesai' : $shipment->label" :tone="$order->status === 'completed' ? 'green' : 'blue'"/>
                                    @if($shipment->creator)<span class="subtext">Petugas {{ $shipment->creator->name }}</span>@endif
                                </td>
                                <td role="cell">
                                    {{ $order->delivery_label }}
                                    <span class="subtext">Selesai: {{ ($shipment->waktu_diterima ?? $shipment->waktu_kirim ?? $shipment->updated_at)->translatedFormat('d M Y') }}</span>
                                    @if($proofUrl)<a class="btn-link" href="{{ $proofUrl }}" target="_blank" rel="noopener">Lihat bukti</a>@endif
                                </td>
                                <td role="cell" class="text-right">
                                    <div class="table-actions">
                                        <a class="btn btn-outline btn-sm" href="{{ route('documents.show', ['delivery', $shipment->id]) }}" target="_blank" rel="noopener" aria-label="Cetak {{ $order->delivery_method === 'pickup' ? 'bukti pengambilan' : 'surat jalan' }} {{ $shipment->number }}"><x-icon name="print"/>Cetak</a>
                                        <a class="btn btn-outline btn-sm" href="{{ $detail }}#penyerahan">Detail</a>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6"><x-empty title="Belum ada riwayat barang keluar" :description="request()->filled('q') ? 'Periksa nomor dokumen, nomor pesanan, atau nama pelanggan.' : 'Penyerahan pesanan yang telah selesai diterima pelanggan akan tampil di sini.'" icon="bag"/></td></tr>
                        @endforelse
                    </tbody>
                </table></div>
            @else
                <div class="table-wrap"><table class="outbound-order-table" role="table" aria-label="Pesanan menunggu diserahkan">
                    <thead role="rowgroup"><tr role="row"><th role="columnheader">Pesanan / produk</th><th role="columnheader">Pelanggan</th><th role="columnheader" class="text-right">Di Gudang</th><th role="columnheader">Status</th><th role="columnheader">Metode</th><th role="columnheader" class="text-right">Aksi</th></tr></thead>
                    <tbody role="rowgroup">
                        @forelse($orders as $order)
                            @php
                                $readyToShip = $order->outstanding === 0 && $order->available_to_ship > 0;
                                $inTransit = $order->shipments->contains(fn ($shipment) => $shipment->awaiting_receipt);
                                $whDue = $order->effectiveDueDate();
                                $next = App\Support\OrderNextStep::for($order);
                                $detail = route('orders.show',['order'=>$order,'list'=>['group'=>'out','tab'=>'pelanggan'] + request()->only('q')]);
                            @endphp
                            <tr role="row" class="outbound-order">
                                <td role="cell"><a class="document-link" href="{{ $detail }}#pengiriman">{{ $order->number }}</a><span class="subtext">{{ $order->lines->pluck('name')->join(', ') }}</span></td>
                                <td role="cell" class="outbound-customer">{{ $order->customer_name }}</td>
                                <td role="cell" class="text-right"><span class="outbound-mobile-label">Di Gudang </span>{{ App\Support\Format::qty($order->available_to_ship) }} / {{ App\Support\Format::qty($order->lines->sum(fn ($line) => $line->quantity - $line->delivered)) }} pcs</td>
                                <td role="cell"><x-badge :value="$readyToShip ? 'Siap diserahkan' : $order->label"/>
                                    <span class="subtext">{{ $next['title'] }}{{ $next['owner'] ? ' · '.$next['owner'] : '' }}</span>
                                    @if($readyToShip && $inTransit)<span class="subtext">Ada pengiriman menunggu penerimaan</span>@endif
                                </td>
                                <td role="cell">{{ $order->delivery_label }}@if($whDue)<span class="subtext">{{ $order->date_label }}: {{ $whDue->translatedFormat('d M Y') }}</span>@endif</td>
                                <td role="cell" class="text-right"><a class="btn btn-outline btn-sm" href="{{ $detail }}{{ ! $readyToShip && $inTransit ? '#retur-pelanggan' : '#pengiriman' }}">{{ $readyToShip && auth()->user()->can('sales.ship') ? 'Serahkan pesanan' : 'Lihat status' }}</a></td>
                            </tr>
                        @empty
                            <tr role="row"><td role="cell" colspan="6"><x-empty title="Tidak ada pesanan yang sesuai" :description="request()->filled('q') ? 'Periksa nomor pesanan atau nama pelanggan.' : 'Pesanan muncul setelah disahkan oleh Penjualan.'" icon="bag"/></td></tr>
                        @endforelse
                    </tbody>
                </table></div>
            @endif
        </section>
    @endif
@endif
@endsection
