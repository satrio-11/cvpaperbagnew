@extends('layouts.app')
@section('title','Detail pengembalian sisa bahan')
@section('content')
<a class="back-link" href="{{ route('returns.index') }}"><x-icon name="arrow"/>Kembali ke pengembalian bahan</a>
<div class="page-heading">
    <div>
        <h1>{{ $materialReturn->number }}</h1>
        <p>{{ $materialReturn->workOrder->number }} · {{ $materialReturn->workOrder->operator->name }}</p>
    </div>
    <div class="heading-actions">
        <a class="btn btn-outline" target="_blank" rel="noopener" href="{{ route('documents.show', ['return', $materialReturn->id]) }}"><x-icon name="print"/>Cetak SRB</a>
        <a class="btn btn-outline" href="{{ route('documents.show', ['return', $materialReturn->id, 'pdf' => 1]) }}"><x-icon name="download"/>Unduh PDF</a>
    </div>
</div>

@if(! $materialReturn->cancelled_at && $materialReturn->remaining > 0)
    @can('warehouse.execute')
        <section class="next-action-bar is-ready section-gap">
            <div class="next-action-copy">
                <span class="stat-icon tone-blue"><x-icon name="box"/></span>
                <div>
                    <strong>Dokumen SRB menunggu konfirmasi penerimaan fisik Gudang</strong>
                    <p>Saldo stok Gudang baru bertambah setelah petugas Gudang mengonfirmasi fisik yang layak simpan melalui modal penerimaan.</p>
                </div>
            </div>
            <div class="next-action-buttons">
                @foreach($materialReturn->lines->where('remaining', '>', 0) as $line)
                    <button type="button" class="btn btn-primary btn-sm" data-dialog-open="dialog-srb-receive-{{ $line->id }}">Konfirmasi Terima · {{ $line->requirement->item->name }}</button>
                @endforeach
            </div>
        </section>
    @endcan
@endif

