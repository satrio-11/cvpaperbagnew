@extends('layouts.app')
@section('title',$label)
@section('content')
@php
    $backToCatalog = request('return') === 'catalog' && auth()->user()->can('catalog.view');
    $backUrl = $backToCatalog ? route('catalog') : route('master.index', $kind);
    $dims = $kind === 'products' ? App\Support\CatalogReferenceSpec::parseDimensions($row->dimensions) : ['length_cm' => '', 'width_cm' => '', 'height_cm' => ''];
    $currentMatType = $kind === 'items' ? old('material_type', \App\Support\MaterialCatalog::typeOf($row) ?? '') : '';
    $currentMatGsm = $kind === 'items' ? old('grammage', \App\Support\MaterialCatalog::grammageOf($row) ?? '') : '';
    $currentMatMeta = ($kind === 'items' && isset($materialTypes[$currentMatType])) ? $materialTypes[$currentMatType] : null;
@endphp
<a class="back-link" href="{{ $backUrl }}"><x-icon name="arrow"/>{{ $backToCatalog ? 'Kembali ke katalog produk' : 'Kembali ke '.strtolower($label) }}</a>
<div class="page-heading">
    <div>
        <h1>{{ $row->exists ? 'Ubah' : 'Tambah' }} {{ strtolower($label) }}</h1>
    </div>
