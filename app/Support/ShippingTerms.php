<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

class ShippingTerms
{
    public const SETTING = 'kebijakan_pengiriman';

    public const METHODS = ['pickup' => 'Diambil sendiri', 'delivery' => 'Diantar perusahaan', 'expedition' => 'Jasa ekspedisi'];

    public const ACTIVE_METHODS = ['pickup' => 'Diambil sendiri', 'delivery' => 'Diantar perusahaan'];

    public const DEFAULTS = [
        'antar_aktif' => true,
        'ekspedisi_aktif' => true,
        'minimum_antar' => 0,
        'gratis_ongkir' => false,
        'minimum_belanja_gratis' => 0,
        'boleh_bayar_langsung' => true,
    ];

    public static function policy(): array
    {
        $stored = json_decode(Settings::get(self::SETTING, '{}'), true);

        return array_replace(self::DEFAULTS, is_array($stored) ? $stored : []);
    }

    public static function forOrder(array $data, int $subtotal, string $address): array
    {
        $policy = self::policy();
        $method = $data['delivery_method'];
        $fee = (int) ($data['ongkos_kirim'] ?? 0);
        if (! isset(self::ACTIVE_METHODS[$method])) {
            throw ValidationException::withMessages(['delivery_method' => 'Pilih metode penyerahan yang tersedia.']);
        }
        if ($fee < 0) {
            throw ValidationException::withMessages(['ongkos_kirim' => 'Ongkos kirim minimal Rp0.']);
        }
        if ($method === 'pickup') {
            $payment = 'ambil_sendiri';
            $fee = 0;
        } else {
            if (! $policy['antar_aktif']) {
                throw ValidationException::withMessages(['delivery_method' => 'Layanan pengiriman ini sedang nonaktif.']);
            }
            if (trim($address) === '') {
                throw ValidationException::withMessages(['address' => 'Isi alamat tujuan pengiriman.']);
            }
            $free = $policy['gratis_ongkir'] && $subtotal >= $policy['minimum_belanja_gratis'];
            $payment = $free ? 'gratis' : 'bersama_pelunasan';
            if ($free) {
                $fee = 0;
            } elseif ($fee < $policy['minimum_antar']) {
                throw ValidationException::withMessages(['ongkos_kirim' => 'Ongkos antar perusahaan minimal '.Format::money($policy['minimum_antar']).'.']);
            }
        }

        return ['delivery_method' => $method, 'address' => $address, 'ongkos_kirim' => $fee,
            'ketentuan_pengiriman' => ['pembayaran' => $payment, 'kebijakan' => $policy]];
    }
}
