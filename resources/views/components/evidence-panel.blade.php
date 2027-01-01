@props([
    'title' => 'Pratinjau & Jejak Bukti',
    'previous' => [],
    'liveUploadFor' => null,
    'liveSigId' => null,
    'sampleKind' => null,
    'sampleLabel' => 'Lihat Contoh Bukti',
])
@php
    $samples = [
        'surat-jalan' => [
            'title' => 'Contoh Surat Jalan & Paraf Pengeluaran Gudang',
            'file' => 'assets/samples/contoh-surat-jalan.svg',
            'caption' => 'Surat Jalan resmi mencantumkan nomor pesanan, rincian jumlah pcs per produk, data kurir/ekspedisi, dan tanda tangan petugas Gudang.',
        ],
        'penerimaan' => [
            'title' => 'Contoh Bukti Serah Terima Pelanggan',
            'file' => 'assets/samples/contoh-penerimaan.svg',
            'caption' => 'Bukti penerimaan mencantumkan nama penerima aktual, tanggal terima, kondisi kemasan, dan tanda tangan penerima.',
        ],
        'stb' => [
            'title' => 'Contoh Dokumen Serah Terima Bahan (STB)',
            'file' => 'assets/samples/contoh-stb.svg',
            'caption' => 'STB mencatat pengeluaran fisik Gudang dan verifikasi penerimaan bahan oleh Operator/Kepala Produksi beserta selisih transit jika ada.',
        ],
        'sth' => [
            'title' => 'Contoh Dokumen Serah Terima Hasil (STH)',
            'file' => 'assets/samples/contoh-sth.svg',
            'caption' => 'STH menjadi dasar serah terima hasil lolos QC final dari Produksi kepada petugas Gudang sebelum menambah saldo persediaan.',
        ],
        'srb' => [
            'title' => 'Contoh Dokumen Pengembalian Sisa Bahan (SRB)',
            'file' => 'assets/samples/contoh-srb.svg',
            'caption' => 'SRB memverifikasi sisa material layak pakai dari SPK hingga diterima fisik oleh Gudang.',
        ],
        'pembayaran' => [
            'title' => 'Contoh Bukti Pembayaran & Referensi Transaksi',
            'file' => 'assets/samples/contoh-pembayaran.svg',
            'caption' => 'Lampirkan struk transfer bank atau kuitansi kas yang menampilkan tanggal, nominal, nomor referensi, dan nama pengirim secara jelas.',
        ],
        'kesepakatan' => [
            'title' => 'Contoh Lembar Kesepakatan Desain & Spesifikasi Custom',
            'file' => 'assets/samples/contoh-kesepakatan.svg',
            'caption' => 'Pastikan ukuran, bahan, gramatur, model tali, finishing, dan pratinjau desain sesuai sebelum disetujui pelanggan.',
        ],
    ];
    $sample = $sampleKind ? ($samples[$sampleKind] ?? null) : null;
    $sampleDialogId = $sample ? 'sample-evidence-'.$sampleKind.'-'.Illuminate\Support\Str::random(6) : null;
@endphp

<aside class="evidence-panel" aria-label="{{ $title }}">
    <div class="evidence-panel-header">
        <strong>{{ $title }}</strong>
        @if($sample)
            <button type="button" class="btn btn-outline btn-sm" data-dialog-open="{{ $sampleDialogId }}">
                <x-icon name="clipboard"/>{{ $sampleLabel }}
            </button>
        @endif
    </div>

    @foreach($previous as $item)
        <div class="evidence-card">
            <div class="evidence-card-head">
                <strong>{{ $item['label'] }}</strong>
                @if(! empty($item['time']))
                    <span class="subtext">{{ $item['time'] }}</span>
                @endif
            </div>
            @if(! empty($item['signer']))
                <p class="subtext">Oleh: {{ $item['signer'] }}</p>
            @endif
            @if(! empty($item['url']))
                @if(! empty($item['isPdf']))
                    <div class="evidence-pdf-badge">
                        <span>Dokumen PDF tersimpan</span>
                        <a class="btn btn-outline btn-sm" href="{{ $item['url'] }}" target="_blank" rel="noopener">Buka PDF</a>
                    </div>
                @else
                    <a class="evidence-thumb" href="{{ $item['url'] }}" target="_blank" rel="noopener" title="Buka ukuran penuh">
                        <img src="{{ $item['url'] }}" alt="{{ $item['label'] }}">
                    </a>
                @endif
                @if(! empty($item['downloadUrl']))
                    <a class="btn-link" href="{{ $item['downloadUrl'] }}">Unduh berkas</a>
                @endif
            @else
                <p class="subtext">{{ $item['empty'] ?? 'Belum ada tanda tangan atau bukti yang dilampirkan.' }}</p>
            @endif
        </div>
    @endforeach

    @if($liveUploadFor || $liveSigId)
        <div class="evidence-card">
            <div class="evidence-card-head">
                <strong>Pratinjau langsung input Anda</strong>
                <span class="subtext">Sebelum dikirim</span>
            </div>
            @if($liveSigId)
                <div class="evidence-live-box" data-live-sig-wrap hidden>
                    <span class="subtext">Tanda tangan yang digambar:</span>
                    <img id="{{ $liveSigId }}" class="evidence-sig-preview" alt="Pratinjau tanda tangan digital">
                </div>
            @endif
            @if($liveUploadFor)
                <div class="evidence-live-box" data-live-upload-for="{{ $liveUploadFor }}">
                    <p class="subtext" data-live-upload-empty>Pilih berkas JPG, PNG, atau PDF pada formulir di samping untuk melihat pratinjau di sini.</p>
                    <img class="evidence-upload-preview" data-live-upload-img hidden alt="Pratinjau unggahan berkas">
                    <div class="evidence-pdf-badge" data-live-upload-pdf hidden>
                        <span data-live-upload-name>Berkas PDF dipilih</span>
                        <a class="btn btn-outline btn-sm" data-live-upload-open target="_blank" rel="noopener">Buka PDF</a>
                    </div>
                </div>
            @endif
        </div>
    @endif
</aside>

@if($sample && $sampleDialogId)
    <x-dialog :id="$sampleDialogId" :title="$sample['title']" class="dialog-wide" :allowNested="true">
        <div class="sample-evidence-body">
            <p class="inline-note">{{ $sample['caption'] }}</p>
            <div class="sample-evidence-frame">
                <img src="{{ asset($sample['file']) }}" alt="{{ $sample['title'] }}">
            </div>
            <div class="dialog-actions">
                <button type="button" class="btn btn-outline" data-dialog-close>Tutup contoh</button>
            </div>
        </div>
    </x-dialog>
@endif