</div>
<form method="post" enctype="multipart/form-data" action="{{ route('master.save', array_filter([$kind, $row->id])) }}" class="master-simple-form"
    @if($kind === 'items') data-material-master-form data-material-types="{{ json_encode($materialTypes ?? []) }}" data-is-new="{{ $row->exists ? '0' : '1' }}" @endif>
    @csrf
    @if($backToCatalog)
        <input type="hidden" name="return" value="catalog">
    @endif
    <div class="form-stack">
        <section class="form-panel">
            <div class="form-section-heading">
                <span class="section-number">1</span>
                <div>
                    <h2>Informasi utama</h2>
                </div>
            </div>
            <div class="{{ $kind === 'items' ? 'master-items-grid' : 'form-grid' }}">
                @if($kind === 'items')
                    <div class="field">
                        <label>Kode bahan</label>
                        <input type="text" value="{{ $row->exists ? $row->code : 'Dibuat otomatis (contoh: BB-IVR-250)' }}" readonly>
                        @unless($row->exists)<small>Kode dibuat otomatis saat bahan disimpan.</small>@endunless
                    </div>
                    <x-field label="Jenis bahan" name="material_type" input-id="material_type" :required="!$row->exists">
                        <select id="material_type" name="material_type" data-mat-type @required(! $row->exists)>
                            <option value="">Pilih jenis bahan</option>
                            @foreach($materialGroups ?? [] as $groupKey => $groupLabel)
                                <optgroup label="{{ $groupLabel }}">
                                    @foreach($materialTypes ?? [] as $typeName => $meta)
                                        @if($meta['group'] === $groupKey)
                                            <option value="{{ $typeName }}" @selected($currentMatType === $typeName)>{{ $typeName }}</option>
                                        @endif
                                    @endforeach
                                </optgroup>
                            @endforeach
                        </select>
                        @if($row->exists && \App\Support\MaterialCatalog::isLegacyAmbiguous($row))
                            <small>Item lama ({{ $row->material }}). Tidak wajib diubah untuk menjaga riwayat transaksi.</small>
                        @endif
                    </x-field>
                    <div data-mat-grammage-wrap @if(! ($currentMatMeta['has_grammage'] ?? false)) hidden @endif>
                        <x-field label="Gramatur (gsm)" name="grammage" input-id="grammage" type="number" min="20" max="800" step="1" :value="$currentMatGsm" placeholder="Contoh: 250" data-mat-grammage/>
                    </div>
                    <div class="field">
                        <label>Satuan</label>
                        <input type="text" data-mat-unit-display value="{{ $row->exists ? $row->unit : ($currentMatMeta['unit'] ?? 'Otomatis mengikuti jenis bahan') }}" readonly>
                        @unless($row->exists)<input type="hidden" name="unit" data-mat-unit-input value="{{ old('unit', $currentMatMeta['unit'] ?? '') }}">@endunless
                    </div>
                    <div class="span-2">
                        <x-field label="Nama bahan" name="name" input-id="material_name" :value="$row->name" data-mat-name placeholder="Terisi otomatis dari jenis bahan & gramatur"/>
                    </div>
                @else
                    <x-field label="Nama" name="name" :value="$row->name" :required="true"/>
                @endif
                @if(in_array($kind, ['customers', 'suppliers']))
                    @include('master.contact-fields', ['contact' => $row])
                @endif
                @if($kind === 'products')
                    <div class="field">
                        <label>Kode produk</label>
                        <input type="text" value="{{ $row->exists ? $row->code : 'Dibuat otomatis (contoh: PRD-000001)' }}" readonly>
                        @unless($row->exists)<small>Kode dibuat otomatis saat produk disimpan.</small>@endunless
                    </div>
                    <div class="field">
                        <label>Satuan</label>
                        <input type="text" value="pcs" readonly>
                    </div>
                @endif
                @if($kind === 'users')
                    <x-field label="Email" name="email" type="email" :value="$row->email" :required="true"/>
                    <x-field label="Peran" name="role"><select name="role">
                        @foreach(App\Support\Access::ROLES as $key => $text)
                            <option value="{{ $key }}" @selected(old('role', $row->role) === $key)>{{ $text }}</option>
                        @endforeach
                    </select></x-field>
                    <x-field label="Status akun" name="active"><select name="active">
                        <option value="1" @selected(old('active', $row->active ?? true))>Aktif</option>
                        <option value="0" @selected(old('active', $row->active ?? true) == false)>Nonaktif</option>
                    </select></x-field>
                    <div class="full-width">
                        <x-field label="Kata sandi" name="password" type="password" autocomplete="new-password" :required="!$row->exists" hint="Minimal 10 karakter. Kosongkan saat mengubah jika tidak diganti."/>
                    </div>
                @endif
            </div>
        </section>

        @if(in_array($kind, ['items', 'products']))
            <section class="form-panel">
                <div class="form-section-heading">
                    <span class="section-number">2</span>
                    <div>
                        <h2>Spesifikasi</h2>
                    </div>
                </div>
                <div class="{{ $kind === 'items' ? 'master-items-grid' : 'form-grid' }}">
                    @if($kind === 'products')
                        @php
                            $selectedProdMat = old('material', $row->material);
                            $flatProdMats = collect($primaryMaterials ?? [])->flatten(1)->pluck('name');
                        @endphp
                        <x-field label="Bahan" name="material" input-id="product-material">
                            <select id="product-material" name="material">
                                <option value="">Pilih bahan dari master Gudang</option>
                                @foreach($primaryMaterials ?? [] as $groupLabel => $groupItems)
                                    <optgroup label="{{ $groupLabel }}">
                                        @foreach($groupItems as $matItem)
                                            <option value="{{ $matItem->name }}" @selected($selectedProdMat === $matItem->name)>{{ $matItem->name }}</option>
                                        @endforeach
                                    </optgroup>
                                @endforeach
                                @if(is_string($selectedProdMat) && $selectedProdMat !== '' && ! $flatProdMats->containsStrict($selectedProdMat))
                                    <option value="{{ $selectedProdMat }}" selected>{{ $selectedProdMat }}</option>
                                @endif
                            </select>
                        </x-field>
                        <x-field label="Warna" name="color"><select name="color">
                            @foreach(['kraft' => 'Kraft', 'cream' => 'Krem', 'navy' => 'Biru tua', 'white' => 'Putih'] as $v => $colorLabel)
                                <option value="{{ $v }}" @selected(old('color', $row->color) === $v)>{{ $colorLabel }}</option>
                            @endforeach
                        </select></x-field>
                        <div class="full-width custom-dim-group">
                            <span class="custom-group-label">Dimensi (cm)</span>
                            <div class="custom-dim-grid">
                                <x-field label="Panjang (cm)" name="length_cm" input-id="product-length-cm" type="number" min="0.1" max="500" step="0.1" :value="$dims['length_cm']" placeholder="25"/>
                                <x-field label="Lebar (cm)" name="width_cm" input-id="product-width-cm" type="number" min="0.1" max="500" step="0.1" :value="$dims['width_cm']" placeholder="12"/>
                                <x-field label="Tinggi (cm)" name="height_cm" input-id="product-height-cm" type="number" min="0.1" max="500" step="0.1" :value="$dims['height_cm']" placeholder="32"/>
                            </div>
                        </div>
                    @else
                        <div>
                            <x-field label="Supplier utama (opsional)" name="supplier_id"><select name="supplier_id" id="supplier_id" data-select-search="Cari supplier"><option value="">Tidak ditetapkan</option>
                                @foreach($suppliers as $s)
                                    <option value="{{ $s->id }}" @selected(old('supplier_id', $row->supplier_id) == $s->id)>{{ $s->name }}</option>
                                @endforeach
                            </select></x-field>
                        </div>
                        <x-field label="Stok minimum" name="minimum" type="number" step="0.001" min="0" :value="$row->minimum ?? 0" :required="true"/>
                        <x-field label="Target stok" name="target" type="number" step="0.001" min="0" :value="$row->target ?? 0" :required="true"/>
                    @endif
                </div>
            </section>
        @endif

        @if($kind === 'products')
            <section class="form-panel">
                <div class="form-section-heading">
                    <span class="section-number">3</span>
                    <div>
                        <h2>Status katalog &amp; foto produk</h2>
                    </div>
                </div>
                <div class="form-grid">
                    <x-field label="Status katalog" name="active"><select name="active" id="active">
                        <option value="1" @selected((bool) old('active', $row->active ?? true))>Aktif</option>
                        <option value="0" @selected(! (bool) old('active', $row->active ?? true))>Nonaktif</option>
                    </select></x-field>
                    <div>
                        <x-field label="Foto produk (opsional)" name="photo" type="file" accept=".jpg,.jpeg,.png" data-photo-preview="pratinjau-foto-produk" hint="JPG atau PNG, maks. 4 MB."/>
                        <img class="form-photo-preview" id="pratinjau-foto-produk" alt="Pratinjau foto produk"
                            @if($row->photo_path) src="{{ route('catalog.photo', $row) }}" @else hidden @endif>
                    </div>
                </div>
                <p class="inline-note section-gap">
                    @if($row->exists)
                        Harga jual <strong>{{ App\Support\Format::money($row->price) }} / pcs</strong> · Stok tersedia <strong>{{ App\Support\Format::qty($row->available) }} {{ $row->unit }}</strong>. Stok dapat disesuaikan melalui menu Persediaan.
                    @else
                        Stok dapat ditambahkan melalui menu Persediaan setelah produk disimpan.
                    @endif
                </p>
            </section>
        @endif

        <div class="form-actions">
            <a class="btn btn-outline" href="{{ $backUrl }}">Batal</a>
            <button class="btn btn-primary">Simpan {{ strtolower($label) }} <x-icon name="arrow"/></button>
        </div>
    </div>
</form>
@endsection
