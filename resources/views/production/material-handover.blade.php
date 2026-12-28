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
@endphp

<section class="panel" id="penerimaan-bahan">
    <div class="panel-header">
        <div>
            <h2>Transfer Bahan Dua Pihak (STB) &amp; Status Transit</h2>
            <p>{{ $work->requires_material_receipt ? 'SPK terkunci sampai seluruh bahan awal diterima atau diselesaikan selisih transitnya.' : 'SPK historis memakai pencatatan lama tanpa penerimaan STB dua pihak.' }}</p>
        </div>
        <a class="btn-link" href="{{ route('transfers.index') }}">Semua dokumen STB</a>
    </div>

    @php($transitShortfalls = $work->materials->filter(fn ($m) => $m->transit_shortfall > 0))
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
                @php($pendingLine = $transfer->issued_at ? $transfer->lines->first(fn ($line) => $line->remaining > 0) : null)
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
                            <a class="btn btn-outline btn-sm" href="{{ route('transfers.show', $transfer) }}">
                                {{ $pendingLine && auth()->user()->canAny(['production.manage', 'production.operate']) ? 'Terima / selisih' : 'Detail STB' }}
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

    @can('warehouse.execute')
        @if($work->status !== 'closed' && ! $work->isHeld())
            @php($hasInitialPrepare = $work->materials->contains(fn ($m) => $m->initial_remaining > 0))
            @if($hasInitialPrepare)
                <div class="panel-body">
                    @foreach($work->materials as $material)
                        @if($material->initial_remaining > 0)
                            <details class="accordion">
                                <summary>Siapkan STB · {{ $material->item->name }} (sisa {{ App\Support\Format::qty($material->initial_remaining) }} {{ $material->item->unit }})</summary>
                                <form class="accordion-content form-grid" method="post" action="{{ route('transfers.prepare', $material) }}">
                                    <x-token/>
                                    <x-field label="Jumlah ({{ $material->item->unit }})" name="quantity" type="number" step="0.001" min="0.001" :max="$material->initial_remaining" :value="$material->initial_remaining" :required="true"/>
                                    <x-field label="Catatan persiapan / tanggal kebutuhan" name="notes" :required="true"/>
                                    <div class="full-width"><button class="btn btn-outline">Buat dokumen persiapan STB</button></div>
                                </form>
                            </details>
                        @endif
                    @endforeach
                </div>
            @endif
        @endif
    @endcan
</section>

<section class="panel" id="pengembalian-sisa-bahan">
    <div class="panel-header">
        <div>
            <h2>Pengembalian Sisa Material Dua Pihak (SRB)</h2>
            <p>Produksi mengajukan pengembalian sisa bahan layak dari saldo SPK. Mutasi stok masuk Gudang baru terjadi saat Gudang mengonfirmasi penerimaan fisik.</p>
        </div>
        <a class="btn-link" href="{{ route('returns.index') }}">Semua dokumen SRB</a>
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
    @if($canRequestSrb && $returnableMaterials->isNotEmpty())
        <div class="panel-body">
            <details class="accordion">
                <summary>Ajukan pengembalian sisa bahan layak (SRB)</summary>
                <div class="accordion-content evidence-split">
                    <form class="evidence-main form-stack" method="post" action="{{ route('returns.request', $work) }}">
                        <x-token/>
                        <div class="form-grid">
                            @foreach($returnableMaterials->values() as $idx => $mat)
                                <input type="hidden" name="lines[{{ $idx }}][material_requirement_id]" value="{{ $mat->id }}">
                                <x-field label="{{ $mat->item->name }} (maks. {{ App\Support\Format::qty($mat->returnable) }} {{ $mat->item->unit }})"
                                    name="lines[{{ $idx }}][quantity]" type="number" step="0.001" min="0" :max="$mat->returnable" :value="$mat->returnable"/>
                            @endforeach
                        </div>
                        <x-field label="Kondisi sisa bahan &amp; alasan pengembalian" name="notes" type="textarea" minlength="5" :required="true"/>
                        <x-signature-pad name="signature_data" :inputId="'sig-srb-out-'.$work->id" label="Tanda tangan pengaju Produksi" :previewTarget="'preview-sig-srb-out-'.$work->id"/>
                        <div><button class="btn btn-primary">Terbitkan dokumen SRB</button></div>
                    </form>
                    <x-evidence-panel
                        title="Pratinjau &amp; contoh SRB"
                        :liveSigId="'preview-sig-srb-out-'.$work->id"
                        sampleKind="srb"
                        :previous="[['label' => 'Alur persetujuan SRB', 'empty' => 'Tanda tangan pengaju akan tampil di dokumen cetak SRB dan menjadi acuan petugas Gudang sebelum konfirmasi fisik.']]"
                    />
                </div>
            </details>
        </div>
    @endif
</section>
