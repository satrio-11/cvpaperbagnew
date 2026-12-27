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
        .brand { width: 100%; border-bottom: 3pt solid #245443; padding-bottom: 4mm; margin-bottom: 6mm; }
        .brand td { border: 0; vertical-align: middle; }
        .logo { width: 14mm; height: 14mm; margin-right: 4mm; }
        h1 { font-size: 21pt; margin: 0 0 2mm; }
        .company { font-weight: bold; color: #245443; }
        .address { font-size: 9pt; margin: 1mm 0; color: #52635a; }
        .products { width: 100%; border-spacing: 3mm; table-layout: fixed; }
        .products td { width: 50%; padding: 3mm; vertical-align: top; border: 1px solid #dce3eb; word-wrap: break-word; }
        .products tr { page-break-inside: avoid; }
        .visual { height: 46mm; line-height: 45mm; text-align: center; background: #f4f6fa; }
        .visual img { max-width: 68mm; max-height: 42mm; vertical-align: middle; }
        .visual .illustration { width: 42mm; }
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
        <table class="brand"><tr><td style="width:18mm"><img class="logo" src="{{ $logo }}" alt=""></td><td>
            <h1>Katalog produk</h1><div class="company">{{ $company }}</div>
            @if($address)<p class="address">{{ $address }}</p>@endif
            <p class="address">{{ today()->translatedFormat('d F Y') }}</p>
        </td></tr></table>
        <table class="products">
            @foreach($page->chunk(2) as $row)
                <tr>
                    @foreach($row as $product)
                        @php($item = $product['item'])
                        <td>
                            <div class="visual"><img @class(['illustration'=>$product['illustrated']]) src="{{ $product['image'] }}" alt="{{ $item->name }}"></div>
                            <div class="code">{{ $item->code }}{{ $product['illustrated'] ? ' · Ilustrasi' : '' }}</div>
                            <h2>{{ $item->name }}</h2>
                            <p>{{ $item->material ? 'Bahan '.$item->material : 'Bahan belum tercantum' }}</p>
                            <p>{{ $item->dimensions ? 'Ukuran '.$item->dimensions : 'Ukuran belum tercantum' }}</p>
                            <p class="price">{{ $item->price > 0 ? App\Support\Format::money($item->price).' / '.$item->unit : 'Hubungi Penjualan untuk harga' }}</p>
                            <p class="stock">{{ $item->available > 0 ? 'Tersedia saat katalog dibuat' : 'Stok habis saat katalog dibuat' }}</p>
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
