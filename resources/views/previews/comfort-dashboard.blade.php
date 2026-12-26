<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#245443">
    <title>Contoh tampilan ringkas · Paperbag Abadi</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="stylesheet" href="{{ asset('assets/comfort-preview.css') }}">
    <script src="{{ asset('assets/comfort-preview.js') }}" defer></script>
</head>
<body>
<a class="comfort-skip" href="#ringkasan">Langsung ke isi halaman</a>
<aside class="comfort-sidebar" aria-label="Menu utama">
    <div class="comfort-brand-row">
        <a href="#ringkasan" class="comfort-brand"><span class="comfort-brand-mark"><x-icon name="bag"/></span><span>Paperbag Abadi<small>Penjualan & persediaan</small></span></a>
        <button type="button" class="comfort-button comfort-mobile-menu" aria-controls="comfort-navigation" aria-expanded="false">Menu <x-icon name="chevron"/></button>
    </div>
    <nav id="comfort-navigation" class="comfort-navigation">
        <p>MENU UTAMA</p>
        <a href="#ringkasan" class="is-current" aria-current="page"><x-icon name="grid"/>Ringkasan</a>
        <a href="#pesanan"><x-icon name="bag"/>Pesanan pelanggan</a>
        <a href="#perlu-tindakan"><x-icon name="wallet"/>Tindak lanjut</a>
        <a href="#jadwal"><x-icon name="calendar"/>Jadwal hari ini</a>
        <a href="#panduan"><x-icon name="help"/>Panduan singkat</a>
    </nav>
    <div class="comfort-sidebar-footer"><span class="comfort-person">PA</span><div>Bagian Penjualan<small>CV Paperbag Abadi</small></div></div>
</aside>

