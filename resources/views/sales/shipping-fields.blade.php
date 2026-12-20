@php($shippingOrder = $shippingOrder ?? null)
@php($method = old('delivery_method',$shippingOrder?->delivery_method ?? 'pickup'))
<div class="full-width form-grid" data-shipping-fields data-policy="{{ json_encode($shippingPolicy) }}">
    <x-field label="Metode penyerahan" name="delivery_method" :required="true">
        <select id="delivery_method" name="delivery_method" required>
            <option value="pickup" @selected($method === 'pickup')>Diambil sendiri</option>
            @if($shippingPolicy['antar_aktif'] || $method === 'delivery')
                <option value="delivery" @selected($method === 'delivery') @disabled(! $shippingPolicy['antar_aktif'])>Diantar perusahaan{{ $shippingPolicy['antar_aktif'] ? '' : ' · nonaktif' }}</option>
            @endif
            @if($shippingPolicy['ekspedisi_aktif'] || $method === 'expedition')
                <option value="expedition" @selected($method === 'expedition') @disabled(! $shippingPolicy['ekspedisi_aktif'])>Jasa ekspedisi{{ $shippingPolicy['ekspedisi_aktif'] ? '' : ' · nonaktif' }}</option>
            @endif
        </select>
    </x-field>
    @if($shippingPolicy['boleh_bayar_langsung'])
        <div data-expedition-payment>
            <x-field label="Pembayaran ongkir ekspedisi" name="bayar_ekspedisi_langsung">
                <select name="bayar_ekspedisi_langsung" id="bayar_ekspedisi_langsung">
                    <option value="0">Melalui tagihan perusahaan</option>
                    <option value="1" @selected(old('bayar_ekspedisi_langsung',($shippingOrder?->ketentuan_pengiriman['pembayaran'] ?? '') === 'langsung_ekspedisi'))>Langsung ke ekspedisi</option>
                </select>
            </x-field>
        </div>
    @endif
    <div class="full-width" data-shipping-address>
        <x-field label="Alamat tujuan" name="address" type="textarea" :value="$shippingOrder?->address"
            :hint="$shippingOrder ? null : 'Alamat pelanggan terisi saat memilih pelanggan dan dapat disesuaikan.'"/>
    </div>
    <div data-shipping-charge>
        <x-field label="Ongkos kirim disepakati (Rp)" name="ongkos_kirim" type="number" min="0" step="1" max="1000000000" :value="$shippingOrder?->ongkos_kirim ?? 0"/>
    </div>
    <p class="subtext full-width" data-shipping-hint></p>
</div>
