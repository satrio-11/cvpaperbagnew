<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Katalog produk {{ $company }}</title>
    <style>
        @page { margin: 15mm; }
        body { margin: 0; color: #233a31; font: 11pt 'DejaVu Sans', sans-serif; }
        .sheet { page-break-after: always; }
        .sheet:last-child { page-break-after: auto; }
        .letterhead { border-bottom: 2px solid #245443; padding-bottom: 4mm; margin-bottom: 6mm; }
        .letterhead-table { width: 100%; border-collapse: collapse; margin: 0; }
        .letterhead-table td { border: 0; padding: 0; vertical-align: middle; }
        .letterhead-logo-cell { width: 18mm; padding-right: 4mm; }
        .document-logo { display: block; height: 15mm; width: auto; max-width: 17mm; }
        .letterhead-company-cell { padding-right: 4mm; }
        .letterhead-doc-cell { text-align: right; width: 38%; }
        .company { font-size: 13pt; font-weight: bold; color: #245443; }
        .doc-type { font-size: 15pt; font-weight: bold; color: #233a31; text-transform: uppercase; }
        .doc-number { font-size: 9pt; color: #52635a; margin-top: 1mm; }
        .address { font-size: 8.5pt; margin: 1mm 0 0; color: #52635a; }
        .products { width: 100%; border-spacing: 3mm; table-layout: fixed; }
        .products td { width: 50%; padding: 3mm; vertical-align: top; border: 1px solid #dce3eb; word-wrap: break-word; }
        .products tr { page-break-inside: avoid; }
        .visual { height: 46mm; line-height: 45mm; text-align: center; background: #f4f6fa; }
        .visual img { max-width: 68mm; max-height: 42mm; vertical-align: middle; }
        .visual span { color: #52635a; font-size: 9pt; }
        .code { margin-top: 3mm; color: #52635a; font-size: 10pt; }
        h2 { font-size: 13pt; margin: 1mm 0 2mm; }
        p { margin: 1mm 0; }
        .price { margin-top: 3mm; font-size: 12pt; font-weight: bold; color: #245443; }
        .stock { font-size: 9pt; color: #52635a; }
        .page-number { text-align: right; font-size: 10pt; color: #52635a; margin-top: 3mm; }
    </style>
</head>
<body>
@foreach($pages as $page)
    <section class="sheet">
        @include('documents.letterhead', [
            'logoUri' => $logo,
            'companyName' => $company,
            'companyAddress' => $address,
            'docTitle' => 'Katalog produk',
            'docNumber' => today()->translatedFormat('d F Y'),
        ])
        <table class="products">
            @foreach($page->chunk(2) as $row)
                <tr>
                    @foreach($row as $product)
                        @php($item = $product['item'])
                        <td>
                            <div class="visual">
                                @if($product['image'])<img src="{{ $product['image'] }}" alt="{{ $item->name }}">
                                @else<span>Foto belum tersedia</span>@endif
                            </div>
                            <div class="code">{{ $item->code }}</div>
                            <h2>{{ $item->name }}</h2>
                            @if($item->material)<p>{{ $item->material }}</p>@endif
                            @if($item->dimensions)<p>{{ $item->dimensions }}</p>@endif
                            <p class="price">{{ $item->price > 0 ? App\Support\Format::money($item->price).' / '.$item->unit : 'Hubungi Penjualan untuk harga' }}</p>
                            <p class="stock">{{ $item->catalog_source_id && !$item->stock_verified_at ? 'Stok belum diverifikasi' : ($item->available > 0 ? App\Support\Format::qty($item->available).' '.$item->unit.' tersedia' : 'Stok habis') }}</p>
                        </td>
                    @endforeach
                    @if($row->count() === 1)<td style="border:0"></td>@endif
                </tr>
            @endforeach
        </table>
        <p class="page-number">{{ $loop->iteration }} / {{ $pages->count() }}</p>
    </section>
@endforeach
</body>
</html>
