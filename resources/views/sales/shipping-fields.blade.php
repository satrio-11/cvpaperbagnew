@php($shippingOrder = $shippingOrder ?? null)
@php($requestedMethod = old('delivery_method', $shippingOrder?->delivery_method ?? 'pickup'))
@php($method = array_key_exists($requestedMethod, App\Support\ShippingTerms::ACTIVE_METHODS) ? $requestedMethod : 'pickup')
<div class="full-width form-grid" data-shipping-fields data-policy="{{ json_encode($shippingPolicy) }}">
    <x-field label="Metode penyerahan" name="delivery_method" :required="true">
        <select id="delivery_method" name="delivery_method" required>
            <option value="pickup" @selected($method === 'pickup')>Diambil sendiri</option>
            <option value="delivery" @selected($method === 'delivery') @disabled(! $shippingPolicy['antar_aktif'])>Diantar perusahaan{{ $shippingPolicy['antar_aktif'] ? '' : ' · nonaktif' }}</option>
        </select>
    </x-field>
    @if(! empty($orderDateField))
        {!! $orderDateField !!}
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
