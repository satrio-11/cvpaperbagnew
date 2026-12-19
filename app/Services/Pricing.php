<?php

namespace App\Services;

use App\Models\Item;
use App\Models\PriceProposal;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;

class Pricing extends Operation
{
    public function propose(?int $itemId, int $price, string $reason, string $token): int
    {
        return $this->run('price-proposals.create', $token, 'price.propose', function () use ($itemId, $price, $reason) {
            $item = $itemId ? Item::where('kind', 'product')->findOrFail($itemId) : null;
            $current = $this->currentPrice($item);
            $this->ensure($price !== $current, 'Harga usulan harus berbeda dari harga yang berlaku.');
            $proposal = PriceProposal::create(['item_id' => $item?->id, 'previous_price' => $current,
                'proposed_price' => $price, 'reason' => $reason, 'created_by' => $this->actor->id]);
            $this->audit('price_proposal', $proposal->id, 'Harga diajukan', ['reason' => $reason]);

            return $proposal->id;
        });
    }

    public function decide(PriceProposal $proposal, bool $approve, string $note, string $token): int
    {
        return $this->run('price-proposals.decide', $token, 'price.decide.'.$proposal->id.'.'.($approve ? 'accept' : 'reject'), function () use ($proposal, $approve, $note) {
            $proposal = PriceProposal::lockForUpdate()->findOrFail($proposal->id);
            $this->ensure($proposal->status === 'pending', 'Usulan ini sudah diputuskan.');
            if ($approve) {
                $item = $proposal->item()->lockForUpdate()->first();
                if (! $item) {
                    DB::table('settings')->insertOrIgnore(['key' => 'custom_price', 'value' => '4000']);
                }
                $current = $item?->price ?? DB::table('settings')->where('key', 'custom_price')->lockForUpdate()->value('value');
                $this->ensure((int) $current === (int) $proposal->previous_price,
                    'Harga acuan sudah berubah. Tolak usulan ini dan minta usulan baru berdasarkan harga terbaru.');
                if ($item) {
                    $item->update(['price' => $proposal->proposed_price]);
                } else {
                    Settings::put('custom_price', $proposal->proposed_price);
                }
            }
            $proposal->update(['status' => $approve ? 'approved' : 'rejected', 'decided_by' => $this->actor->id,
                'decision_note' => $note, 'decided_at' => now()]);
            $this->audit('price_proposal', $proposal->id, $approve ? 'Harga disetujui' : 'Harga ditolak', ['reason' => $note]);

            return $proposal->id;
        });
    }

    private function currentPrice(?Item $item): int
    {
        return (int) ($item?->price ?? Settings::get('custom_price', 4000));
    }
}