<div class="comfort-workspace">
    <header class="comfort-topbar">
        <span class="comfort-breadcrumb">Penjualan <span aria-hidden="true">/</span> <strong>Ringkasan</strong></span>
        <div class="comfort-reading-tools" aria-label="Pengaturan ukuran tulisan">
            <span>Ukuran tulisan</span>
            <button type="button" id="comfort-text-smaller" aria-label="Perkecil tulisan" title="Perkecil tulisan">A−</button>
            <output id="comfort-text-size" aria-live="polite">18 px</output>
            <button type="button" id="comfort-text-larger" aria-label="Perbesar tulisan" title="Perbesar tulisan">A+</button>
        </div>
    </header>

    <main id="ringkasan" class="comfort-main" tabindex="-1">
        <div class="comfort-preview-note"><span><span class="comfort-note-dot" aria-hidden="true"></span>Contoh desain · Data ilustrasi</span><a href="{{ route('dashboard') }}">Kembali ke aplikasi <span aria-hidden="true">↗</span></a></div>
        <div class="comfort-page-heading">
            <div><p class="comfort-eyebrow">{{ now()->translatedFormat('l, d F Y') }}</p><h1>Ringkasan penjualan</h1><p>Lihat pesanan dan pekerjaan yang perlu ditangani hari ini.</p></div>
            <button type="button" class="comfort-button comfort-button-primary" data-open-create><x-icon name="plus"/>Buat pesanan</button>
        </div>

        <section class="comfort-stats" aria-label="Ringkasan pesanan">
            <button type="button" class="comfort-stat comfort-stat-blue" data-filter="all" aria-pressed="true"><span class="comfort-stat-label"><span class="comfort-stat-icon"><x-icon name="bag"/></span>Pesanan berjalan</span><span class="comfort-stat-number">5 <small>pesanan</small></span><span class="comfort-stat-help">Lihat semua pesanan <span aria-hidden="true">→</span></span></button>
            <button type="button" class="comfort-stat comfort-stat-amber" data-filter="action" aria-pressed="false"><span class="comfort-stat-label"><span class="comfort-stat-icon"><x-icon name="clock"/></span>Perlu tindak lanjut</span><span class="comfort-stat-number">2 <small>pesanan</small></span><span class="comfort-stat-help">Periksa sekarang <span aria-hidden="true">→</span></span></button>
            <button type="button" class="comfort-stat comfort-stat-green" data-filter="ready" aria-pressed="false"><span class="comfort-stat-label"><span class="comfort-stat-icon"><x-icon name="check"/></span>Siap diambil</span><span class="comfort-stat-number">2 <small>pesanan</small></span><span class="comfort-stat-help">Lihat pesanan siap <span aria-hidden="true">→</span></span></button>
        </section>

        <div class="comfort-content-grid">
            <section class="comfort-panel comfort-orders" id="pesanan" aria-labelledby="comfort-orders-title">
                <div class="comfort-panel-heading"><div><h2 id="comfort-orders-title">Pesanan pelanggan</h2></div><span class="comfort-count">5 pesanan</span></div>
                <div class="comfort-order-tools">
                    <label class="comfort-search" for="comfort-search"><x-icon name="search"/><input id="comfort-search" type="search" placeholder="Cari pelanggan atau nomor pesanan" autocomplete="off"></label>
                    <div class="comfort-filters" role="group" aria-label="Saring pesanan">
                        <button type="button" data-filter="all" aria-pressed="true">Semua</button>
                        <button type="button" data-filter="action" aria-pressed="false">Perlu tindakan <span>2</span></button>
                        <button type="button" data-filter="ready" aria-pressed="false">Siap diambil <span>2</span></button>
                    </div>
                </div>
                <div class="comfort-list-heading" aria-hidden="true"><span>Pelanggan & pesanan</span><span>Status pesanan</span><span>Rincian</span></div>
                <div class="comfort-order-list">
                    @foreach([
                        ['id'=>'SO-2612-0148','name'=>'Toko Roti Mawar','type'=>'Ready Stock','qty'=>200,'status'=>'Siap diambil','payment'=>'Lunas','tone'=>'green','filter'=>'ready'],
                        ['id'=>'SO-2612-0147','name'=>'Kedai Kopi Sore','type'=>'Custom','qty'=>500,'status'=>'Menunggu persetujuan desain','payment'=>'DP diterima','tone'=>'amber','filter'=>'action'],
                        ['id'=>'SO-2612-0146','name'=>'Florist Melati','type'=>'Ready Stock','qty'=>100,'status'=>'Menunggu pembayaran','payment'=>'Belum lunas','tone'=>'amber','filter'=>'action'],
                        ['id'=>'SO-2612-0145','name'=>'Toko Kemasan Jaya','type'=>'Custom','qty'=>300,'status'=>'Sedang diproduksi','payment'=>'DP diterima','tone'=>'blue','filter'=>'running'],
                        ['id'=>'SO-2612-0144','name'=>'Toko Oleh-oleh Sari','type'=>'Ready Stock','qty'=>150,'status'=>'Siap diambil','payment'=>'Lunas','tone'=>'green','filter'=>'ready'],
                    ] as $order)
                    <article class="comfort-order-row" data-category="{{ $order['filter'] }}" data-order-id="{{ $order['id'] }}" data-name="{{ $order['name'] }}" data-kind="{{ $order['type'] }}" data-quantity="{{ $order['qty'] }}" data-status="{{ $order['status'] }}" data-payment="{{ $order['payment'] }}">
                        <div class="comfort-order-person"><h3>{{ $order['name'] }}</h3><p>{{ $order['id'] }}</p><span>{{ $order['type'] }} <span aria-hidden="true">·</span> {{ $order['qty'] }} pcs</span></div>
                        <div class="comfort-order-state"><span class="comfort-status comfort-status-{{ $order['tone'] }}">{{ $order['status'] }}</span><p>Pembayaran: <strong>{{ $order['payment'] }}</strong></p></div>
                        <button type="button" class="comfort-button comfort-button-outline" data-open-order="{{ $order['id'] }}" aria-label="Lihat pesanan {{ $order['name'] }}">Lihat <span aria-hidden="true">→</span></button>
                    </article>
                    @endforeach
                    <div class="comfort-empty" id="comfort-empty" hidden><x-icon name="search"/><h3>Pesanan tidak ditemukan</h3><p>Coba nama lain atau tampilkan semua pesanan.</p><button type="button" class="comfort-button comfort-button-outline" data-reset-search>Tampilkan semua</button></div>
                </div>
                <div class="comfort-list-footer"><span id="comfort-result-count" role="status">Menampilkan 5 dari 5 pesanan</span><button type="button" class="comfort-text-button" data-reset-search>Hapus penyaringan</button></div>
            </section>

            <aside class="comfort-side-panels" aria-label="Tindak lanjut dan jadwal">
                <section class="comfort-panel" id="perlu-tindakan"><div class="comfort-panel-heading"><div><h2>Perlu ditangani</h2><p>Dahulukan yang belum lengkap.</p></div></div>
                    <div class="comfort-task"><span class="comfort-task-label"><span aria-hidden="true">!</span> Persetujuan desain</span><h3>Kedai Kopi Sore</h3><p>Hubungi pelanggan untuk memastikan desain sudah disetujui.</p><button type="button" class="comfort-button comfort-button-outline" data-open-order="SO-2612-0147">Lihat pesanan <span aria-hidden="true">→</span></button></div>
                    <div class="comfort-task"><span class="comfort-task-label"><span aria-hidden="true">!</span> Pembayaran</span><h3>Florist Melati</h3><p>Periksa pembayaran sebelum meneruskan pesanan ke gudang.</p><button type="button" class="comfort-button comfort-button-outline" data-open-order="SO-2612-0146">Lihat pesanan <span aria-hidden="true">→</span></button></div>
                </section>
                <section class="comfort-panel" id="jadwal"><div class="comfort-panel-heading"><h2>Jadwal hari ini</h2><x-icon name="calendar"/></div><div class="comfort-agenda"><span class="comfort-agenda-time">14.00</span><div><strong>Pengambilan pesanan</strong><p>Toko Roti Mawar · 200 pcs</p></div></div><div class="comfort-agenda"><span class="comfort-agenda-time">15.30</span><div><strong>Pengambilan pesanan</strong><p>Toko Oleh-oleh Sari · 150 pcs</p></div></div></section>
            </aside>
        </div>
        <section class="comfort-guide" id="panduan"><span class="comfort-guide-icon"><x-icon name="help"/></span><div><h2>Panduan singkat</h2><p>Pilih <strong>“Lihat”</strong> untuk membuka rincian. Gunakan <strong>A+</strong> di bagian atas jika tulisan terasa kecil. Warna status selalu disertai keterangan.</p></div></section>
        <footer class="comfort-footer"><span>CV Paperbag Abadi</span><span>Contoh satu halaman · Tidak mencatat transaksi</span></footer>
    </main>
