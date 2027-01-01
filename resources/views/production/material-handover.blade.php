@php
    $transfers = $work->materialTransfers->loadMissing('lines.requirement.item', 'lines.receipts', 'lines.resolver', 'creator', 'issuer');
    $issuedTotal = round((float) $transfers->filter->issued_at->sum(fn ($t) => $t->lines->sum('quantity')), 3);
    $acceptedTotal = round((float) $transfers->filter->issued_at->sum(fn ($t) => $t->lines->sum('accepted')), 3);
    $discrepancyTotal = round((float) $transfers->filter->issued_at->sum(fn ($t) => $t->lines->sum('discrepancy_quantity')), 3);
    $transitRemaining = round((float) $transfers->filter->issued_at->sum(fn ($t) => $t->lines->sum('remaining')), 3);
    $returns = $work->materialReturns;
    $canRequestSrb = auth()->user()->canAny(['production.manage', 'production.operate'])
        && (auth()->user()->role !== 'operator' || $work->operator_id === auth()->id())
        && $work->status !== 'closed'
        && ($work->isHeld() || $work->stages->whereNotNull('started_at')->isNotEmpty());
    $returnableMaterials = $work->materials->filter(fn ($m) => $m->returnable > 0);
    $transitShortfalls = $work->materials->filter(fn ($m) => $m->transit_shortfall > 0);
    $firstPendingStb = $transfers->first(fn ($t) => $t->issued_at && ! $t->cancelled_at && $t->lines->contains(fn ($l) => $l->remaining > 0));
    $preparedStbs = $transfers->filter(fn ($t) => ! $t->issued_at && ! $t->cancelled_at);
    $firstPreparedStb = $preparedStbs->first();
    $materialsWithInitialLeft = $work->materials->filter(fn ($m) => $m->initial_remaining > 0);
@endphp

{{-- BLOK 1: Keterangan & Aksi Bahan ke/dari Gudang --}}
<section class="action-strip" id="aksi-bahan-gudang" aria-label="Aksi bahan ke dan dari Gudang">
    <div>
        <strong>Pengiriman &amp; penerimaan bahan (STB)</strong>
    </div>
    <div class="action-strip-buttons">
        @can('production.manage')
            @if($work->status !== 'closed' && ! $work->isHeld() && $work->status !== 'materials')
                <button type="button" class="btn btn-outline" data-dialog-open="dialog-request-addition">
                    <x-icon name="plus"/>Tambah bahan
                </button>
            @endif
        @endcan

        @if($canRequestSrb && $returnableMaterials->isNotEmpty())
            <button type="button" class="btn btn-outline" data-dialog-open="dialog-request-srb">
                <x-icon name="box"/>Kembalikan sisa bahan
            </button>
        @endif
    </div>
</section>

