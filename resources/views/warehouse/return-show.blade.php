@extends('layouts.app')
@section('title','Detail pengembalian sisa bahan')
@section('content')
@php
    $user = auth()->user();
    $work = $materialReturn->workOrder;
    $open = ! $materialReturn->cancelled_at && $materialReturn->remaining > 0;
    $canReceive = $open && $user->can('warehouse.execute');
    $canCancel = ! $materialReturn->cancelled_at && $work->status !== 'closed' && (float) $materialReturn->lines->sum('received') === 0.0
        && ($user->can('production.manage') || ($user->can('production.operate') && (int) $work->operator_id === (int) $user->id && (int) $materialReturn->created_by === (int) $user->id));
    $requestProof = $materialReturn->bukti_kirim_path;
    $receiptProofs = $materialReturn->lines->flatMap->receipts->filter(fn ($receipt) => $receipt->bukti_terima_path)->unique('bukti_terima_path')->sortBy('id')->values();
    $receiptSigns = $materialReturn->lines->flatMap->receipts->filter(fn ($receipt) => $receipt->ttd_penerima_path)->unique('ttd_penerima_path')->sortBy('id')->values();
    $pendingLineCount = $materialReturn->lines->filter(fn ($line) => $line->remaining > 0)->count();
@endphp
@can('warehouse.view')
    <a class="back-link" href="{{ route('warehouse.tasks', ['group' => 'in', 'tab' => 'sisa']) }}"><x-icon name="arrow"/>Kembali ke barang masuk</a>
@else
    <a class="back-link" href="{{ $user->role === 'operator' ? route('production.show', $work).'#pengembalian-sisa-bahan' : route('returns.index') }}"><x-icon name="arrow"/>Kembali ke {{ $user->role === 'operator' ? 'pekerjaan' : 'pengembalian bahan' }}</a>
@endcan

<section class="panel order-hero-card section-gap" aria-label="Ringkasan pengembalian bahan">
    <div class="order-hero-top">
        <div class="order-hero-title">
            <div class="detail-title">
                <h1>{{ $materialReturn->number }}</h1>
                <x-badge :value="$materialReturn->label" :tone="$materialReturn->cancelled_at ? 'gray' : ($open ? 'yellow' : 'green')"/>
            </div>
            <p class="order-hero-sub">{{ $work->number }} · {{ $work->productionRequest?->item?->name ?? 'Produksi' }}</p>
        </div>
        <div class="next-action-buttons order-hero-actions">
            <a class="btn btn-outline" target="_blank" rel="noopener" href="{{ route('documents.show', ['return', $materialReturn->id]) }}"><x-icon name="print"/>Cetak surat</a>
            <a class="btn btn-outline" href="{{ route('documents.show', ['return', $materialReturn->id, 'pdf' => 1]) }}"><x-icon name="download"/>PDF</a>
        </div>
    </div>

    <dl class="order-hero-kpis delivery-hero-kpis">
        <div>
            <dt>Diajukan oleh</dt>
            <dd>{{ $materialReturn->creator->name }}<span class="subtext">{{ $materialReturn->created_at->translatedFormat('d M Y · H:i') }} WIB</span></dd>
        </div>
        <div>
            <dt>Rincian bahan</dt>
            <dd class="tabular-nums">{{ $materialReturn->lines->count() }} jenis bahan<span class="subtext">@if($materialReturn->cancelled_at)Dibatalkan {{ $materialReturn->canceller?->name }}@elseif($open){{ $pendingLineCount }} jenis menunggu diambil @else Semua sudah masuk stok @endif</span></dd>
        </div>
        <div>
            <dt>Catatan</dt>
            <dd>{{ $materialReturn->notes }}</dd>
        </div>
    </dl>

    @if($user->can('production.view') || $requestProof || $materialReturn->ttd_pengirim_path || $receiptProofs->isNotEmpty() || $receiptSigns->isNotEmpty())
        <div class="order-hero-meta">
            @can('production.view')
                <a class="btn btn-outline btn-sm" href="{{ route('production.show', $work) }}"><x-icon name="link"/>Buka {{ $work->number }}</a>
            @endcan
            @if($materialReturn->ttd_pengirim_path)
                <a class="btn btn-outline btn-sm" href="{{ route('attachments.show', ['return-sender-sig', $materialReturn->id, 'preview' => 1]) }}" target="_blank" rel="noopener">Tanda tangan pengaju</a>
            @endif
            @if($requestProof)
                <a class="btn btn-outline btn-sm" href="{{ route('attachments.show', ['return-request-proof', $materialReturn->id, 'preview' => 1]) }}" target="_blank" rel="noopener">Bukti dari Produksi</a>
            @endif
            @foreach($receiptProofs as $receipt)
                <a class="btn btn-outline btn-sm" href="{{ route('attachments.show', ['return-receipt-proof', $receipt->id, 'preview' => 1]) }}" target="_blank" rel="noopener">Bukti ambil{{ $receiptProofs->count() > 1 ? ' '.$loop->iteration : '' }}</a>
            @endforeach
            @foreach($receiptSigns as $receipt)
                <a class="btn btn-outline btn-sm" href="{{ route('attachments.show', ['return-receipt-sig', $receipt->id, 'preview' => 1]) }}" target="_blank" rel="noopener">Tanda tangan Gudang{{ $receiptSigns->count() > 1 ? ' '.$loop->iteration : '' }}</a>
            @endforeach
            @if($canCancel)
                <button type="button" class="btn btn-outline btn-sm" data-dialog-open="dialog-srb-cancel">Batalkan pengajuan</button>
            @endif
        </div>
    @endif
</section>