</div>

<dialog id="comfort-detail" class="comfort-dialog" aria-labelledby="comfort-detail-title">
    <div class="comfort-dialog-heading"><div><p class="comfort-eyebrow">Rincian pesanan contoh</p><h2 id="comfort-detail-title">Detail pesanan</h2></div><button type="button" class="comfort-button comfort-button-outline" data-close-dialog>Tutup <span aria-hidden="true">×</span></button></div>
    <dl class="comfort-detail-fields"><div><dt>Nomor pesanan</dt><dd data-detail="id"></dd></div><div><dt>Pelanggan</dt><dd data-detail="name"></dd></div><div><dt>Jenis dan jumlah</dt><dd data-detail="quantity"></dd></div><div><dt>Pembayaran</dt><dd data-detail="payment"></dd></div><div><dt>Status saat ini</dt><dd data-detail="status"></dd></div></dl>
    <p class="comfort-dialog-note">Data ini ilustrasi untuk meninjau desain. Tidak ada perubahan pada pesanan aplikasi.</p>
    <button type="button" class="comfort-button comfort-button-primary" data-close-dialog>Kembali ke daftar pesanan</button>
</dialog>
<dialog id="comfort-create" class="comfort-dialog" aria-labelledby="comfort-create-title">
    <div class="comfort-dialog-heading"><div><p class="comfort-eyebrow">Pratinjau formulir</p><h2 id="comfort-create-title">Buat pesanan</h2></div><button type="button" class="comfort-button comfort-button-outline" data-close-dialog>Tutup <span aria-hidden="true">×</span></button></div>
    <form id="comfort-example-form"><label>Nama pelanggan<input name="customer" required maxlength="100" autocomplete="off" placeholder="Contoh: Toko Roti Mawar"></label><label>Jenis pesanan<select name="type"><option>Ready Stock</option><option>Custom</option></select></label><label>Jumlah (pcs)<input name="quantity" type="number" min="1" max="1000000" value="100" required></label><p class="comfort-dialog-note">Formulir contoh ini tidak menyimpan transaksi.</p><button class="comfort-button comfort-button-primary" type="submit">Coba ringkasan pesanan</button><p id="comfort-form-result" class="comfort-form-result" role="status" hidden></p></form>
</dialog>
</body>
</html>
