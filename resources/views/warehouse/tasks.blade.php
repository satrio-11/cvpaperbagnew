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
    @php
        $workGroups = $materials->groupBy('work_order_id');
    @endphp
    <nav class="tabs panel section-gap" aria-label="Kategori barang keluar">
        <a class="tab {{ $tab === 'pelanggan' ? 'active' : '' }}" href="{{ route('warehouse.tasks', ['group' => 'out', 'tab' => 'pelanggan']) }}">Pesanan pelanggan <span class="count-pill">{{ $orders->count() }}</span></a>
        <a class="tab {{ $tab === 'bahan' ? 'active' : '' }}" href="{{ route('warehouse.tasks', ['group' => 'out', 'tab' => 'bahan']) }}">Bahan ke Produksi <span class="count-pill">{{ $workGroups->count() }}</span></a>
    </nav>

    @if($tab === 'bahan')
        <section class="panel section-gap">
            <div class="panel-header">
                <div><h2>Serahkan bahan ke Produksi</h2><p>Seluruh kebutuhan bahan per SPK diserahkan sekaligus dalam satu dokumen STB.</p></div>
                <span class="count-pill">{{ $workGroups->count() }}</span>
            </div>
            <div class="table-wrap"><table class="wh-compact-table">
                <thead><tr><th>Produk &amp; nomor SPK</th><th>Tanggal kebutuhan bahan</th><th>Kebutuhan bahan</th><th>Status</th><th class="text-right">Aksi</th></tr></thead>
                <tbody>
                    @forelse($workGroups as $workId => $workMaterials)
                        @php
                            $work = $workMaterials->first()->workOrder;
                            $matStart = $work->scheduleSlot?->start_date ?? $work->start_date;
                            $matDue = $work->scheduleSlot?->material_due_date ?? $work->start_date;
                            $showStartSeparately = $matStart && (! $matDue || $matStart->toDateString() !== $matDue->toDateString());

                            $issueLines = collect();
                            $totalNeeded = 0.0;
                            $totalIssued = 0.0;
                            $anyShort = false;
                            foreach ($workMaterials as $m) {
                                $totalNeeded += (float) $m->quantity;
                                $totalIssued += (float) $m->issued;
                                if ($m->initial_remaining > 0) {
                                    $canQty = min((float) $m->initial_remaining, (float) $m->item->available);
                                    if ($canQty < (float) $m->initial_remaining) {
                                        $anyShort = true;
                                    }
                                    $issueLines->push([
                                        'type' => 'initial',
                                        'requirement' => $m,
                                        'addition' => null,
                                        'item' => $m->item,
                                        'remaining' => (float) $m->initial_remaining,
                                        'canIssue' => $canQty,
                                        'short' => max(0, (float) $m->initial_remaining - (float) $m->item->available),
                                        'label' => $m->item->name,
                                    ]);
                                }
                                foreach ($m->additions->filter(fn ($a) => $a->remaining > 0) as $addition) {
                                    $canQty = $m->initial_remaining > 0 ? 0.0 : min((float) $addition->remaining, (float) $m->item->available);
                                    if ($m->initial_remaining <= 0 && $canQty < (float) $addition->remaining) {
                                        $anyShort = true;
                                    }
                                    $issueLines->push([
                                        'type' => 'addition',
                                        'requirement' => $m,
                                        'addition' => $addition,
                                        'item' => $m->item,
                                        'remaining' => (float) $addition->remaining,
                                        'canIssue' => $canQty,
                                        'short' => max(0, (float) $addition->remaining - (float) $m->item->available),
                                        'label' => $m->item->name.' ('.App\Models\MaterialAddition::REASONS[$addition->reason].')',
                                    ]);
                                }
                            }
                            $canIssueAny = $issueLines->contains(fn ($l) => $l['canIssue'] > 0);
                            $isSingleAdditionOnly = $issueLines->count() === 1 && $issueLines->first()['type'] === 'addition';
                            if ($totalIssued > 0 && $totalIssued < $totalNeeded) {
                                $workIssueStatus = ['Diserahkan sebagian', 'blue'];
                            } elseif ($anyShort && ! $canIssueAny) {
                                $workIssueStatus = ['Bahan kurang', 'red'];
                            } elseif ($anyShort) {
                                $workIssueStatus = ['Bahan kurang', 'red'];
                            } elseif ($canIssueAny) {
                                $workIssueStatus = ['Siap diserahkan', 'green'];
                            } else {
                                $workIssueStatus = ['Menunggu bahan', 'yellow'];
                            }
                        @endphp
                        <tr>
                            <td>
                                <a class="document-link" href="{{ route('production.show', $work) }}">{{ $work->productionRequest?->item?->name ?? '—' }}</a>
                                <span class="subtext">{{ $work->number }} · Operator: {{ $work->operator?->name ?? 'Produksi' }}</span>
                            </td>
                            <td class="tabular-nums">
                                @if($matDue)
                                    <strong>Tenggat: {{ $matDue->translatedFormat('d M Y') }}</strong>
                                    @if($showStartSeparately)<span class="subtext">Mulai: {{ $matStart->translatedFormat('d M Y') }}</span>@endif
                                @elseif($matStart)
                                    <strong>Mulai: {{ $matStart->translatedFormat('d M Y') }}</strong>
                                @else
                                    <span class="subtext">—</span>
                                @endif
                            </td>
                            <td>
                                @foreach($workMaterials as $m)
                                    @php
                                        $mRem = max(0, (float) $m->quantity - (float) $m->issued);
                                        $mShort = max(0, $mRem - (float) $m->item->available);
                                        $mExtra = (float) $m->quantity - (float) $m->initial;
                                    @endphp
                                    <div style="margin-bottom:4px">
                                        <strong>{{ $m->item->name }}</strong> · Sisa {{ App\Support\Format::qty($mRem) }} / {{ App\Support\Format::qty($m->quantity) }} {{ $m->item->unit }}
                                        <span class="subtext">Stok Gudang: {{ App\Support\Format::qty($m->item->available) }} {{ $m->item->unit }}@if($mShort > 0) · <strong class="text-red">Kurang {{ App\Support\Format::qty($mShort) }} {{ $m->item->unit }}</strong>@endif @if($mExtra > 0) · tambahan {{ App\Support\Format::qty($mExtra) }}@endif</span>
                                        @if($mShort > 0)
                                            @if(($purchasePlans->get($m->item_id)['suggested'] ?? 0) > 0 && auth()->user()->can('purchase.request'))
                                                <a class="btn-link" href="{{ route('purchases.create',['item_id'=>$m->item_id,'recommendation'=>1]) }}">Ajukan pembelian <x-icon name="arrow"/></a>
                                            @else
                                                <a class="btn-link" href="{{ route('inventory.show',$m->item) }}#rencana-pasokan">Rencana pasokan <x-icon name="arrow"/></a>
                                            @endif
                                        @endif
                                        @foreach($m->additions->filter(fn ($a) => $a->remaining > 0) as $addition)
                                            <span class="subtext">{{ App\Models\MaterialAddition::REASONS[$addition->reason] }} · {{ App\Support\Format::qty($addition->remaining) }} {{ $m->item->unit }}</span>
                                        @endforeach
                                    </div>
                                @endforeach
                            </td>
                            <td>
                                <x-badge :value="$workIssueStatus[0]" :tone="$workIssueStatus[1]"/>
                                <span class="subtext">{{ $workMaterials->count() }} jenis bahan</span>
                            </td>
                            <td class="text-right">
                                @can('warehouse.execute')
                                    @if($canIssueAny)
                                        @if($isSingleAdditionOnly)
                                            @php
                                                $onlyAdd = $issueLines->first()['addition'];
                                            @endphp
                                            <button type="button" class="btn btn-primary btn-sm" data-dialog-open="wh-add-dialog-{{ $onlyAdd->id }}">Serahkan bahan</button>
                                        @else
                                            <button type="button" class="btn btn-primary btn-sm" data-dialog-open="dialog-issue-work-{{ $work->id }}">Serahkan bahan</button>
                                        @endif
                                    @else
                                        <span class="subtext">{{ $anyShort ? 'Bahan kurang' : 'Menunggu bahan' }}</span>
                                    @endif
                                @else
                                    <span class="subtext">Pelaksanaan Petugas Gudang</span>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><x-empty title="Tidak ada bahan menunggu penyerahan" description="Kebutuhan bahan muncul dari SPK yang diterbitkan."/></td></tr>
                    @endforelse
                </tbody>
            </table></div>
            @can('warehouse.execute')
                @php
                    $sampleEnabled = App\Support\SampleMaterialProof::enabled();
                @endphp
                @foreach($workGroups as $workId => $workMaterials)
                    @php
                        $work = $workMaterials->first()->workOrder;
                        $issueLines = collect();
                        foreach ($workMaterials as $m) {
                            if ($m->initial_remaining > 0) {
                                $issueLines->push([
                                    'type' => 'initial',
                                    'requirement' => $m,
                                    'addition' => null,
                                    'item' => $m->item,
                                    'remaining' => (float) $m->initial_remaining,
                                    'canIssue' => min((float) $m->initial_remaining, (float) $m->item->available),
                                    'label' => $m->item->name,
                                ]);
                            }
                            foreach ($m->additions->filter(fn ($a) => $a->remaining > 0) as $addition) {
                                $issueLines->push([
                                    'type' => 'addition',
                                    'requirement' => $m,
                                    'addition' => $addition,
                                    'item' => $m->item,
                                    'remaining' => (float) $addition->remaining,
                                    'canIssue' => $m->initial_remaining > 0 ? 0.0 : min((float) $addition->remaining, (float) $m->item->available),
                                    'label' => $m->item->name.' ('.App\Models\MaterialAddition::REASONS[$addition->reason].')',
                                ]);
                            }
                        }
                        $canIssueAny = $issueLines->contains(fn ($l) => $l['canIssue'] > 0);
                        $isSingleAdditionOnly = $issueLines->count() === 1 && $issueLines->first()['type'] === 'addition';
                    @endphp
                    @if($canIssueAny && $isSingleAdditionOnly)
                        @php
                            $onlyEntry = $issueLines->first();
                            $addition = $onlyEntry['addition'];
                            $m = $onlyEntry['requirement'];
                            $addSummary = '<strong>'.e($m->item->name).'</strong> · '.e(App\Models\MaterialAddition::REASONS[$addition->reason]).' · '.e($addition->stage->name).($addition->qc_submission_id ? ' · QC #'.$addition->qc_submission_id : '').($addition->notes ? '<br>'.e($addition->notes) : '');
                        @endphp
                        <x-dialog :id="'wh-add-dialog-'.$addition->id" :title="'Serahkan bahan tambahan · '.$work->number" class="dialog-payment">
                            @include('warehouse.material-issue', [
                                'dialogId' => 'wh-add-dialog-'.$addition->id,
                                'inputPrefix' => 'wh-add-'.$addition->id,
                                'issueUrl' => route('warehouse.material.addition', $addition),
                                'previewUrl' => route('warehouse.material.addition.preview', $addition),
                                'sampleUrl' => route('warehouse.material.addition.sample-proof', $addition),
                                'quantity' => $addition->remaining,
                                'item' => $m->item,
                                'addition' => $addition,
                                'workOrder' => $work,
                                'summaryNote' => $addSummary,
                            ])
                        </x-dialog>
                    @elseif($canIssueAny)
                        @php
                            $workDialogId = 'dialog-issue-work-'.$work->id;
                            $workSampleUrl = $sampleEnabled ? route('warehouse.work.sample-proof', $work) : null;
                        @endphp
                        <x-dialog :id="$workDialogId" :title="'Serahkan bahan · '.$work->number" class="dialog-payment">
                            <form method="post" action="{{ route('warehouse.work.issue', $work) }}" enctype="multipart/form-data" class="payment-modal-form"
                                data-proof-form="work-issue" @if($workSampleUrl) data-sample-url="{{ $workSampleUrl }}" @endif data-order-number="{{ $work->number }}"
                                data-confirm="Konfirmasi seluruh bahan fisik yang diserahkan ke Produksi?">
                                <x-token/>
                                <input type="hidden" name="_dialog" value="{{ $workDialogId }}">
                                <input type="hidden" name="use_sample_proof" value="0" data-use-sample-proof>

                                <div class="payment-summary-strip" aria-label="Ringkasan penyerahan bahan SPK">
                                    <div>
                                        <span>Nomor SPK</span>
                                        <strong>{{ $work->number }}</strong>
                                    </div>
                                    <div>
                                        <span>Produk</span>
                                        <strong>{{ $work->productionRequest?->item?->name ?? 'Produksi' }}</strong>
                                    </div>
                                    <div class="is-highlight">
                                        <span>Operator tujuan</span>
                                        <strong>{{ $work->operator?->name ?? 'Produksi' }}</strong>
                                    </div>
                                </div>

                                <div class="form-grid payment-fields-grid">
                                    @foreach($issueLines as $idx => $entry)
                                        <input type="hidden" name="lines[{{ $idx }}][requirement_id]" value="{{ $entry['requirement']->id }}">
                                        @if($entry['addition'])
                                            <input type="hidden" name="lines[{{ $idx }}][addition_id]" value="{{ $entry['addition']->id }}">
                                        @endif
                                        <x-field
                                            :dialog="$workDialogId"
                                            :label="$entry['label'].' ('.$entry['item']->unit.')'"
                                            :name="'lines['.$idx.'][quantity]'"
                                            :input-id="'wh-work-qty-'.$work->id.'-'.$idx"
                                            type="number"
                                            step="0.001"
                                            min="0"
                                            :max="$entry['canIssue']"
                                            :value="$entry['canIssue']"
                                            :hint="'Kebutuhan '.App\Support\Format::qty($entry['requirement']->quantity).' · Sudah serah '.App\Support\Format::qty($entry['requirement']->issued).' · Sisa '.App\Support\Format::qty($entry['remaining']).' · Stok '.App\Support\Format::qty($entry['item']->available).' '.$entry['item']->unit"
                                            :required="true"
                                        />
                                    @endforeach
                                </div>

                                <x-proof-field
                                    name="bukti_keluar"
                                    :input-id="'wh-work-proof-'.$work->id"
                                    label="Bukti serah bahan (opsional)"
                                    :sample-enabled="$sampleEnabled"
                                    :dialog="$workDialogId"
                                    alt="Pratinjau bukti serah bahan"
                                />

                                <x-field :dialog="$workDialogId" label="Catatan penyerahan (opsional)" name="notes" :input-id="'wh-work-notes-'.$work->id" type="textarea" rows="2" maxlength="2000" placeholder="Kondisi kemasan, lot bahan, atau catatan serah terima"/>

                                @if(old('_dialog') === $workDialogId)
                                    @error('operation')<p class="field-error">{{ $message }}</p>@enderror
                                @endif

                                <div class="form-actions dialog-actions">
                                    <button type="button" class="btn btn-outline" data-dialog-close>Batal</button>
                                    <button class="btn btn-outline" type="submit" formaction="{{ route('warehouse.work.preview', $work) }}" formtarget="_blank" data-print-preview><x-icon name="print"/>Cetak STB</button>
                                    <button class="btn btn-primary" type="submit">Serahkan semua bahan</button>
                                </div>
                            </form>
                        </x-dialog>
                    @endif
                @endforeach
            @endcan
        </section>

        @if(($recentTransfers ?? collect())->isNotEmpty())
            <section class="panel section-gap">
                <div class="panel-header">
                    <div><h2>Riwayat serah bahan ke Produksi (STB)</h2><p>Dokumen pengeluaran bahan beserta bukti serah dan status penerimaan Produksi.</p></div>
                    <a class="btn-link" href="{{ route('transfers.index') }}">Semua dokumen STB <x-icon name="arrow"/></a>
                </div>
                <div class="table-wrap"><table class="wh-compact-table">
                    <thead><tr><th>Dokumen STB / SPK</th><th>Penerima Produksi</th><th>Bahan diserahkan</th><th>Status fisik</th><th class="text-right">Bukti &amp; dokumen</th></tr></thead>
                    <tbody>
                        @foreach($recentTransfers as $transfer)
                            @php
                                $hasTransit = $transfer->lines->contains(fn ($l) => $l->remaining > 0);
                                $latestReceiptProof = $transfer->lines->flatMap->receipts->filter(fn ($r) => (bool) $r->bukti_terima_path)->sortByDesc('id')->first();
                            @endphp
                            <tr>
                                <td>
                                    <a class="document-link" href="{{ route('transfers.show', $transfer) }}">{{ $transfer->number }}</a>
                                    <span class="subtext">{{ $transfer->workOrder->number }} · {{ $transfer->issued_at?->format('d/m/Y H:i') }}</span>
                                </td>
                                <td>
                                    <strong>{{ $transfer->workOrder->operator->name }}</strong>
                                    <span class="subtext">Penyerah: {{ $transfer->issuer?->name ?? 'Gudang' }}</span>
                                </td>
                                <td>
                                    @foreach($transfer->lines as $tLine)
                                        <span class="subtext">{{ $tLine->requirement->item->name }} · {{ App\Support\Format::qty($tLine->quantity) }} {{ $tLine->requirement->item->unit }}</span>
                                    @endforeach
                                </td>
                                <td><x-badge :value="$transfer->label" :tone="$hasTransit ? 'yellow' : 'green'"/></td>
                                <td class="text-right">
                                    <div class="table-actions" style="justify-content:flex-end">
                                        @if($transfer->bukti_keluar_path)
                                            <a class="btn btn-outline btn-sm" href="{{ route('attachments.show', ['transfer-dispatch-proof', $transfer->id, 'preview' => 1]) }}" target="_blank" rel="noopener">Lihat bukti kirim</a>
                                        @endif
                                        @if($latestReceiptProof)
                                            <a class="btn btn-outline btn-sm" href="{{ route('attachments.show', ['transfer-receipt-proof', $latestReceiptProof->id, 'preview' => 1]) }}" target="_blank" rel="noopener">Lihat bukti terima</a>
                                        @endif
                                        <a class="btn btn-outline btn-sm" href="{{ route('documents.show', ['transfer', $transfer->id]) }}" target="_blank" rel="noopener"><x-icon name="print"/>Cetak STB</a>
                                        <a class="btn btn-outline btn-sm" href="{{ route('transfers.show', $transfer) }}">Detail</a>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table></div>
            </section>
        @endif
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