{{-- BLOK 2: Tabel Ringkas Kebutuhan Bahan SPK --}}
<section class="panel" id="kebutuhan-bahan-spk">
    <div class="panel-header">
        <div>
            <h2>Kebutuhan bahan SPK</h2>
        </div>
        <span class="count-pill">{{ $work->materials->count() }} bahan</span>
    </div>

    @if($transitShortfalls->isNotEmpty())
        <div class="panel-body">
            <div class="inline-note is-warning" role="alert">
                <strong>Kekurangan bahan fisik akibat selisih transit:</strong>
                @foreach($transitShortfalls as $shortMat)
                    <span>{{ $shortMat->item->name }} diterima fisik {{ App\Support\Format::qty($shortMat->physical_ready_for_initial) }} dari {{ App\Support\Format::qty($shortMat->initial) }} {{ $shortMat->item->unit }} (kurang <strong>{{ App\Support\Format::qty($shortMat->transit_shortfall) }} {{ $shortMat->item->unit }}</strong>).</span>
                @endforeach
                SPK tetap ditahan pada status <strong>Menunggu bahan</strong> sampai Kepala Produksi mengajukan bahan pengganti transit, Gudang menyerahkan, dan Produksi mengonfirmasi penerimaannya.
            </div>
        </div>
    @endif

    <div class="table-wrap">
        <table class="work-table spk-mat-table">
            <thead>
                <tr>
                    <th>Bahan</th>
                    <th class="text-right">Kebutuhan</th>
                    <th class="text-right">Dikirim</th>
                    <th class="text-right">Diterima</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
            @foreach($work->materials as $m)
                @php
                    $additionalQty = round((float) $m->quantity - (float) $m->initial, 3);
                    $receivedQty = $work->requires_material_receipt ? $m->physical_ready_for_initial : (float) $m->issued;
                    $shortQty = max(0.0, round((float) $m->quantity - (float) $m->issued, 3));
                    $pendingTransitQty = max(0.0, round((float) $m->issued - $receivedQty - (float) $m->transit_loss - (float) $m->transit_waste, 3));
                @endphp
                <tr>
                    <td>
                        <strong>{{ $m->item->name }}</strong>
                        @can('warehouse.view')
                            <span class="subtext">Stok bebas: {{ App\Support\Format::qty($m->item->available) }} {{ $m->item->unit }}</span>
                        @endcan
                    </td>
                    <td class="text-right tabular-nums">
                        <strong>{{ App\Support\Format::qty($m->quantity) }}</strong> {{ $m->item->unit }}
                        @if($additionalQty > 0)
                            <span class="subtext">+{{ App\Support\Format::qty($additionalQty) }} tambahan</span>
                        @endif
                    </td>
                    <td class="text-right tabular-nums">{{ App\Support\Format::qty($m->issued) }} {{ $m->item->unit }}</td>
                    <td class="text-right tabular-nums">{{ App\Support\Format::qty($receivedQty) }} {{ $m->item->unit }}</td>
                    <td>
                        @if($m->transit_shortfall > 0)
                            <x-badge :value="'Kurang '.App\Support\Format::qty($m->transit_shortfall)" tone="red"/>
                        @elseif($pendingTransitQty > 0)
                            <x-badge value="Dalam transit" tone="yellow"/>
                        @elseif($shortQty > 0)
                            <x-badge value="Menunggu dikirim" tone="yellow"/>
                        @else
                            <x-badge value="Lengkap" tone="green"/>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</section>

