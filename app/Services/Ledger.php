<?php

namespace App\Services;

use App\Models\Item;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Ledger
{
    public static function move(User $actor, Item $item, float $quantity, string $type, string $reference, string $key, ?string $notes = null): void
    {
        if (! DB::transactionLevel()) {
            throw new \LogicException('Mutasi wajib di dalam transaksi database.');
        }
        $quantity = round($quantity, 3);
        if (StockMovement::where('operation_key', $key)->exists()) {
            return;
        }
        if ($quantity == 0) {
            return;
        }
        $changed = DB::table('barang')->where('id', $item->id)
            ->whereRaw('ROUND(stock + ?, 3) >= reserved', [$quantity])
            ->update(['stock' => DB::raw('ROUND(stock + '.(float) $quantity.', 3)'), 'updated_at' => now()]);
        if (! $changed) {
            throw ValidationException::withMessages(['operation' => 'Stok '.$item->name.' tidak cukup atau masih dialokasikan.']);
        }
        StockMovement::create(['item_id' => $item->id, 'quantity' => $quantity, 'balance_after' => $item->fresh()->stock,
            'type' => $type, 'reference' => $reference, 'operation_key' => $key, 'notes' => $notes, 'created_by' => $actor->id]);
    }
}
