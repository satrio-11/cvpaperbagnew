<?php

namespace App\Services;

use App\Models\Item;
use App\Models\PriceProposal;
use App\Support\Settings;
use App\Support\ShippingTerms;
use Illuminate\Support\Facades\DB;

class Pricing extends Operation
{
    public function change(?int $itemId, int $price, string $reason, ?int $sourceId, string $token): int
    {
        return $this->run('prices.manage', $token, 'price.change.'.($itemId ?? 'custom'), function () use ($itemId, $price, $reason, $sourceId) {
            $source = $sourceId ? PriceProposal::lockForUpdate()->findOrFail($sourceId) : null;
            if ($source) {
                $this->ensure($source->status === 'pending' && $source->item_id === $itemId && ! $source->followUp()->exists(),
                    'Pengajuan lama sudah ditindaklanjuti atau tidak cocok dengan produk.');
            }
            $item = $itemId ? Item::where('kind', 'product')->lockForUpdate()->findOrFail($itemId) : null;
            $previous = $item ? (int) $item->price : $this->lockSetting('custom_price', 4000);
            $this->ensure($price > 0 && $price !== $previous, 'Masukkan harga positif yang berbeda dari harga berlaku.');
            if ($item) {
                $item->update(['price' => $price, 'price_verified_at' => now()]);
            } else {
                Settings::put('custom_price', $price);
            }
            $entry = PriceProposal::create([
                'item_id' => $itemId, 'source_proposal_id' => $sourceId, 'previous_price' => $previous,
                'proposed_price' => $price, 'reason' => $reason, 'status' => 'recorded', 'created_by' => $this->actor->id,
            ]);
            $this->audit('price_proposal', $entry->id, 'Harga resmi diperbarui', ['reason' => $reason, 'before' => $previous, 'after' => $price]);

            return $entry->id;
        });
    }

    public function paymentPolicy(int $deposit, int $discount, string $reason, string $token): int
    {
        return $this->run('prices.manage', $token, 'price.payment-policy', function () use ($deposit, $discount, $reason) {
            $before = [
                'deposit_percent' => $this->lockSetting('deposit_percent', 50),
                'discount_percent' => $this->lockSetting('discount_percent', 5),
            ];
            $after = ['deposit_percent' => $deposit, 'discount_percent' => $discount];
            $this->ensure($before !== $after, 'Isi perubahan kebijakan sebelum menyimpan.');
            foreach ($after as $key => $value) {
                Settings::put($key, $value);
            }
            $this->audit('pricing_policy', 0, 'Kebijakan pembayaran dan negosiasi diperbarui', compact('before', 'after', 'reason'));

            return 0;
        });
    }

    private function lockSetting(string $key, int $default): int
    {
        DB::table('settings')->insertOrIgnore(['key' => $key, 'value' => (string) $default]);

        return (int) DB::table('settings')->where('key', $key)->lockForUpdate()->value('value');
    }

    public function shippingPolicy(array $policy, string $reason, string $token): int
    {
        return $this->run('prices.manage', $token, 'price.shipping-policy', function () use ($policy, $reason) {
            DB::table('settings')->insertOrIgnore(['key' => ShippingTerms::SETTING, 'value' => json_encode(ShippingTerms::DEFAULTS, JSON_THROW_ON_ERROR)]);
            DB::table('settings')->where('key', ShippingTerms::SETTING)->lockForUpdate()->first();
            $before = ShippingTerms::policy();
            $after = array_replace(ShippingTerms::DEFAULTS, $policy);
            $this->ensure($before !== $after, 'Isi perubahan kebijakan sebelum menyimpan.');
            Settings::put(ShippingTerms::SETTING, json_encode($after, JSON_THROW_ON_ERROR));
            $this->audit('shipping_policy', 0, 'Kebijakan pengiriman diperbarui', compact('before', 'after', 'reason'));

            return 0;
        });
    }
}
