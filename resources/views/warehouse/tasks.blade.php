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
                                    @if($latestSth->bukti_serah_path)
                                        <a class="subtext document-link" href="{{ route('attachments.show', ['handover-proof', $latestSth->id, 'preview' => 1]) }}" target="_blank" rel="noopener">Bukti jemput Produksi</a>
                                    @endif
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
                    $sthListM = $w->outputHandovers->loadMissing('creator');
                    $sthRemM = (int) $sthListM->sum('remaining');
                    $maxRecM = $sthRemM > 0 ? min($sthRemM, max(0, $w->final_passed - $w->received)) : (! $w->requires_material_receipt ? max(0, $w->final_passed - $w->received) : 0);
                    $latestPendingWhSth = $sthListM->first(fn ($h) => $h->remaining > 0) ?? $sthListM->last();
                    $whSthProofId = 'wh-sth-proof-'.$w->id;
                    $whSthSigId = 'preview-sig-wh-sth-in-'.$w->id;
                    $whSampleEnabled = App\Support\SampleHandoverProof::enabled();
                    $whPrev = [];
                    if ($latestPendingWhSth) {
                        $whPrev[] = [
                            'label' => 'Bukti kesepakatan Produksi & Gudang ('.$latestPendingWhSth->number.')',
                            'signer' => $latestPendingWhSth->creator?->name,
                            'time' => $latestPendingWhSth->created_at->format('d/m/Y H:i'),
                            'url' => $latestPendingWhSth->bukti_serah_path ? route('attachments.show', ['handover-proof', $latestPendingWhSth->id, 'preview' => 1]) : null,
                            'downloadUrl' => $latestPendingWhSth->bukti_serah_path ? route('attachments.show', ['handover-proof', $latestPendingWhSth->id]) : null,
                            'isPdf' => $latestPendingWhSth->bukti_serah_path && str_ends_with(strtolower($latestPendingWhSth->bukti_serah_path), '.pdf'),
                            'empty' => 'Produksi belum melampirkan berkas bukti penjemputan pada STH ini.',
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
                    <x-dialog :id="'dialog-wh-sth-'.$w->id" :title="'Konfirmasi jemput & terima · '.$w->number" class="dialog-wide">
                        <div class="evidence-split">
                            <form class="evidence-main form-stack" method="post" action="{{ route('warehouse.output', $w) }}" enctype="multipart/form-data" data-proof-form="sth-receipt" data-sample-url="{{ route('warehouse.output.sample-proof', $w) }}" data-order-number="{{ $w->number }}" data-confirm="Konfirmasi jumlah fisik hasil produksi yang dijemput dan diterima Gudang?">
                                <x-token/>
                                <input type="hidden" name="_dialog" value="dialog-wh-sth-{{ $w->id }}">
                                <input type="hidden" name="use_sample_proof" value="0" data-use-sample-proof>
                                <p class="inline-note">{{ $w->productionRequest->item->name }} · {{ $w->productionRequest->type === 'custom' ? 'Custom (dialokasikan ke pesanan)' : 'Restock (masuk Ready Stock)' }} · Maks. {{ $maxRecM }} pcs.</p>
                                <div class="form-grid">
                                    <x-field label="Jumlah diterima (pcs)" name="quantity" :input-id="'wh-sth-qty-'.$w->id" type="number" min="1" :max="$maxRecM" :value="$maxRecM" :dialog="'dialog-wh-sth-'.$w->id" :required="true"/>
                                    <x-field label="Catatan pemeriksaan fisik" name="notes" :input-id="'wh-sth-notes-'.$w->id" type="textarea" rows="2" minlength="5" :dialog="'dialog-wh-sth-'.$w->id" :required="true"/>
                                </div>
                                <x-proof-field
                                    name="bukti_terima"
                                    :inputId="$whSthProofId"
                                    label="Bukti terima fisik Gudang (opsional)"
                                    :sampleEnabled="$whSampleEnabled"
                                    :dialog="'dialog-wh-sth-'.$w->id"
                                    alt="Pratinjau bukti terima hasil Gudang"
                                />
                                <x-signature-pad name="signature_data" :inputId="'sig-wh-sth-in-'.$w->id" label="Tanda tangan penerima Gudang" :previewTarget="$whSthSigId"/>
                                <x-dialog-actions><button class="btn btn-primary">Konfirmasi penerimaan</button></x-dialog-actions>
                            </form>
                            <x-evidence-panel
                                title="Bukti Produksi & pratinjau"
                                :previous="$whPrev"
                                :liveUploadFor="$whSthProofId"
                                :liveSigId="$whSthSigId"
                                sampleKind="sth"
                            />
                        </div>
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
                                <td class="text-right">@can('production.view')<a class="btn-link" href="{{ route('production.show', $material->workOrder) }}#realisasi-bahan">Buka penyelesaian SPK</a>@else <span class="subtext">Menunggu penyelesaian SPK Produksi</span>@endcan</td>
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
    @php
        $workGroups = $materials->groupBy('work_order_id');
    @endphp
    <nav class="tabs panel section-gap" aria-label="Kategori barang keluar">
        <a class="tab {{ $tab === 'pelanggan' ? 'active' : '' }}" href="{{ route('warehouse.tasks', ['group' => 'out', 'tab' => 'pelanggan']) }}">Pesanan pelanggan <span class="count-pill">{{ $orders->count() }}</span></a>
        <a class="tab {{ $tab === 'bahan' ? 'active' : '' }}" href="{{ route('warehouse.tasks', ['group' => 'out', 'tab' => 'bahan']) }}">Bahan ke Produksi <span class="count-pill">{{ $workOverviews->count() }}</span></a>
    </nav>

    @if($tab === 'bahan')
        <section class="panel section-gap">
            <div class="panel-header">
                <div>
                    <h2>Bahan ke Produksi</h2>
                    <p>Penjadwalan dan pelaksanaan pengiriman bahan baku secara kolektif per jadwal menuju Area Produksi.</p>
                </div>
                <div class="table-actions">
                    @can('warehouse.manage')
                        <button type="button" class="btn btn-primary" data-dialog-open="dialog-schedule-delivery">Jadwalkan pengiriman</button>
                    @endcan
                </div>
            </div>

            <nav class="tabs" style="margin-bottom:14px" aria-label="Submenu bahan ke produksi">
                <a class="tab {{ $sub === 'kebutuhan' ? 'active' : '' }}" href="{{ route('warehouse.tasks', ['group' => 'out', 'tab' => 'bahan', 'sub' => 'kebutuhan']) }}">Kebutuhan <span class="count-pill">{{ $workOverviews->count() }}</span></a>
                <a class="tab {{ $sub === 'pengiriman' ? 'active' : '' }}" href="{{ route('warehouse.tasks', ['group' => 'out', 'tab' => 'bahan', 'sub' => 'pengiriman']) }}">Pengiriman <span class="count-pill">{{ $activeDeliveries->count() }}</span></a>
                <a class="tab {{ $sub === 'riwayat' ? 'active' : '' }}" href="{{ route('warehouse.tasks', ['group' => 'out', 'tab' => 'bahan', 'sub' => 'riwayat']) }}">Riwayat <span class="count-pill">{{ $historyDeliveries->count() + $legacyTransfers->count() }}</span></a>
            </nav>

            @if($sub === 'pengiriman')
                <div class="table-wrap"><table class="wh-compact-table">
                    <thead>
                        <tr>
                            <th>Tanggal &amp; waktu pengiriman</th>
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
                                    <span class="subtext">{{ $delivery->scheduled_date->translatedFormat('d M Y') }} · {{ $delivery->scheduled_time }} WIB · {{ $delivery->time_remaining_label }}@if($delivery->is_additional) · Tambahan mendesak @endif</span>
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
                                    <a class="btn btn-primary btn-sm" href="{{ route('warehouse.deliveries.show', $delivery) }}">Buka</a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5"><x-empty title="Belum ada pengiriman aktif" description="Kepala Gudang menjadwalkan pengiriman kolektif dari tab Kebutuhan atau tombol Jadwalkan pengiriman."/></td></tr>
                        @endforelse
                    </tbody>
                </table></div>
            @elseif($sub === 'riwayat')
                <div class="table-wrap"><table class="wh-compact-table">
                    <thead>
                        <tr>
                            <th>Dokumen / nomor pengiriman</th>
                            <th>Tanggal</th>
                            <th>Petugas Gudang</th>
                            <th>Jumlah SPK</th>
                            <th>Status penerimaan</th>
                            <th class="text-right">Detail dokumen</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($historyDeliveries as $delivery)
                            <tr>
                                <td>
                                    <a class="document-link" href="{{ route('warehouse.deliveries.show', $delivery) }}">{{ $delivery->number }}</a>
                                    @if($delivery->is_additional)
                                        <span class="subtext">Pengiriman tambahan</span>
                                    @endif
                                </td>
                                <td>
                                    {{ ($delivery->dispatched_at ?? $delivery->scheduled_date)->translatedFormat('d M Y') }}
                                    <span class="subtext">{{ $delivery->scheduled_time }} WIB</span>
                                </td>
                                <td>{{ $delivery->dispatcher?->name ?? $delivery->assignee?->name ?? '—' }}</td>
                                <td>
                                    <strong>{{ $delivery->spk_count }} SPK</strong>
                                    <span class="subtext">{{ $delivery->material_kind_count }} jenis bahan</span>
                                </td>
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
                                    <span class="subtext">Arsip STB langsung · {{ $transfer->workOrder->number }}</span>
                                </td>
                                <td>{{ $transfer->issued_at?->translatedFormat('d M Y H:i') }}</td>
                                <td>{{ $transfer->issuer?->name ?? 'Gudang' }}</td>
                                <td><strong>1 SPK</strong><span class="subtext">{{ $transfer->lines->count() }} jenis bahan</span></td>
                                <td><x-badge :value="$transfer->label" :tone="$hasTransit ? 'yellow' : 'green'"/></td>
                                <td class="text-right">
                                    <div class="table-actions" style="justify-content:flex-end">
                                        @if($transfer->bukti_keluar_path)
                                            <a class="btn btn-outline btn-sm" href="{{ route('attachments.show', ['transfer-dispatch-proof', $transfer->id, 'preview' => 1]) }}" target="_blank" rel="noopener">Lihat bukti kirim</a>
                                        @endif
                                        <a class="btn btn-outline btn-sm" href="{{ route('documents.show', ['transfer', $transfer->id]) }}" target="_blank" rel="noopener"><x-icon name="print"/>Cetak STB</a>
                                        <a class="btn btn-outline btn-sm" href="{{ route('transfers.show', $transfer) }}">Detail</a>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                        @if($historyDeliveries->isEmpty() && $legacyTransfers->isEmpty())
                            <tr><td colspan="6"><x-empty title="Belum ada riwayat pengiriman" description="Pengiriman yang telah diterima lengkap atau dibatalkan tampil di sini."/></td></tr>
                        @endif
                    </tbody>
                </table></div>
            @else
                <div class="table-wrap"><table class="wh-compact-table">
                    <thead>
                        <tr>
                            <th>Produk &amp; nomor SPK</th>
                            <th>Jumlah jenis bahan</th>
                            <th>Tenggat kebutuhan</th>
                            <th>Status kesiapan</th>
                            <th class="text-right">Detail</th>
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
                                </td>
                                <td class="text-right">
                                    <button type="button" class="btn btn-outline btn-sm" data-dialog-open="dialog-spk-detail-{{ $work->id }}">Detail</button>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5"><x-empty title="Tidak ada kebutuhan bahan aktif" description="Kebutuhan bahan muncul otomatis setelah Kepala Produksi menerbitkan SPK."/></td></tr>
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

            @can('warehouse.manage')
                @php
                    $hasSelectedPartial = collect($workOverviews)->contains(
                        fn ($ov) => ! $ov['can_schedule_full'] && in_array($ov['work']->id, (array) old('work_order_ids', []))
                    ) || (bool) old('allow_partial');
                    $initialDateHasRoutine = in_array(old('scheduled_date', $defaultScheduleDate), $routineDates ?? [], true) || (bool) old('is_additional');
                @endphp
                <x-dialog id="dialog-schedule-delivery" title="Jadwalkan pengiriman bahan kolektif" class="dialog-wide">
                    <form method="post" action="{{ route('warehouse.deliveries.schedule') }}" class="payment-modal-form delivery-modal-stack"
                        data-schedule-delivery-form data-routine-dates='@json($routineDates ?? [])'>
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
                            <label>Pilih SPK untuk pengiriman ini</label>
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

                        <div class="delivery-options-stack" data-delivery-options-stack @unless($hasSelectedPartial || $initialDateHasRoutine) hidden @endunless>
                            <div data-partial-wrap @unless($hasSelectedPartial) hidden @endunless>
                                <label class="checkbox-line">
                                    <input type="checkbox" name="allow_partial" value="1" @checked(old('allow_partial'))>
                                    <span>Izinkan penjadwalan sebagian untuk SPK yang stoknya belum penuh</span>
                                </label>
                            </div>
                            <div data-additional-wrap @unless($initialDateHasRoutine) hidden @endunless>
                                <label class="checkbox-line">
                                    <input type="checkbox" name="is_additional" value="1" data-additional-toggle @checked(old('is_additional'))>
                                    <span>Pengiriman tambahan mendesak (pada tanggal ini sudah terdapat jadwal pengiriman rutin)</span>
                                </label>
                            </div>
                        </div>

                        <div data-additional-reason-wrap @unless(old('is_additional')) hidden @endunless>
                            <x-field dialog="dialog-schedule-delivery" label="Alasan pengiriman tambahan (wajib jika mendesak)" name="additional_reason" input-id="sched-add-reason" maxlength="500" placeholder="Contoh: Kebutuhan mendesak / pengiriman sisa setelah pasokan datang / rework"/>
                        </div>

                        <x-field dialog="dialog-schedule-delivery" label="Catatan pengiriman (opsional)" name="notes" input-id="sched-notes" type="textarea" rows="2" maxlength="2000" placeholder="Instruksi penyiapan atau pengantaran ke Area Produksi"/>

                        @if(old('_dialog') === 'dialog-schedule-delivery')
                            @error('operation')<p class="field-error">{{ $message }}</p>@enderror
                        @endif

                        <div class="form-actions dialog-actions">
                            <button type="button" class="btn btn-outline" data-dialog-close>Batal</button>
                            <button type="submit" class="btn btn-primary" @disabled($workOverviews->isEmpty() || $clerks->isEmpty())>Simpan jadwal pengiriman</button>
                        </div>
                    </form>
                </x-dialog>
            @endcan
        </section>
    @else
        <section class="panel section-gap" id="pengiriman">
            <div class="panel-header">
                <div>
                    <h2>Penyerahan pesanan pelanggan</h2>
                    <p>{{ $sub === 'riwayat' ? 'Riwayat penyerahan dan pengiriman pesanan pelanggan yang telah selesai diterima.' : 'Pesanan aktif yang menunggu penyerahan atau konfirmasi penerimaan.' }}</p>
                </div>
            </div>
            <nav class="tabs" style="margin-bottom:14px" aria-label="Submenu penyerahan pelanggan">
                <a class="tab {{ $sub === 'aktif' ? 'active' : '' }}" href="{{ route('warehouse.tasks', ['group' => 'out', 'tab' => 'pelanggan', 'sub' => 'aktif'] + request()->only('q')) }}#pengiriman">Aktif <span class="count-pill">{{ $orders->count() }}</span></a>
                <a class="tab {{ $sub === 'riwayat' ? 'active' : '' }}" href="{{ route('warehouse.tasks', ['group' => 'out', 'tab' => 'pelanggan', 'sub' => 'riwayat'] + request()->only('q')) }}#pengiriman">Riwayat <span class="count-pill">{{ $outboundHistory->count() }}</span></a>
            </nav>
            <x-filter-bar :action="route('warehouse.tasks').'#pengiriman'" :reset="request()->filled('q') ? route('warehouse.tasks',['group'=>'out','tab'=>'pelanggan','sub'=>$sub]).'#pengiriman' : null" :count="($sub === 'riwayat' ? $outboundHistory->count().' riwayat' : $orders->count().' pesanan')" :label="$sub === 'riwayat' ? 'Cari riwayat barang keluar' : 'Cari pesanan untuk diserahkan'">
                <input type="hidden" name="group" value="out">
                <input type="hidden" name="tab" value="pelanggan">
                <input type="hidden" name="sub" value="{{ $sub }}">
                <x-search-input label="Nomor dokumen, pesanan, atau pelanggan" placeholder="Nomor atau pelanggan" :value="request('q')"/>
            </x-filter-bar>
            @if($sub === 'riwayat')
                <div class="table-wrap"><table class="wh-compact-table" role="table">
                    <thead>
                        <tr>
                            <th>Dokumen &amp; pesanan</th>
                            <th>Pelanggan &amp; penerima</th>
                            <th>Produk &amp; jumlah</th>
                            <th>Waktu selesai</th>
                            <th>Petugas Gudang</th>
                            <th class="text-right">Detail dokumen</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($outboundHistory as $shipment)
                            @php
                                $order = $shipment->order;
                                $detail = route('orders.show', ['order' => $order, 'list' => ['group' => 'out', 'tab' => 'pelanggan', 'sub' => 'riwayat'] + request()->only('q')]);
                                $shippedQty = (int) $shipment->lines->sum('quantity');
                                $productNames = $shipment->lines->map(fn ($sl) => $sl->orderLine?->name)->filter()->unique()->join(', ');
                                $proofUrl = $shipment->bukti_penerimaan_path
                                    ? route('attachments.show', ['shipment-receipt-proof', $shipment->id, 'preview' => 1])
                                    : ($shipment->bukti_keluar_path ? route('attachments.show', ['shipment-dispatch-proof', $shipment->id, 'preview' => 1]) : null);
                            @endphp
                            <tr>
                                <td>
                                    <a class="document-link" href="{{ $detail }}#penyerahan">{{ $shipment->number }}</a>
                                    <span class="subtext">{{ $order->number }} · {{ $order->delivery_label }}</span>
                                </td>
                                <td>
                                    <strong>{{ $order->customer_name }}</strong>
                                    <span class="subtext">Diterima: {{ $shipment->diterima_oleh ?: $shipment->recipient }}</span>
                                </td>
                                <td>
                                    <strong>{{ $productNames ?: $order->title }}</strong>
                                    <span class="subtext tabular-nums">{{ App\Support\Format::qty($shippedQty) }} pcs</span>
                                </td>
                                <td>
                                    {{ ($shipment->waktu_diterima ?? $shipment->waktu_kirim ?? $shipment->updated_at)->translatedFormat('d M Y H:i') }}
                                    @if($shipment->waktu_kirim)
                                        <span class="subtext">Keluar {{ $shipment->waktu_kirim->translatedFormat('d M H:i') }}</span>
                                    @endif
                                </td>
                                <td>
                                    {{ $shipment->creator?->name ?? '—' }}
                                    <div><x-badge :value="$order->status === 'completed' ? 'Selesai' : $shipment->label" :tone="$order->status === 'completed' ? 'green' : 'blue'"/></div>
                                </td>
                                <td class="text-right">
                                    <div class="table-actions" style="justify-content:flex-end">
                                        @if($proofUrl)
                                            <a class="btn btn-outline btn-sm" href="{{ $proofUrl }}" target="_blank" rel="noopener">Lihat bukti</a>
                                        @endif
                                        <a class="btn btn-outline btn-sm" href="{{ route('documents.show', ['delivery', $shipment->id]) }}" target="_blank" rel="noopener"><x-icon name="print"/>{{ $order->delivery_method === 'pickup' ? 'Bukti' : 'Surat jalan' }}</a>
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
                <div class="table-wrap"><table class="outbound-order-table" role="table">
                    <thead role="rowgroup"><tr role="row"><th role="columnheader">Pesanan / produk</th><th role="columnheader">Pelanggan</th><th role="columnheader" class="text-right">Teralokasi</th><th role="columnheader">Status penyerahan</th><th role="columnheader">Metode</th><th role="columnheader" class="text-right">Tindakan</th></tr></thead>
                    <tbody role="rowgroup">
                        @forelse($orders as $order)
                            @php
                                $readyToShip = $order->outstanding === 0 && $order->available_to_ship > 0;
                                $inTransit = $order->shipments->contains(fn ($shipment) => $shipment->awaiting_receipt);
                                $whDue = $order->effectiveDueDate();
                                $detail = route('orders.show',['order'=>$order,'list'=>['group'=>'out','tab'=>'pelanggan'] + request()->only('q')]);
                            @endphp
                            <tr role="row" class="outbound-order">
                                <td role="cell"><a class="document-link" href="{{ $detail }}#pengiriman">{{ $order->number }}</a><span class="subtext">{{ $order->lines->pluck('name')->join(', ') }}</span></td>
                                <td role="cell" class="outbound-customer">{{ $order->customer_name }}</td>
                                <td role="cell" class="text-right"><span class="outbound-mobile-label">Teralokasi </span>{{ App\Support\Format::qty($order->available_to_ship) }} pcs</td>
                                <td role="cell"><x-badge :value="$readyToShip ? 'Siap diserahkan' : ($inTransit ? 'Dikirim' : ($order->outstanding > 0 ? 'Menunggu pelunasan' : 'Menunggu alokasi'))"/>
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
