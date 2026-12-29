@extends('layouts.app')
@section('title','Detail serah terima bahan')
@section('content')
@php
    $user = auth()->user();
    $isOperator = $user->role === 'operator';
    $totalOut = round((float) ($transfer->issued_at ? $transfer->lines->sum('quantity') : 0), 3);
    $totalAccepted = round((float) $transfer->lines->sum('accepted'), 3);
    $totalDiscrepancy = round((float) $transfer->lines->sum('discrepancy_quantity'), 3);
    $totalRemaining = round((float) ($transfer->issued_at ? $transfer->lines->sum('remaining') : 0), 3);
    $pendingLineCount = $transfer->issued_at ? $transfer->lines->filter(fn ($l) => $l->remaining > 0)->count() : 0;
    $stbBadgeTone = $transfer->cancelled_at ? 'gray' : ($transfer->issued_at ? ($totalRemaining > 0 ? 'yellow' : 'green') : 'blue');
@endphp
<a class="back-link" href="{{ route('transfers.index') }}"><x-icon name="arrow"/>Kembali ke {{ $isOperator ? 'Penerimaan bahan' : 'serah terima bahan' }}</a>

<section class="panel order-hero-card section-gap" aria-label="Ringkasan dokumen STB">
    <div class="order-hero-top">
        <div class="order-hero-title">
            <div class="detail-title">
                <h1>{{ $transfer->number }}</h1>
                <x-badge :value="$transfer->label" :tone="$stbBadgeTone"/>
            </div>
            <p class="order-hero-sub">{{ $transfer->workOrder->number }} · {{ $transfer->workOrder->productionRequest?->item?->name ?? 'Produksi' }}@if($transfer->material_delivery_id && $transfer->delivery) · Pengiriman {{ $transfer->delivery->number }}@endif</p>
        </div>
        <div class="next-action-buttons order-hero-actions">
            <a class="btn btn-outline" target="_blank" rel="noopener" href="{{ route('documents.show', ['transfer', $transfer->id]) }}"><x-icon name="print"/>Cetak STB</a>
            <a class="btn btn-outline" href="{{ route('documents.show', ['transfer', $transfer->id, 'pdf' => 1]) }}"><x-icon name="download"/>PDF</a>
        </div>
    </div>

    <dl class="order-hero-kpis delivery-hero-kpis">
        <div>
            <dt>Penerima Produksi</dt>
            <dd>{{ $transfer->workOrder->operator->name }}</dd>
        </div>
        <div>
            <dt>Petugas Gudang</dt>
            <dd>{{ $transfer->issuer?->name ?? $transfer->creator->name }}<span class="subtext">{{ $transfer->issued_at ? 'Keluar '.$transfer->issued_at->translatedFormat('d M Y · H:i').' WIB' : 'Disiapkan '.$transfer->created_at->translatedFormat('d M Y · H:i').' WIB' }}</span></dd>
        </div>
        <div>
            <dt>Rincian bahan</dt>
            <dd class="tabular-nums">{{ $transfer->lines->count() }} jenis bahan<span class="subtext {{ $pendingLineCount > 0 ? 'text-red' : '' }}">@if($transfer->cancelled_at)Dibatalkan @elseif(! $transfer->issued_at)Belum keluar Gudang @elseif($pendingLineCount > 0){{ $pendingLineCount }} jenis dalam transit @else Semua diterima lengkap @endif</span></dd>
        </div>
    </dl>

    @if(auth()->user()->can('production.view') || ($transfer->material_delivery_id && $transfer->delivery) || $transfer->bukti_keluar_path || $transfer->ttd_pengirim_path || $transfer->notes)
        <div class="order-hero-meta">
            @can('production.view')
                <a class="btn btn-outline btn-sm" href="{{ route('production.show', $transfer->workOrder) }}"><x-icon name="link"/>Buka SPK {{ $transfer->workOrder->number }}</a>
            @endcan
            @if($transfer->material_delivery_id && $transfer->delivery)
                <a class="btn btn-outline btn-sm" href="{{ $user->can('warehouse.view') ? route('warehouse.deliveries.show', $transfer->delivery) : route('transfers.delivery', $transfer->delivery) }}">Pengiriman {{ $transfer->delivery->number }}</a>
            @endif
            @if($transfer->bukti_keluar_path)
                <a class="btn btn-outline btn-sm" href="{{ route('attachments.show', ['transfer-dispatch-proof', $transfer->id, 'preview' => 1]) }}" target="_blank" rel="noopener">Lihat bukti kirim</a>
            @endif
            @if($transfer->ttd_pengirim_path)
                <a class="btn btn-outline btn-sm" href="{{ route('attachments.show', ['transfer-sender-sig', $transfer->id, 'preview' => 1]) }}" target="_blank" rel="noopener">Tanda tangan Gudang</a>
            @endif
            @if($transfer->notes)
                <span class="subtext"><strong>Catatan:</strong> {{ $transfer->notes }}</span>
            @endif
        </div>
    @endif