@if($canReceive)
    <section class="next-action-bar is-ready section-gap">
        <div class="next-action-copy">
            <span class="stat-icon tone-blue"><x-icon name="box"/></span>
            <div>
                <strong>Sisa bahan siap diambil di Produksi</strong>
                <p>Stok bahan baku bertambah setelah pengambilan dikonfirmasi.</p>
            </div>
        </div>
        <div class="next-action-buttons">
            <button type="button" class="btn btn-primary" data-dialog-open="dialog-srb-receive">Ambil sisa bahan</button>
        </div>
    </section>
@endif

<section class="panel delivery-detail-panel section-gap">
    <div class="panel-header">
        <div>
            <h2>Daftar bahan</h2>
        </div>
        <span class="count-pill">{{ $materialReturn->lines->count() }} jenis</span>
    </div>
    <div class="table-wrap">
        <table class="wh-compact-table return-lines-table">
            <thead>
                <tr>
                    <th>Bahan baku</th>
                    <th class="text-right">Diajukan</th>
                    <th class="text-right">Diterima</th>
                    <th>Penerimaan Gudang</th>
                </tr>
            </thead>
            <tbody>
            @foreach($materialReturn->lines as $line)
                @php
                    $unit = $line->requirement->item->unit;
                @endphp
                <tr>
                    <td><strong>{{ $line->requirement->item->name }}</strong></td>
                    <td class="text-right tabular-nums"><span class="outbound-mobile-label">Diajukan </span>{{ App\Support\Format::qty($line->quantity) }} {{ $unit }}</td>
                    <td class="text-right tabular-nums"><span class="outbound-mobile-label">Diterima </span><strong>{{ App\Support\Format::qty($line->received) }} {{ $unit }}</strong>@if($line->received > 0 && $line->remaining > 0)<span class="subtext">kurang {{ App\Support\Format::qty($line->remaining) }} {{ $unit }}</span>@endif</td>
                    <td>
                        @forelse($line->receipts as $receipt)
                            <div>
                                {{ $receipt->receiver->name }}
                                <span class="subtext">{{ $line->receipts->count() > 1 ? App\Support\Format::qty($receipt->quantity).' '.$unit.' · ' : '' }}{{ $receipt->created_at->translatedFormat('d M Y · H:i') }}</span>
                                @if($receipt->notes && $receipt->notes !== 'Diterima tanpa catatan.')<span class="subtext">{{ $receipt->notes }}</span>@endif
                            </div>
                        @empty
                            <x-badge :value="$materialReturn->cancelled_at ? 'Dibatalkan' : 'Belum diambil'" :tone="$materialReturn->cancelled_at ? 'gray' : 'yellow'"/>
                        @endforelse
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</section>

@if($canCancel)
    <x-dialog id="dialog-srb-cancel" title="Batalkan pengajuan pengembalian">
        <form class="form-stack" method="post" action="{{ route('returns.cancel', $materialReturn) }}">
            <x-token/>
            <input type="hidden" name="_dialog" value="dialog-srb-cancel">
            <p class="subtext">Bahan tetap berada di Produksi dan dapat diajukan lagi dengan jumlah yang benar.</p>
            <x-field label="Alasan pembatalan" name="reason" type="textarea" minlength="5" maxlength="2000" dialog="dialog-srb-cancel" :required="true"/>
            <x-dialog-actions><button class="btn btn-primary">Batalkan pengajuan</button></x-dialog-actions>
        </form>
    </x-dialog>
@endif

@if($canReceive)
    <x-dialog id="dialog-srb-receive" title="Ambil sisa bahan" class="dialog-payment">
        <x-evidence-panel :previous="[[
            'label' => 'Bukti dari Produksi',
            'signer' => $materialReturn->creator->name,
            'time' => $materialReturn->created_at->format('d/m/Y H:i'),
            'url' => $requestProof ? route('attachments.show', ['return-request-proof', $materialReturn->id, 'preview' => 1]) : null,
            'isPdf' => str_ends_with((string) $requestProof, '.pdf'),
        ]]"/>
        <form class="payment-modal-form" method="post" action="{{ route('returns.receive', $materialReturn) }}" enctype="multipart/form-data" data-proof-form="return-receipt" data-sample-url="{{ route('returns.sample-proof', $materialReturn) }}" data-order-number="{{ $materialReturn->number }}">
            <x-token/>
            <input type="hidden" name="_dialog" value="dialog-srb-receive">
            <input type="hidden" name="use_sample_proof" value="0" data-use-sample-proof>
            <p class="subtext">Cocokkan jumlah fisiknya. Ambil hanya bahan yang masih layak disimpan.</p>
            <div class="form-grid">
                @foreach($materialReturn->lines->where('remaining', '>', 0)->values() as $idx => $line)
                    <input type="hidden" name="lines[{{ $idx }}][line_id]" value="{{ $line->id }}">
                    <x-field label="{{ $line->requirement->item->name }} ({{ $line->requirement->item->unit }})" name="lines[{{ $idx }}][quantity]" type="number" step="0.001" min="0" :max="$line->remaining" :value="$line->remaining" dialog="dialog-srb-receive" :required="true"/>
                @endforeach
            </div>
            <x-field label="Catatan (opsional)" name="notes" maxlength="2000" placeholder="Kondisi atau lokasi simpan" dialog="dialog-srb-receive"/>
            <x-proof-field name="bukti_terima" inputId="srb-receive-proof" label="Bukti ambil bertanda tangan Produksi dan Gudang" :required="true" :sampleEnabled="App\Support\SampleHandoverProof::enabled()" dialog="dialog-srb-receive" alt="Pratinjau bukti ambil sisa bahan"/>
            <x-dialog-actions><button class="btn btn-primary">Konfirmasi pengambilan</button></x-dialog-actions>
        </form>
    </x-dialog>
@endif
@endsection