{{-- BLOK 3: Riwayat Dokumen STB & SRB (hanya tampil bila sudah ada dokumen untuk SPK ini; riwayat global ada di menu sidebar) --}}
@if($transfers->isNotEmpty())
<section class="panel" id="penerimaan-bahan">
    <div class="panel-header">
        <div>
            <h2>Riwayat STB</h2>
        </div>
        <a class="btn-link" href="{{ route('transfers.index') }}">Semua STB</a>
    </div>

    @if($issuedTotal > 0)
        <div class="panel-body">
            <div class="flow-meter" aria-label="Indikator progres fisik STB">
                <div class="flow-meter-stats">
                    <span>Dikeluarkan Gudang: <strong>{{ App\Support\Format::qty($issuedTotal) }}</strong></span>
                    <span>Diterima Produksi: <strong>{{ App\Support\Format::qty($acceptedTotal) }}</strong></span>
                    <span>Selisih selesai: <strong>{{ App\Support\Format::qty($discrepancyTotal) }}</strong></span>
                    <span class="{{ $transitRemaining > 0 ? 'text-red' : '' }}">Dalam transit: <strong>{{ App\Support\Format::qty($transitRemaining) }}</strong></span>
                </div>
                <div class="progress-track">
                    <div class="progress-fill {{ $transitRemaining <= 0 ? 'complete' : '' }}" style="width:{{ min(100, ($acceptedTotal + $discrepancyTotal) / $issuedTotal * 100) }}%"></div>
                </div>
            </div>
        </div>
    @endif

    <div class="table-wrap">
        <table class="work-table">
            <thead>
                <tr>
                    <th>Dokumen STB</th>
                    <th>Status</th>
                    <th>Keluar · Diterima · Selisih · Transit</th>
                    <th class="text-right">Tindakan</th>
                </tr>
            </thead>
            <tbody>
            @forelse($transfers as $transfer)
                @php
                    $pendingLine = $transfer->issued_at ? $transfer->lines->first(fn ($line) => $line->remaining > 0) : null;
                @endphp
                <tr>
                    <td>
                        <a class="document-link" href="{{ route('transfers.show', $transfer) }}">{{ $transfer->number }}</a>
                        <span class="subtext">{{ $transfer->created_at->format('d/m/Y H:i') }} · {{ $transfer->creator->name }}</span>
                    </td>
                    <td>
                        <x-badge :value="$transfer->label" :tone="$transfer->cancelled_at ? 'gray' : ($transfer->issued_at ? ($pendingLine ? 'yellow' : ($transfer->lines->contains(fn ($l) => (float) $l->discrepancy_quantity > 0) ? 'blue' : 'green')) : 'blue')"/>
                    </td>
                    <td>
                        @foreach($transfer->lines as $line)
                            <div>
                                <strong>{{ $line->requirement->item->name }}:</strong>
                                keluar {{ App\Support\Format::qty($transfer->issued_at ? $line->quantity : 0) }},
                                diterima {{ App\Support\Format::qty($line->accepted) }} {{ $line->requirement->item->unit }}
                                @if((float) $line->discrepancy_quantity > 0)
                                    · selisih selesai {{ App\Support\Format::qty($line->discrepancy_quantity) }}
                                @endif
                                @if($transfer->issued_at && $line->remaining > 0)
                                    <span class="text-red">({{ App\Support\Format::qty($line->remaining) }} transit)</span>
                                @endif
                            </div>
                        @endforeach
                    </td>
                    <td class="text-right">
                        <div class="table-actions">
                            @if($transfer->bukti_keluar_path)
                                <a class="btn btn-outline btn-sm" href="{{ route('attachments.show', ['transfer-dispatch-proof', $transfer->id, 'preview' => 1]) }}" target="_blank" rel="noopener">Bukti kirim</a>
                            @endif
                            <a class="btn btn-outline btn-sm" href="{{ route('transfers.show', $transfer) }}">
                                {{ $pendingLine && auth()->user()->canAny(['production.manage', 'production.operate']) ? 'Detail & Selisih' : 'Detail' }}
                            </a>
                            <a class="btn btn-outline btn-sm" href="{{ route('documents.show', ['transfer', $transfer->id, 'pdf' => 1]) }}">PDF</a>
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="4"><x-empty title="Belum ada dokumen STB" description="Gudang menyiapkan dan mengeluarkan bahan terlebih dahulu." icon="clipboard"/></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</section>
@endif

@if($returns->isNotEmpty())
<section class="panel" id="pengembalian-sisa-bahan">
    <div class="panel-header">
        <div>
            <h2>Riwayat SRB</h2>
        </div>
        <a class="btn-link" href="{{ route('returns.index') }}">Semua SRB</a>
    </div>
    <div class="table-wrap">
        <table class="work-table">
            <thead>
                <tr>
                    <th>Nomor SRB</th>
                    <th>Status</th>
                    <th>Bahan &amp; diterima Gudang</th>
                    <th class="text-right">Tindakan</th>
                </tr>
            </thead>
            <tbody>
            @forelse($returns as $return)
                <tr>
                    <td>
                        <a class="document-link" href="{{ route('returns.show', $return) }}">{{ $return->number }}</a>
                        <span class="subtext">{{ $return->creator->name }} · {{ $return->created_at->format('d/m/Y H:i') }}</span>
                    </td>
                    <td><x-badge :value="$return->label" :tone="$return->cancelled_at ? 'gray' : ($return->remaining <= 0 ? 'green' : 'yellow')"/></td>
                    <td>
                        @foreach($return->lines as $retLine)
                            <div>{{ $retLine->requirement->item->name }}: {{ App\Support\Format::qty($retLine->received) }} / {{ App\Support\Format::qty($retLine->quantity) }} {{ $retLine->requirement->item->unit }} diterima</div>
                        @endforeach
                    </td>
                    <td class="text-right">
                        <div class="table-actions">
                            <a class="btn btn-outline btn-sm" href="{{ route('returns.show', $return) }}">{{ $return->remaining > 0 && ! $return->cancelled_at && auth()->user()->can('warehouse.execute') ? 'Terima fisik' : 'Detail SRB' }}</a>
                            <a class="btn btn-outline btn-sm" href="{{ route('documents.show', ['return', $return->id, 'pdf' => 1]) }}">PDF</a>
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="4"><x-empty title="Belum ada dokumen pengembalian sisa bahan (SRB)" description="Sisa bahan layak dapat dikembalikan ke Gudang melalui pengajuan SRB." icon="box"/></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</section>
@endif