</section>

@if(! $transfer->cancelled_at && $transfer->workOrder->status !== 'closed')
    @if(! $transfer->issued_at)
        @can('warehouse.execute')
            <section class="next-action-bar is-waiting section-gap">
                <div class="next-action-copy">
                    <span class="stat-icon tone-yellow"><x-icon name="truck"/></span>
                    <div>
                        <strong>Dokumen STB siap dikeluarkan dari Gudang</strong>
                        <p>Pastikan barang sudah disiapkan secara fisik. Pengeluaran STB mengurangi saldo stok Gudang satu kali.</p>
                    </div>
                </div>
                <div class="next-action-buttons">
                    <button type="button" class="btn btn-primary" data-dialog-open="dialog-stb-dispatch">Catat pengeluaran fisik</button>
                    <button type="button" class="btn btn-outline" data-dialog-open="dialog-stb-cancel">Batalkan persiapan</button>
                </div>
            </section>
        @endcan
    @elseif($totalRemaining > 0)
        <section class="next-action-bar is-ready section-gap">
            <div class="next-action-copy">
                <span class="stat-icon tone-blue"><x-icon name="clipboard"/></span>
                <div>
                    <strong>Menunggu konfirmasi terima fisik Produksi ({{ $pendingLineCount }} jenis dalam transit)</strong>
                    <p>Produksi mengonfirmasi barang tiba atau Kepala Produksi/Gudang mencatat selisih/hilang transit.</p>
                </div>
            </div>
            <div class="next-action-buttons">
                @php
                    $pendingLines = $transfer->lines->where('remaining', '>', 0)->values();
                @endphp
                @if(auth()->user()->can('production.operate') && (int) $transfer->workOrder->operator_id === (int) auth()->id())
                    <button type="button" class="btn btn-primary btn-sm" data-dialog-open="dialog-stb-receive-all">
                        Terima bahan
                    </button>
                @endif
                @can('transfers.discrepancy')
                    @foreach($pendingLines as $pendingLine)
                        <button type="button" class="btn btn-danger btn-sm" data-dialog-open="discrepancy-dialog-{{ $pendingLine->id }}">
                            {{ $pendingLines->count() > 1 ? 'Selisih · '.$pendingLine->requirement->item->name : 'Catat selisih / hilang transit' }}
                        </button>
                    @endforeach
                @endcan
            </div>
        </section>
    @endif
@endif

<section class="panel delivery-detail-panel section-gap">
    <div class="panel-header">
        <div>
            <h2>Daftar bahan STB</h2>
        </div>
        <span class="count-pill">{{ $transfer->lines->count() }} jenis</span>
    </div>

    <div class="table-wrap">
        <table class="wh-compact-table">
            <thead>
                <tr>
                    <th>Bahan baku</th>
                    <th class="text-right">Disiapkan</th>
                    <th class="text-right">Keluar</th>
                    <th class="text-right">Diterima</th>
                    <th class="text-right">Selisih selesai</th>
                    <th class="text-right">Sisa transit</th>
                </tr>
            </thead>
            <tbody>
            @foreach($transfer->lines as $line)
                @php
                    $unit = $line->requirement->item->unit ?: 'pcs';
                @endphp
                <tr>
                    <td><strong>{{ $line->requirement->item->name }}</strong></td>
                    <td class="text-right tabular-nums">{{ App\Support\Format::qty($line->quantity) }} {{ $unit }}</td>
                    <td class="text-right tabular-nums">{{ $transfer->issued_at ? App\Support\Format::qty($line->quantity).' '.$unit : '—' }}</td>
                    <td class="text-right tabular-nums"><strong>{{ App\Support\Format::qty($line->accepted) }} {{ $unit }}</strong></td>
                    <td class="text-right tabular-nums">{{ App\Support\Format::qty($line->discrepancy_quantity) }} {{ $unit }}</td>
                    <td class="text-right tabular-nums"><strong class="{{ $transfer->issued_at && $line->remaining > 0 ? 'text-red' : '' }}">{{ App\Support\Format::qty($transfer->issued_at ? $line->remaining : 0) }} {{ $unit }}</strong></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</section>

