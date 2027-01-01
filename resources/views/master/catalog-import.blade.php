@extends('layouts.app')
@section('title','Impor katalog perusahaan')
@section('content')
<div class="page-heading"><div><h1>Impor katalog perusahaan</h1><p>Tinjau referensi produk sebelum masuk ke master.</p></div><a class="btn btn-outline" href="{{ route('master.index','products') }}">Produk standar</a></div>
<div class="workflow-metrics"><div><span>Produk ditemukan</span><strong>{{ count($snapshot['products']) }}</strong></div><div><span>Sumber</span><strong>Snapshot JSON lokal</strong></div><div><span>Tanggal data</span><strong>{{ \Carbon\Carbon::parse($snapshot['captured_at'])->format('d M Y') }}</strong></div></div>
<section class="form-panel section-gap">
    <h2>Sebelum mengimpor</h2>
    <ul class="import-notes">
        <li>Impor hanya menyimpan nama, kategori, dan harga referensi. Harga resmi, stok, BOM, foto, dan histori transaksi tidak berubah.</li>
        <li>Produk baru belum dapat dijual sampai harga resmi dicatat dan stock opname divalidasi.</li>
        <li>Produk bernama sama dengan URL berbeda dipertahankan. Satuan awal pcs perlu ditinjau.</li>
    </ul>
    <form method="post" action="{{ route('catalog.import.apply') }}">@csrf
        <label class="workflow-check"><input type="checkbox" name="confirm" value="1" required> Saya sudah meninjau data katalog dan memahami bahwa ini bukan impor stok gudang.</label>
        <button class="btn btn-primary section-gap">Impor / perbarui referensi katalog</button>
    </form>
</section>
<section class="panel section-gap"><div class="panel-header"><h2>Pratinjau produk</h2></div><div class="table-wrap"><table><thead><tr><th>Produk referensi</th><th>Kategori</th><th>Harga referensi</th><th>Stok fisik</th></tr></thead><tbody>@foreach($snapshot['products'] as $product)<tr><td><strong>{{ $product['name'] }}</strong><span class="subtext">WEB-{{ $product['source_product_id'] }} · kode ISCP</span></td><td>{{ implode(', ', $product['category_slugs']) }}</td><td>{{ $product['listed_price_idr'] === null ? 'Belum tersedia' : App\Support\Format::money($product['listed_price_idr']) }}</td><td>Perlu opname</td></tr>@endforeach</tbody></table></div></section>
@endsection
