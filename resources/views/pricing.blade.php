@extends('layouts.app')
@section('title', 'Pengajuan harga')
@section('content')
<div class="page-heading"><div><h1>Pengajuan harga</h1><p>Harga baru berlaku untuk transaksi baru setelah disetujui Pimpinan.</p></div></div>

<div class="work-list">
@can('prices.propose')
<form class="form-panel" method="post" action="{{ route('pricing.store') }}">
    <x-token/>
    <h2>Ajukan perubahan harga</h2>
    <div class="compact-form section-gap">
        <x-field label="Produk atau tarif dan harga saat ini" name="item_id" :required="true">
            <select id="item_id" name="item_id" required>
                <option value="" @selected(old('item_id') === null)>Pilih produk atau tarif</option>
                @foreach($products as $product)
                <option value="{{ $product->id }}" @selected(old('item_id') == $product->id)>{{ $product->name }} · {{ $product->price > 0 ? App\Support\Format::money($product->price) : 'Harga awal belum ditetapkan' }}</option>
                @endforeach
                <option value="custom" @selected(old('item_id') === 'custom')>Tarif dasar Custom · {{ App\Support\Format::money(App\Support\Settings::get('custom_price',4000)) }}</option>
            </select>
        </x-field>
        <x-field label="Harga baru per pcs (Rp)" name="price" type="number" min="1" max="100000000" :required="true"/>
        <div class="full-width"><x-field label="Alasan perubahan" name="reason" type="textarea" :required="true"/></div>
        <div><button class="btn btn-primary">Kirim ke Pimpinan</button></div>
    </div>
</form>
@endcan

<section class="panel">
    <div class="panel-header">
        <h2>Status pengajuan dan riwayat harga</h2>
        @if(request()->filled('proposal'))<a class="btn-link" href="{{ route('pricing.index') }}">Lihat semua pengajuan</a>@endif
    </div>
    <div class="table-wrap"><table class="wh-compact-table price-history-table"><thead><tr><th>Produk atau tarif</th><th class="text-right">Harga acuan</th><th class="text-right">Harga diajukan</th><th>Status</th><th>Pengaju dan keputusan</th></tr></thead><tbody>
    @forelse($history as $entry)
        <tr>
            <td><strong>{{ $entry->item?->name ?? 'Tarif dasar Custom' }}</strong></td>
            <td class="text-right">{{ App\Support\Format::money($entry->previous_price) }}</td>
            <td class="text-right"><strong>{{ App\Support\Format::money($entry->proposed_price) }}</strong></td>
            <td><x-badge :tone="match($entry->status) { 'approved', 'recorded' => 'green', 'rejected' => 'red', 'pending' => $entry->follow_up_exists ? 'gray' : 'yellow', default => 'gray' }" :value="match($entry->status) {
                    'recorded' => 'Berlaku sejak dicatat',
                    'approved' => 'Disetujui',
                    'rejected' => 'Ditolak',
                    'pending' => $entry->follow_up_exists ? 'Sudah ditindaklanjuti' : 'Menunggu persetujuan',
                    default => $entry->status,
                }"/>
            </td>
            <td>
                {{ $entry->author->name }} · {{ $entry->reason }}
                <span class="subtext">{{ $entry->created_at->format('d/m/Y H:i') }}</span>
                @if($entry->reviewer)
                    <span class="subtext">{{ $entry->reviewer->name }} · {{ $entry->decided_at?->format('d/m/Y H:i') }}</span>
                    @if($entry->decision_note)<span class="subtext">{{ $entry->decision_note }}</span>@endif
                @endif
                @if($entry->source_proposal_id)<span class="subtext">Tindak lanjut pengajuan #{{ $entry->source_proposal_id }}</span>@endif
                @can('prices.decide')
                    @if($entry->status === 'pending' && ! $entry->follow_up_exists)
                        <form class="section-gap" method="post" action="{{ route('pricing.decide', $entry) }}">
                            <x-token/>
                            <input type="hidden" name="_dialog" value="price-{{ $entry->id }}">
                            <x-field label="Catatan keputusan" name="decision_note" :input-id="'price-note-'.$entry->id"
                                :dialog="'price-'.$entry->id" type="textarea" rows="2" maxlength="2000" hint="Wajib diisi jika pengajuan ditolak."/>
                            <div class="form-actions">
                                <button class="btn btn-primary" name="decision" value="approve">Setujui harga</button>
                                <button class="btn btn-outline" name="decision" value="reject">Tolak pengajuan</button>
                            </div>
                        </form>
                    @endif
                @endcan
            </td>
        </tr>
    @empty<tr><td colspan="5"><x-empty title="Belum ada pengajuan harga" description="Pengajuan dan keputusan Pimpinan akan tercatat di sini."/></td></tr>
    @endforelse
    </tbody></table></div>{{ $history->links() }}