@if(! $transfer->issued_at && ! $transfer->cancelled_at)
    @can('warehouse.execute')
        @php
            $stbDispatchProofId = 'stb-out-proof-'.$transfer->id;
            $stbSampleEnabled = App\Support\SampleMaterialProof::enabled();
            $stbDispatchSampleUrl = $stbSampleEnabled ? route('transfers.sample-dispatch-proof', $transfer) : null;
        @endphp
        <x-dialog id="dialog-stb-dispatch" :title="'Catat barang keluar · '.$transfer->number" class="dialog-wide">
            <div class="evidence-split">
                <form class="evidence-main form-stack payment-modal-form" method="post" enctype="multipart/form-data" action="{{ route('transfers.dispatch', $transfer) }}"
                    data-proof-form="stb-dispatch" @if($stbDispatchSampleUrl) data-sample-url="{{ $stbDispatchSampleUrl }}" @endif data-order-number="{{ $transfer->number }}"
                    data-confirm="Barang fisik sudah keluar dari Gudang?">
                    <x-token/>
                    <input type="hidden" name="_dialog" value="dialog-stb-dispatch">
                    <input type="hidden" name="use_sample_proof" value="0" data-use-sample-proof>
                    <p class="inline-note">Pastikan barang sudah benar-benar diserahkan. Saldo Gudang akan berkurang satu kali.</p>
                    <x-proof-field
                        name="bukti_keluar"
                        :input-id="$stbDispatchProofId"
                        label="Bukti serah bahan keluar Gudang (opsional)"
                        :sample-enabled="$stbSampleEnabled"
                        dialog="dialog-stb-dispatch"
                        alt="Pratinjau bukti serah bahan keluar Gudang"
                    />
                    <x-signature-pad name="signature_data" :inputId="'sig-stb-out-'.$transfer->id" label="Tanda tangan petugas Gudang pengirim (opsional)" :previewTarget="'preview-sig-stb-out-'.$transfer->id"/>
                    <x-dialog-actions><button class="btn btn-primary">Catat pengeluaran fisik</button></x-dialog-actions>
                </form>
                <x-evidence-panel
                    title="Pratinjau & contoh dokumen STB"
                    :liveSigId="'preview-sig-stb-out-'.$transfer->id"
                    sampleKind="stb"
                    :previous="[['label' => 'Jejak pengeluaran Gudang', 'empty' => 'Setelah Anda melampirkan bukti atau menandatangani pengeluaran, dokumen dan bukti tampil bagi Produksi saat menerima STB.']]"
                />
            </div>
        </x-dialog>

        <x-dialog id="dialog-stb-cancel" title="Batalkan persiapan yang belum keluar">
            <form class="form-stack" method="post" action="{{ route('transfers.cancel', $transfer) }}">
                <x-token/>
                <input type="hidden" name="_dialog" value="dialog-stb-cancel">
                <x-field label="Alasan pembatalan" name="reason" minlength="5" dialog="dialog-stb-cancel" :required="true"/>
                <x-dialog-actions><button class="btn btn-outline">Batalkan persiapan tanpa mutasi stok</button></x-dialog-actions>
            </form>
        </x-dialog>
    @endcan
@endif

@php
    $pendingReceiveLines = $transfer->lines->where('remaining', '>', 0)->values();
