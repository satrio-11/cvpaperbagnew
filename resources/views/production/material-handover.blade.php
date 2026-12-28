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
        <strong>Kebutuhan bahan awal otomatis diteruskan ke antrean Gudang saat SPK terbit.</strong>
        <p class="subtext">Gunakan tombol tindakan sejajar untuk meminta tambahan bahan, mengonfirmasi terima STB, atau mengembalikan sisa bahan layak (SRB).</p>
    </div>
    <div class="action-strip-buttons">
        @can('production.manage')
            @if($work->status !== 'closed' && ! $work->isHeld())
                <button type="button" class="btn btn-outline" data-dialog-open="dialog-request-addition">
                    <x-icon name="plus"/>Ajukan Bahan Tambahan ke Gudang
                </button>
            @endif
        @endcan

        @if($firstPendingStb && auth()->user()->canAny(['production.manage', 'production.operate']) && $work->status !== 'closed')
            <button type="button" class="btn btn-primary" data-dialog-open="dialog-stb-receive-{{ $firstPendingStb->id }}">
                <x-icon name="check"/>Terima Bahan (STB)
            </button>
        @endif

        @can('warehouse.execute')
            @if($work->status !== 'closed' && ! $work->isHeld())
                @if($materialsWithInitialLeft->isNotEmpty())
                    <button type="button" class="btn btn-outline" data-dialog-open="dialog-prepare-stb">
                        <x-icon name="clipboard"/>Siapkan Bahan Awal (STB)
                    </button>
                @endif
                @if($firstPreparedStb)
                    <a class="btn btn-primary" href="{{ route('transfers.show', $firstPreparedStb) }}">
                        <x-icon name="truck"/>Kirim STB {{ $firstPreparedStb->number }}
                    </a>
                @endif
            @endif
        @endcan

        @if($canRequestSrb && $returnableMaterials->isNotEmpty())
            <button type="button" class="btn btn-outline" data-dialog-open="dialog-request-srb">
                <x-icon name="box"/>Kembalikan Sisa Bahan (SRB)
            </button>
        @endif
    </div>
</section>

{{-- BLOK 2: Tabel Lebar Penuh Kebutuhan Bahan SPK --}}
<section class="panel" id="kebutuhan-bahan-spk">
    <div class="panel-header">
        <div>
            <h2>Kebutuhan &amp; Status Penerimaan Bahan SPK</h2>
            <p>Perbandingan kebutuhan awal, tambahan, pengeluaran Gudang, penerimaan fisik Produksi, dan kekurangan aktif.</p>
        </div>
        <span class="count-pill">{{ $work->materials->count() }} jenis bahan</span>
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
        <table class="work-table">
            <thead>
                <tr>
                    <th>Nama Bahan</th>
                    <th class="text-right">Kebutuhan Awal</th>
                    <th class="text-right">Tambahan</th>
                    <th class="text-right">Dikirim Gudang</th>
                    <th class="text-right">Diterima Produksi</th>
                    <th>Kurang / Status</th>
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
                        <span class="subtext">Stok bebas Gudang: {{ App\Support\Format::qty($m->item->available) }} {{ $m->item->unit }}</span>
                    </td>
                    <td class="text-right">{{ App\Support\Format::qty($m->initial) }} {{ $m->item->unit }}</td>
                    <td class="text-right">{{ App\Support\Format::qty($additionalQty) }} {{ $m->item->unit }}</td>
                    <td class="text-right"><strong>{{ App\Support\Format::qty($m->issued) }}</strong> {{ $m->item->unit }}</td>
                    <td class="text-right"><strong>{{ App\Support\Format::qty($receivedQty) }}</strong> {{ $m->item->unit }}</td>
                    <td>
                        @if($m->transit_shortfall > 0)
                            <x-badge :value="'Kurang transit '.App\Support\Format::qty($m->transit_shortfall).' '.$m->item->unit" tone="red"/>
                        @elseif($pendingTransitQty > 0)
                            <x-badge :value="App\Support\Format::qty($pendingTransitQty).' '.$m->item->unit.' dalam transit'" tone="yellow"/>
                        @elseif($shortQty > 0)
                            <x-badge :value="'Belum dikirim '.App\Support\Format::qty($shortQty).' '.$m->item->unit" tone="yellow"/>
                        @else
                            <x-badge value="Terpenuhi di Produksi" tone="green"/>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</section>

{{-- BLOK 3: Riwayat Dokumen STB & SRB --}}
<section class="panel" id="penerimaan-bahan">
    <div class="panel-header">
        <div>
            <h2>Riwayat Dokumen STB (Transfer Bahan Dua Pihak)</h2>
            <p>{{ $work->requires_material_receipt ? 'SPK terkunci sampai seluruh bahan awal diterima atau diselesaikan selisih transitnya.' : 'SPK historis memakai pencatatan lama tanpa penerimaan STB dua pihak.' }}</p>
        </div>
        <a class="btn-link" href="{{ route('transfers.index') }}">Semua dokumen STB</a>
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
                            @if($pendingLine && ! $transfer->cancelled_at && $work->status !== 'closed' && auth()->user()->canAny(['production.manage', 'production.operate']))
                                <button type="button" class="btn btn-primary btn-sm" data-dialog-open="dialog-stb-receive-{{ $transfer->id }}">Terima</button>
                            @endif
                            <a class="btn btn-outline btn-sm" href="{{ route('transfers.show', $transfer) }}">
                                {{ $pendingLine && auth()->user()->canAny(['production.manage', 'production.operate']) ? 'Selisih / Detail' : 'Detail STB' }}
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