{{-- Modals untuk STB Receive, Prepare STB, dan Request SRB --}}
@foreach($transfers as $transfer)
    @php
        $pendingLines = $transfer->issued_at && ! $transfer->cancelled_at
            ? $transfer->lines->filter(fn ($line) => $line->remaining > 0)->values()
            : collect();
    @endphp
    @if($pendingLines->isNotEmpty() && $work->status !== 'closed' && auth()->user()->canAny(['production.manage', 'production.operate']))
        @php
            $stbInProofId = 'modal-stb-proof-all-'.$transfer->id;
            $stbReceiveSampleEnabled = App\Support\SampleMaterialProof::enabled();
            $stbReceiveSampleUrl = $stbReceiveSampleEnabled ? route('transfers.sample-receipt-proof', $transfer) : null;
            $stbPrev = [[
                'label' => 'Dokumen STB keluar Gudang ('.$transfer->number.')',
                'signer' => $transfer->issuer?->name,
                'time' => $transfer->issued_at?->format('d/m/Y H:i'),
                'url' => route('documents.show', ['transfer', $transfer->id]),
                'downloadUrl' => route('documents.show', ['transfer', $transfer->id, 'pdf' => 1]),
                'isPdf' => true,
            ]];
            if ($transfer->bukti_keluar_path) {
                array_unshift($stbPrev, [
                    'label' => 'Bukti serah bahan Gudang ('.$transfer->number.')',
                    'signer' => $transfer->issuer?->name,
                    'time' => $transfer->issued_at?->format('d/m/Y H:i'),
                    'url' => route('attachments.show', ['transfer-dispatch-proof', $transfer->id, 'preview' => 1]),
                    'downloadUrl' => route('attachments.show', ['transfer-dispatch-proof', $transfer->id]),
                    'isPdf' => str_ends_with(strtolower($transfer->bukti_keluar_path), '.pdf'),
                ]);
            }
            if ($transfer->ttd_pengirim_path) {
                $stbPrev[] = [
                    'label' => 'Tanda tangan penyerah Gudang',
                    'signer' => $transfer->issuer?->name,
                    'time' => $transfer->issued_at?->format('d/m/Y H:i'),
                    'url' => route('attachments.show', ['transfer-sender-sig', $transfer->id, 'preview' => 1]),
                    'downloadUrl' => route('attachments.show', ['transfer-sender-sig', $transfer->id]),
                    'isPdf' => false,
                ];
            }
        @endphp
        <x-dialog :id="'dialog-stb-receive-'.$transfer->id" :title="'Terima bahan · '.$transfer->number" class="dialog-wide">
            <div class="evidence-split">
                <form class="evidence-main form-stack payment-modal-form" method="post" action="{{ route('transfers.receive-all', $transfer) }}" enctype="multipart/form-data"
                    data-proof-form="stb-receipt" @if($stbReceiveSampleUrl) data-sample-url="{{ $stbReceiveSampleUrl }}" @endif data-order-number="{{ $transfer->number }}">
                    <x-token/>
                    <input type="hidden" name="_dialog" value="dialog-stb-receive-{{ $transfer->id }}">
                    <input type="hidden" name="use_sample_proof" value="0" data-use-sample-proof>
                    <p class="inline-note">Konfirmasi jumlah fisik yang diterima untuk seluruh bahan dalam transit pada {{ $transfer->number }}. Isi <strong>0</strong> bila belum tiba.</p>
                    <div class="form-grid payment-fields-grid">
                        @foreach($pendingLines as $idx => $pLine)
                            <input type="hidden" name="lines[{{ $idx }}][line_id]" value="{{ $pLine->id }}">
                            <x-field :label="$pLine->requirement->item->name.' (sisa '.App\Support\Format::qty($pLine->remaining).' '.$pLine->requirement->item->unit.')'"
                                :name="'lines['.$idx.'][quantity]'" type="number" step="0.001" min="0" :max="$pLine->remaining" :value="$pLine->remaining" :dialog="'dialog-stb-receive-'.$transfer->id" :required="true"/>
                        @endforeach
                    </div>
                    <x-proof-field
                        name="bukti_terima"
                        :input-id="$stbInProofId"
                        label="Bukti penerimaan bahan (opsional)"
                        :sample-enabled="$stbReceiveSampleEnabled"
                        :dialog="'dialog-stb-receive-'.$transfer->id"
                        alt="Pratinjau bukti penerimaan bahan"
                    />
                    <x-field label="Kondisi fisik / catatan" name="notes" type="textarea" rows="2" maxlength="2000" :dialog="'dialog-stb-receive-'.$transfer->id" :required="true"/>
                    <x-dialog-actions>
                        <button class="btn btn-primary">Konfirmasi terima bahan</button>
                    </x-dialog-actions>
                </form>
                <x-evidence-panel
                    title="Acuan STB & contoh bukti"
                    :previous="$stbPrev"
                    sampleKind="stb"
                />
            </div>
        </x-dialog>
    @endif