@endphp
@if($transfer->issued_at && ! $transfer->cancelled_at && $pendingReceiveLines->isNotEmpty() && $transfer->workOrder->status !== 'closed' && auth()->user()->can('production.operate') && (int) $transfer->workOrder->operator_id === (int) auth()->id())
    @php
        $stbAllProofId = 'stb-proof-all-'.$transfer->id;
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
    <x-dialog id="dialog-stb-receive-all" :title="'Terima bahan · '.$transfer->number" class="dialog-wide">
        <div class="evidence-split">
            <form class="evidence-main form-stack payment-modal-form" method="post" action="{{ route('transfers.receive-all', $transfer) }}" enctype="multipart/form-data"
                data-proof-form="stb-receipt" @if($stbReceiveSampleUrl) data-sample-url="{{ $stbReceiveSampleUrl }}" @endif data-order-number="{{ $transfer->number }}">
                <x-token/>
                <input type="hidden" name="_dialog" value="dialog-stb-receive-all">
                <input type="hidden" name="use_sample_proof" value="0" data-use-sample-proof>
                <p class="inline-note">Konfirmasi jumlah fisik yang diterima di Produksi untuk semua bahan yang masih dalam transit. Isi <strong>0</strong> jika ada barang yang belum tiba.</p>
                <div class="form-grid payment-fields-grid">
                    @foreach($pendingReceiveLines as $idx => $pLine)
                        <input type="hidden" name="lines[{{ $idx }}][line_id]" value="{{ $pLine->id }}">
                        <x-field :label="$pLine->requirement->item->name.' (sisa '.App\Support\Format::qty($pLine->remaining).' '.$pLine->requirement->item->unit.')'"
                            :name="'lines['.$idx.'][quantity]'" type="number" step="0.001" min="0" :max="$pLine->remaining" :value="$pLine->remaining" dialog="dialog-stb-receive-all" :required="true"/>
                    @endforeach
                </div>
                <x-proof-field
                    name="bukti_terima"
                    :input-id="$stbAllProofId"
                    label="Bukti penerimaan bahan (opsional)"
                    :sample-enabled="$stbReceiveSampleEnabled"
                    dialog="dialog-stb-receive-all"
                    alt="Pratinjau bukti penerimaan bahan"
                />
                <x-field label="Kondisi fisik / catatan" name="notes" type="textarea" rows="2" maxlength="2000" dialog="dialog-stb-receive-all" :required="true"/>
                <x-dialog-actions><button class="btn btn-primary">Konfirmasi terima bahan</button></x-dialog-actions>
            </form>
            <x-evidence-panel
                title="Acuan STB & contoh bukti"
                :previous="$stbPrev"
                sampleKind="stb"
            />
        </div>
    </x-dialog>
@endif

@foreach($transfer->lines as $line)
    @if($transfer->issued_at && ! $transfer->cancelled_at && $line->remaining > 0 && $transfer->workOrder->status !== 'closed')
        @can('transfers.discrepancy')
            @php
                $discDialogId = 'discrepancy-dialog-'.$line->id;
            @endphp
            <x-dialog :id="$discDialogId" title="Selesaikan selisih transit · {{ $line->requirement->item->name }}">
                <form method="post" action="{{ route('transfers.discrepancy', $line) }}" enctype="multipart/form-data" class="form-stack" data-confirm="Tutup sisa transit tanpa menambah stok Gudang?">
                    <x-token/>
                    <input type="hidden" name="_dialog" value="{{ $discDialogId }}">
                    <div class="inline-note">Sisa transit terbuka: <strong>{{ App\Support\Format::qty($line->remaining) }} {{ $line->requirement->item->unit }}</strong>. Tindakan ini <strong>tidak menambah stok Gudang</strong> dan SPK akan tetap menahan status jika bahan pengganti masih dibutuhkan.</div>
                    <x-field label="Jumlah selisih ({{ $line->requirement->item->unit }})" name="quantity" type="number" step="0.001" min="0.001" :max="$line->remaining" :value="$line->remaining" :dialog="$discDialogId" :required="true"/>
                    <x-field label="Kategori penyelesaian" name="disposition" :dialog="$discDialogId" :required="true">
                        <select name="disposition" id="disposition-{{ $line->id }}" required>
                            @foreach(App\Models\MaterialTransferLine::DISPOSITIONS as $key => $label)
                                <option value="{{ $key }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </x-field>
                    <x-field label="Alasan & kronologi selisih transit" name="reason" type="textarea" minlength="5" :dialog="$discDialogId" :required="true"/>
                    <x-field label="Bukti foto / berita acara (opsional, JPG/PNG/PDF maks 5MB)" name="proof" type="file" accept=".jpg,.jpeg,.png,.pdf" :dialog="$discDialogId"/>
                    <x-dialog-actions>
                        <button class="btn btn-danger">Simpan penyelesaian transit</button>
                    </x-dialog-actions>
                </form>
            </x-dialog>
        @endcan
    @endif
