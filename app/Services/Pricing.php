<?php

namespace App\Services;

use App\Models\Item;
use App\Models\PriceProposal;
use App\Support\Settings;
use App\Support\ShippingTerms;
use Illuminate\Support\Facades\DB;

class Pricing extends Operation
{
    public function propose(?int $itemId, int $price, string $reason, string $token): int
    {
        return $this->run('prices.propose', $token, 'price.propose.'.($itemId ?? 'custom'), function () use ($itemId, $price, $reason) {
            $item = $itemId ? Item::where('kind', 'product')->lockForUpdate()->findOrFail($itemId) : null;
            $previous = $item ? (int) $item->price : (int) Settings::get('custom_price', 4000);
            $this->ensure($price > 0 && $price !== $previous, 'Masukkan harga positif yang berbeda dari harga berlaku.');
            $entry = PriceProposal::create([
                'item_id' => $itemId, 'previous_price' => $previous, 'proposed_price' => $price,
                'reason' => $reason, 'status' => 'pending', 'created_by' => $this->actor->id,
            ]);
            $this->audit('price_proposal', $entry->id, 'Perubahan harga diajukan', ['reason' => $reason, 'before' => $previous, 'proposed' => $price]);
            NotificationHub::notifyRoles(['leader'], 'price_proposed', 'Pengajuan perubahan harga',
                $item?->name ?? 'Tarif dasar Custom', route('pricing.index', ['proposal' => $entry->id]), 'price_proposal', $entry->id, $this->actor);

            return $entry->id;
        });
    }

    public function decide(PriceProposal $proposal, bool $approved, ?string $note, string $token): int
    {
        $scope = ($approved ? 'price.approve.' : 'price.reject.').$proposal->id;

        return $this->run('prices.decide', $token, $scope, function () use ($proposal, $approved, $note) {
            $entry = PriceProposal::lockForUpdate()->findOrFail($proposal->id);
            $this->ensure($entry->status === 'pending' && ! $entry->followUp()->exists(), 'Pengajuan ini sudah ditindaklanjuti.');

            if ($approved) {
                $item = $entry->item_id ? Item::where('kind', 'product')->lockForUpdate()->findOrFail($entry->item_id) : null;
                $current = $item ? (int) $item->price : $this->lockSetting('custom_price', 4000);
                $this->ensure($current === (int) $entry->previous_price, 'Harga berlaku sudah berubah. Tolak pengajuan ini dan minta Asisten Pimpinan mengajukan ulang.');
                $this->ensure((int) $entry->proposed_price > 0 && (int) $entry->proposed_price !== $current, 'Nominal pengajuan ini tidak dapat diberlakukan.');
                if ($item) {
                    $item->update(['price' => $entry->proposed_price, 'price_verified_at' => now()]);
                } else {
                    Settings::put('custom_price', $entry->proposed_price);
                }
            }

            $entry->update([
                'status' => $approved ? 'approved' : 'rejected',
                'decided_by' => $this->actor->id, 'decided_at' => now(), 'decision_note' => $note,
            ]);
            $title = $approved ? 'Pengajuan harga disetujui' : 'Pengajuan harga ditolak';
            $this->audit('price_proposal', $entry->id, $title, ['note' => $note, 'before' => $entry->previous_price, 'proposed' => $entry->proposed_price]);
            NotificationHub::notifyUsers([$entry->created_by], 'price_decided', $title,
                $entry->item?->name ?? 'Tarif dasar Custom', route('pricing.index', ['proposal' => $entry->id]), 'price_proposal', $entry->id, $this->actor);

            return $entry->id;
        });
    }

    public function paymentPolicy(int $deposit, int $discount, string $reason, string $token): int
    {
        return $this->run('pricing.policies', $token, 'price.payment-policy', function () use ($deposit, $discount, $reason) {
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
        DB::table('pengaturan')->insertOrIgnore(['key' => $key, 'value' => (string) $default]);

        return (int) DB::table('pengaturan')->where('key', $key)->lockForUpdate()->value('value');
    }

    public function shippingPolicy(array $policy, string $reason, string $token): int
    {
        return $this->run('pricing.policies', $token, 'price.shipping-policy', function () use ($policy, $reason) {
            DB::table('pengaturan')->insertOrIgnore(['key' => ShippingTerms::SETTING, 'value' => json_encode(ShippingTerms::DEFAULTS, JSON_THROW_ON_ERROR)]);
            DB::table('pengaturan')->where('key', ShippingTerms::SETTING)->lockForUpdate()->first();
            $before = ShippingTerms::policy();
            $after = array_replace(ShippingTerms::DEFAULTS, $policy);
            $this->ensure($before !== $after, 'Isi perubahan kebijakan sebelum menyimpan.');
            Settings::put(ShippingTerms::SETTING, json_encode($after, JSON_THROW_ON_ERROR));
            $this->audit('shipping_policy', 0, 'Kebijakan pengiriman diperbarui', compact('before', 'after', 'reason'));

            return 0;
        });
    }
}