<section class="panel section-gap">
    <div class="panel-body">
        <x-badge :value="$materialReturn->label" :tone="$materialReturn->cancelled_at ? 'gray' : ($materialReturn->remaining <= 0 ? 'green' : 'yellow')"/>
        <p class="section-gap">
            Diajukan oleh <strong>{{ $materialReturn->creator->name }}</strong> pada {{ $materialReturn->created_at->format('d/m/Y H:i') }}.
            @if($materialReturn->cancelled_at)
                <br>Dibatalkan oleh {{ $materialReturn->canceller?->name }} pada {{ $materialReturn->cancelled_at->format('d/m/Y H:i') }}.
            @else
                <br>Stok Gudang hanya bertambah saat Petugas/Kepala Gudang mengonfirmasi penerimaan fisik.
            @endif
        </p>
        <div class="inline-note"><strong>Catatan pengajuan:</strong> {{ $materialReturn->notes }}</div>
        @can('production.view')
            <div class="heading-actions section-gap">
                <a class="btn-link" href="{{ route('production.show', $materialReturn->workOrder) }}"><x-icon name="link"/>Buka SPK sumber {{ $materialReturn->workOrder->number }}</a>
            </div>
        @endcan
    </div>

    <div class="table-wrap">
        <table class="work-table">
            <thead>
                <tr>
                    <th>Bahan</th>
                    <th>Diajukan kembali</th>
                    <th>Diterima Gudang</th>
                    <th>Menunggu terima</th>
                </tr>
            </thead>
            <tbody>
            @foreach($materialReturn->lines as $line)
                <tr>
                    <td><strong>{{ $line->requirement->item->name }}</strong><span class="subtext">{{ $line->requirement->item->unit }}</span></td>
                    <td>{{ App\Support\Format::qty($line->quantity) }}</td>
                    <td><strong>{{ App\Support\Format::qty($line->received) }}</strong></td>
                    <td>{{ App\Support\Format::qty($line->remaining) }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</section>

@if(! $materialReturn->cancelled_at)
    @can('warehouse.execute')
        @foreach($materialReturn->lines as $line)
            @if($line->remaining > 0)
                @php($srbProofId = 'srb-proof-'.$line->id)
                @php($srbSigPreviewId = 'preview-sig-srb-in-'.$line->id)
                @php($srbPrev = [[
                    'label' => 'Tanda tangan pengaju Produksi ('.$materialReturn->number.')',
                    'signer' => $materialReturn->creator?->name,
                    'time' => $materialReturn->created_at->format('d/m/Y H:i'),
                    'url' => $materialReturn->ttd_pengirim_path ? route('attachments.show', ['return-sender-sig', $materialReturn->id, 'preview' => 1]) : null,
                    'downloadUrl' => $materialReturn->ttd_pengirim_path ? route('attachments.show', ['return-sender-sig', $materialReturn->id]) : null,
                    'isPdf' => false,
                    'empty' => 'Pengaju Produksi belum membubuhkan tanda tangan digital pada dokumen SRB ini.',
                ]])
                <x-dialog :id="'dialog-srb-receive-'.$line->id" :title="'Konfirmasi penerimaan fisik · '.$line->requirement->item->name" class="dialog-wide">
                    <div class="evidence-split">
                        <form class="evidence-main form-stack" method="post" action="{{ route('returns.receive', $line) }}" enctype="multipart/form-data" data-confirm="Konfirmasi penerimaan fisik? Saldo stok Gudang akan bertambah.">
                            <x-token/>
                            <input type="hidden" name="_dialog" value="dialog-srb-receive-{{ $line->id }}">
                            <p class="inline-note">Sisa diajukan: {{ App\Support\Format::qty($line->remaining) }} {{ $line->requirement->item->unit }}. Hanya konfirmasi jumlah fisik yang layak disimpan kembali ke stok Gudang.</p>
                            <div class="form-grid">
                                <x-field label="Jumlah diterima fisik ({{ $line->requirement->item->unit }})" name="quantity" type="number" step="0.001" min="0.001" :max="$line->remaining" :value="$line->remaining" :dialog="'dialog-srb-receive-'.$line->id" :required="true"/>
                                <x-field label="Hasil pemeriksaan fisik &amp; lokasi penyimpanan" name="notes" minlength="5" maxlength="2000" :dialog="'dialog-srb-receive-'.$line->id" :required="true"/>
                                <x-field class="full-width" label="Unggah bukti fisik / foto penerimaan (opsional, JPG/PNG/PDF maks 5MB)" name="bukti_terima" :inputId="$srbProofId" type="file" accept=".jpg,.jpeg,.png,.pdf"/>
                            </div>
                            <x-signature-pad name="signature_data" :inputId="'sig-srb-in-'.$line->id" label="Tanda tangan penerima Gudang" :previewTarget="$srbSigPreviewId"/>
                            <x-dialog-actions><button class="btn btn-primary">Konfirmasi diterima Gudang</button></x-dialog-actions>
                        </form>
                        <x-evidence-panel
                            title="Bukti pengaju &amp; pratinjau"
                            :previous="$srbPrev"
                            :liveUploadFor="$srbProofId"
                            :liveSigId="$srbSigPreviewId"
                            sampleKind="srb"
                        />
                    </div>
                </x-dialog>
            @endif
        @endforeach
    @endcan
@endif

@foreach($materialReturn->lines as $line)
    <section class="panel section-gap">
        <div class="panel-header"><h2>Riwayat penerimaan Gudang · {{ $line->requirement->item->name }}</h2></div>
        <div class="panel-body">
            @forelse($line->receipts as $receipt)
                <div class="evidence-card section-gap">
                    <p><strong>{{ $receipt->receiver->name }}</strong> · {{ App\Support\Format::qty($receipt->quantity) }} {{ $line->requirement->item->unit }} · {{ $receipt->created_at->format('d/m/Y H:i') }}<br>{{ $receipt->notes }}</p>
                    @if($receipt->ttd_penerima_path || $receipt->bukti_terima_path)
                        <div class="heading-actions">
                            @if($receipt->ttd_penerima_path)
                                <a class="btn btn-outline btn-sm" href="{{ route('attachments.show', ['return-receipt-sig', $receipt->id, 'preview' => 1]) }}" target="_blank" rel="noopener">Lihat tanda tangan</a>
                            @endif
                            @if($receipt->bukti_terima_path)
                                <a class="btn btn-outline btn-sm" href="{{ route('attachments.show', ['return-receipt-proof', $receipt->id, 'preview' => 1]) }}" target="_blank" rel="noopener">Lihat bukti terima</a>
                            @endif
                        </div>
                    @endif
                </div>
            @empty
                <p class="subtext">Belum ada penerimaan fisik dicatat oleh Gudang.</p>
            @endforelse
        </div>
    </section>
@endforeach
@endsection