@endforeach

<section class="panel delivery-detail-panel section-gap">
    <div class="panel-header">
        <div>
            <h2>Riwayat penerimaan &amp; selisih</h2>
        </div>
        <span class="count-pill">{{ $transfer->lines->sum(fn ($l) => $l->receipts->count() + ((float) $l->discrepancy_quantity > 0 ? 1 : 0)) }} catatan</span>
    </div>
    <div class="panel-body delivery-spk-list">
        @foreach($transfer->lines as $line)
            @php
                $unit = $line->requirement->item->unit ?: 'pcs';
            @endphp
            @foreach($line->receipts as $receipt)
                <div class="delivery-spk-card" style="padding:14px 18px">
                    <div class="delivery-spk-head" style="padding:0;background:transparent;border-bottom:0">
                        <div class="delivery-spk-title">
                            <strong>{{ $line->requirement->item->name }} · {{ App\Support\Format::qty($receipt->quantity) }} {{ $unit }}</strong>
                            <span class="subtext">Diterima oleh {{ $receipt->receiver->name }} · {{ $receipt->created_at->translatedFormat('d M Y · H:i') }} WIB @if($receipt->notes) · {{ $receipt->notes }}@endif</span>
                        </div>
                        @if($receipt->ttd_penerima_path || $receipt->bukti_terima_path)
                            <div class="delivery-spk-actions">
                                @if($receipt->ttd_penerima_path)
                                    <a class="btn btn-outline btn-sm" href="{{ route('attachments.show', ['transfer-receipt-sig', $receipt->id, 'preview' => 1]) }}" target="_blank" rel="noopener">Tanda tangan</a>
                                @endif
                                @if($receipt->bukti_terima_path)
                                    <a class="btn btn-outline btn-sm" href="{{ route('attachments.show', ['transfer-receipt-proof', $receipt->id, 'preview' => 1]) }}" target="_blank" rel="noopener">Lihat bukti terima</a>
                                @endif
                            </div>
                        @endif
                    </div>
                </div>
            @endforeach
            @if((float) $line->discrepancy_quantity > 0)
                <div class="inline-note">
                    <strong>Selisih transit · {{ $line->requirement->item->name }} ({{ App\Support\Format::qty($line->discrepancy_quantity) }} {{ $unit }}):</strong>
                    {{ $line->discrepancy_label }} oleh {{ $line->resolver?->name ?? '—' }} pada {{ $line->discrepancy_resolved_at?->format('d/m/Y H:i') ?? '—' }}. @if($line->discrepancy_reason) {{ $line->discrepancy_reason }}@endif
                    @if($line->discrepancy_proof_path)
                        <div class="heading-actions" style="margin-top:8px">
                            <a class="btn btn-outline btn-sm" href="{{ route('attachments.show', ['discrepancy', $line->id, 'preview' => 1]) }}" target="_blank" rel="noopener">Lihat bukti</a>
                            <a class="btn btn-outline btn-sm" href="{{ route('attachments.show', ['discrepancy', $line->id]) }}">Unduh bukti</a>
                        </div>
                    @endif
                </div>
            @endif
        @endforeach
        @if($transfer->lines->sum(fn ($l) => $l->receipts->count() + ((float) $l->discrepancy_quantity > 0 ? 1 : 0)) === 0)
            <p class="subtext">Belum ada penerimaan fisik di Produksi.</p>
        @endif
    </div>
</section>
@endsection