<section class="panel" id="pengembalian-sisa-bahan">
    <div class="panel-header">
        <div>
            <h2>Riwayat Dokumen SRB (Pengembalian Sisa Material)</h2>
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
</section>

{{-- Modals untuk STB Receive, Prepare STB, dan Request SRB --}}
@foreach($transfers as $transfer)
    @php
        $pendingLine = $transfer->issued_at && ! $transfer->cancelled_at ? $transfer->lines->first(fn ($line) => $line->remaining > 0) : null;
    @endphp
    @if($pendingLine && $work->status !== 'closed' && auth()->user()->canAny(['production.manage', 'production.operate']))
        @php
            $stbInProofId = 'modal-stb-proof-'.$pendingLine->id;
            $stbInSigId = 'modal-preview-sig-stb-in-'.$pendingLine->id;
            $stbPrev = [[
                'label' => 'Tanda tangan pengirim Gudang ('.$transfer->number.')',
                'signer' => $transfer->issuer?->name,
                'time' => $transfer->issued_at?->format('d/m/Y H:i'),
                'url' => $transfer->ttd_pengirim_path ? route('attachments.show', ['transfer-sender-sig', $transfer->id, 'preview' => 1]) : null,
                'downloadUrl' => $transfer->ttd_pengirim_path ? route('attachments.show', ['transfer-sender-sig', $transfer->id]) : null,
                'isPdf' => false,
                'empty' => 'Petugas Gudang belum melampirkan tanda tangan digital pada pengeluaran STB ini.',
            ]];
        @endphp
        <x-dialog :id="'dialog-stb-receive-'.$transfer->id" :title="'Terima Bahan · '.$transfer->number" class="dialog-wide">
            <div class="evidence-split">
                <form class="evidence-main form-stack" method="post" action="{{ route('transfers.receive', $pendingLine) }}" enctype="multipart/form-data">
                    <x-token/>
                    <input type="hidden" name="_dialog" value="dialog-stb-receive-{{ $transfer->id }}">
                    <div class="inline-note receipt-summary">
                        <strong>{{ $pendingLine->requirement->item->name }}</strong> · Sisa transit: {{ App\Support\Format::qty($pendingLine->remaining) }} {{ $pendingLine->requirement->item->unit }}.
                    </div>
                    <div class="form-grid">
                        <x-field label="Jumlah diterima fisik ({{ $pendingLine->requirement->item->unit }})" name="quantity" type="number" step="0.001" min="0.001" :max="$pendingLine->remaining" :value="$pendingLine->remaining" :dialog="'dialog-stb-receive-'.$transfer->id" :required="true"/>
                        <x-field label="Kondisi fisik / catatan selisih" name="notes" maxlength="2000" :dialog="'dialog-stb-receive-'.$transfer->id" :required="true"/>
                        <x-field class="full-width" label="Unggah bukti foto / berita acara (opsional, JPG/PNG/PDF maks 5MB)" name="bukti_terima" :inputId="$stbInProofId" type="file" accept=".jpg,.jpeg,.png,.pdf"/>
                    </div>
                    <x-signature-pad name="signature_data" :inputId="'modal-sig-stb-in-'.$pendingLine->id" label="Tanda tangan penerima Produksi" :previewTarget="$stbInSigId"/>
                    <x-dialog-actions>
                        <button class="btn btn-primary">Konfirmasi diterima atas akun saya</button>
                    </x-dialog-actions>
                </form>
                <x-evidence-panel
                    title="Bukti Gudang &amp; pratinjau STB"
                    :previous="$stbPrev"
                    :liveUploadFor="$stbInProofId"
                    :liveSigId="$stbInSigId"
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
                <x-field label="Kondisi sisa bahan &amp; alasan pengembalian" name="notes" type="textarea" minlength="5" dialog="dialog-request-srb" :required="true"/>
                <x-signature-pad name="signature_data" :inputId="'sig-srb-out-'.$work->id" label="Tanda tangan pengaju Produksi" :previewTarget="'preview-sig-srb-out-'.$work->id"/>
                <x-dialog-actions><button class="btn btn-primary">Terbitkan dokumen SRB</button></x-dialog-actions>
            </form>
            <x-evidence-panel
                title="Pratinjau &amp; contoh SRB"
                :liveSigId="'preview-sig-srb-out-'.$work->id"
                sampleKind="srb"
                :previous="[['label' => 'Alur persetujuan SRB', 'empty' => 'Tanda tangan pengaju akan tampil di dokumen cetak SRB dan menjadi acuan petugas Gudang sebelum konfirmasi fisik.']]"
            />
        </div>
    </x-dialog>
@endif