@endforeach

@can('warehouse.execute')
    @if($work->status !== 'closed' && ! $work->isHeld() && $materialsWithInitialLeft->isNotEmpty())
        <x-dialog id="dialog-prepare-stb" title="Siapkan Dokumen STB Bahan Awal">
            <div class="form-stack">
                @foreach($materialsWithInitialLeft as $material)
                    <form class="form-grid" method="post" action="{{ route('transfers.prepare', $material) }}" style="padding-bottom:12px;border-bottom:1px solid var(--line);">
                        <x-token/>
                        <div class="full-width"><strong>{{ $material->item->name }}</strong> · sisa belum disiapkan {{ App\Support\Format::qty($material->initial_remaining) }} {{ $material->item->unit }}</div>
                        <x-field label="Jumlah ({{ $material->item->unit }})" name="quantity" type="number" step="0.001" min="0.001" :max="$material->initial_remaining" :value="$material->initial_remaining" :required="true"/>
                        <x-field label="Catatan persiapan" name="notes" :required="true"/>
                        <div class="full-width"><button class="btn btn-primary btn-sm">Buat dokumen persiapan STB</button></div>
                    </form>
                @endforeach
            </div>
        </x-dialog>
    @endif
@endcan

@if($canRequestSrb && $returnableMaterials->isNotEmpty())
    <x-dialog id="dialog-request-srb" title="Ajukan Pengembalian Sisa Bahan (SRB)" class="dialog-wide">
        <div class="evidence-split">
            <form class="evidence-main form-stack" method="post" action="{{ route('returns.request', $work) }}">
                <x-token/>
                <input type="hidden" name="_dialog" value="dialog-request-srb">
                <div class="form-grid">
                    @foreach($returnableMaterials->values() as $idx => $mat)
                        <input type="hidden" name="lines[{{ $idx }}][material_requirement_id]" value="{{ $mat->id }}">
                        <x-field label="{{ $mat->item->name }} (maks. {{ App\Support\Format::qty($mat->returnable) }} {{ $mat->item->unit }})"
                            name="lines[{{ $idx }}][quantity]" type="number" step="0.001" min="0" :max="$mat->returnable" :value="$mat->returnable" dialog="dialog-request-srb"/>
                    @endforeach
                </div>
                <x-field label="Kondisi sisa bahan & alasan pengembalian" name="notes" type="textarea" minlength="5" dialog="dialog-request-srb" :required="true"/>
                <x-dialog-actions><button class="btn btn-primary">Terbitkan dokumen SRB</button></x-dialog-actions>
            </form>
            <x-evidence-panel
                title="Pratinjau & contoh SRB"
                sampleKind="srb"
                :previous="[['label' => 'Alur persetujuan SRB', 'empty' => 'Tidak perlu tanda tangan pada form ini. Tanda tangan pengaju dan penerima tercantum pada dokumen bukti SRB cetak/PDF.']]"
            />
        </div>
    </x-dialog>
@endif