</section>

@can('pricing.policies')
<form class="form-panel" method="post" action="{{ route('pricing.policy') }}">
    <x-token/><h2>Kebijakan pembayaran</h2>
    <div class="compact-form section-gap">
        <x-field label="DP minimum Custom (%)" name="deposit_percent" type="number" min="1" max="100" :value="$deposit" :required="true"/>
        <x-field label="Batas negosiasi Custom (%)" name="discount_percent" type="number" min="0" max="50" :value="$discount" :required="true" hint="Menentukan batas bawah harga Custom. Harga di atas tarif standar tetap diperbolehkan."/>
        <div class="full-width"><x-field label="Alasan atau referensi kebijakan" name="reason" input-id="payment-policy-reason" type="textarea" :required="true"/></div>
        <div><button class="btn btn-primary">Simpan kebijakan</button></div>
    </div>
</form>

<form class="form-panel" method="post" action="{{ route('pricing.shipping') }}">
    <x-token/><h2>Kebijakan pengiriman</h2>
    <div class="form-grid section-gap">
        @foreach(['antar_aktif'=>'Antar perusahaan','ekspedisi_aktif'=>'Jasa ekspedisi','gratis_ongkir'=>'Gratis ongkir melalui perusahaan','boleh_bayar_langsung'=>'Pembayaran langsung ke ekspedisi'] as $key=>$label)
            <x-field :label="$label" :name="$key">
                <select id="{{ $key }}" name="{{ $key }}">
                    <option value="1" @selected((bool) old($key,$shipping[$key]))>Aktif</option>
                    <option value="0" @selected(! (bool) old($key,$shipping[$key]))>Nonaktif</option>
                </select>
            </x-field>
        @endforeach
        <x-field label="Biaya minimum antar perusahaan (Rp)" name="minimum_antar" type="number" min="0" :value="$shipping['minimum_antar']" :required="true"/>
        <x-field label="Subtotal produk minimum untuk gratis ongkir (Rp)" name="minimum_belanja_gratis" type="number" min="0" :value="$shipping['minimum_belanja_gratis']"
            :required="true" hint="Rp0 berlaku untuk semua nilai pesanan saat kebijakan diaktifkan."/>
        <p class="inline-note full-width">Ongkir melalui perusahaan dibayar saat pelunasan. DP Custom dihitung dari subtotal produk.</p>
        <div class="full-width"><x-field label="Alasan ketetapan pengiriman" name="reason" input-id="shipping-policy-reason" type="textarea" :required="true"/></div>
    </div>
    <button class="btn btn-primary">Simpan kebijakan pengiriman</button>
    @if($shippingHistory->isNotEmpty())
        <details class="accordion section-gap"><summary>Perubahan kebijakan pengiriman terbaru</summary>
            <div class="accordion-content">
            @foreach($shippingHistory as $entry)
                <p class="subtext">{{ $entry->created_at->format('d/m/Y H:i') }} · {{ $entry->user->name }} · {{ $entry->data['reason'] }}</p>
            @endforeach
            </div>
        </details>
    @endif
</form>

<section class="panel">
    <div class="panel-header"><h2>Riwayat kebijakan pembayaran</h2></div>
    <div class="table-wrap"><table><thead><tr><th>Berlaku sejak</th><th>DP minimum</th><th>Batas negosiasi</th><th>Pencatat dan referensi</th></tr></thead><tbody>
    @forelse($policies as $policy)
    <tr><td>{{ $policy->created_at->format('d/m/Y H:i') }}</td><td>{{ $policy->data['before']['deposit_percent'] }}% → {{ $policy->data['after']['deposit_percent'] }}%</td><td>{{ $policy->data['before']['discount_percent'] }}% → {{ $policy->data['after']['discount_percent'] }}%</td><td>{{ $policy->user->name }} · {{ $policy->data['reason'] }}</td></tr>
    @empty<tr><td colspan="4"><x-empty title="Belum ada perubahan kebijakan" description="Riwayat perubahan DP dan batas negosiasi akan muncul di sini."/></td></tr>
    @endforelse
    </tbody></table></div>{{ $policies->links() }}
</section>
@endcan
</div>
@endsection
