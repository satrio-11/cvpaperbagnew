@php
    $spec = $specification ?? ($agreement?->snapshot['specification'] ?? $order?->specification ?? []);
    $hasAgreedDesign = $agreement && $agreement->design_path && Illuminate\Support\Facades\Storage::exists($agreement->design_path);
    $hasDraftDesign = ! $hasAgreedDesign && $order && $order->draft_design_path && Illuminate\Support\Facades\Storage::exists($order->draft_design_path);
    $designPath = $hasAgreedDesign ? $agreement->design_path : ($hasDraftDesign ? $order->draft_design_path : null);
    $designVersion = $hasAgreedDesign ? $agreement->version : ($order?->version ?? 1);
    $previewUrl = $hasAgreedDesign
        ? route('attachments.show', ['design', $agreement->id, 'preview' => 1])
        : ($hasDraftDesign ? route('attachments.show', ['draft-design', $order->id, 'preview' => 1]) : null);
    $downloadUrl = $hasAgreedDesign
        ? route('attachments.show', ['design', $agreement->id])
        : ($hasDraftDesign ? route('attachments.show', ['draft-design', $order->id]) : null);
    $ext = strtolower(pathinfo((string) $designPath, PATHINFO_EXTENSION));
    $isPdf = $ext === 'pdf';
    $isImage = in_array($ext, ['jpg', 'jpeg', 'png'], true);
@endphp

<section class="form-panel design-preview-panel">
    <div class="form-section-heading">
        <span class="stat-icon tone-purple"><x-icon name="bag"/></span>
        <div>
            <h2>{{ $title ?? 'Spesifikasi & pratinjau desain Custom' }}</h2>
            <p>
                {{ $hasAgreedDesign ? 'Desain terkunci versi '.$designVersion.' · Acuan pengerjaan & QC' : ($hasDraftDesign ? 'Draf desain versi '.$designVersion : 'Acuan spesifikasi teknis Custom') }}
            </p>
        </div>
    </div>
    @if(! empty($need) || ! empty($schedule))
        <dl class="spk-meta-strip">
            @if(! empty($need))
                <div>
                    <dt>Kebutuhan</dt>
                    <dd>{{ $need->number }} · {{ ucfirst($need->type) }}</dd>
                </div>
                <div class="is-product">
                    <dt>Produk</dt>
                    <dd>{{ $need->item->name }}</dd>
                </div>
            @endif
            @if(! empty($schedule))
                <div>
                    <dt>Slot jadwal · {{ $schedule->resource?->name ?? 'Antrean produksi' }}</dt>
                    <dd class="tabular-nums">{{ $schedule->start_date->translatedFormat('d M Y') }} – {{ $schedule->end_date->translatedFormat('d M Y') }}</dd>
                </div>
                <div>
                    <dt>Bahan siap</dt>
                    <dd class="tabular-nums">{{ $schedule->material_due_date->translatedFormat('d M Y') }}</dd>
                </div>
            @endif
        </dl>
    @endif
    <div class="design-preview-grid {{ ($compact ?? false) ? 'is-compact' : '' }}">
        <div>
            <dl class="spec-grid">
                @foreach(App\Support\MaterialRecommendation::FIELDS as $key => [$label])
                    <div><dt>{{ $label }}</dt><dd>{{ $spec[$key] ?? '—' }}</dd></div>
                @endforeach
            </dl>
            @if(!empty($qualityStandard))
                <div class="inline-note section-gap"><strong>Standar mutu SPK:</strong> {{ $qualityStandard }}</div>
            @endif
            @if($order)
                @include('sales.design-references-list', ['order' => $order])
            @endif
        </div>
        <div class="design-preview-box">
            @if($previewUrl && $isImage)
                <a href="{{ $previewUrl }}" target="_blank" rel="noopener" class="design-preview-frame" title="Buka gambar desain penuh">
                    <img src="{{ $previewUrl }}" alt="Pratinjau desain versi {{ $designVersion }}" loading="lazy">
                </a>
            @elseif($previewUrl && $isPdf)
                <div class="design-preview-pdf">
                    <iframe src="{{ $previewUrl }}" title="Pratinjau desain PDF versi {{ $designVersion }}" loading="lazy"></iframe>
                </div>
            @else
                <div class="design-preview-empty">
                    <p class="subtext">Belum ada file pratinjau desain (JPG/PNG/PDF) yang tersedia.</p>
                </div>
            @endif
            @if($previewUrl && $downloadUrl)
                <div class="heading-actions design-preview-actions">
                    <a class="btn btn-outline btn-sm" href="{{ $previewUrl }}" target="_blank" rel="noopener"><x-icon name="link"/>Pratinjau desain terkunci v{{ $designVersion }}</a>
                    <a class="btn btn-outline btn-sm" href="{{ $downloadUrl }}"><x-icon name="download"/>Unduh desain</a>
                </div>
            @endif
        </div>
    </div>
</section>
