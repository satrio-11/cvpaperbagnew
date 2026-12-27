<?php

namespace App\Support;

use App\Models\Item;
use App\Models\MaterialRequirement;
use Illuminate\Support\Collection;

final class MaterialAvailability
{
    public static function forItems(Collection $items, ?int $workOrderId = null): Collection
    {
        $requirements = MaterialRequirement::awaitingIssue()->whereIn('item_id', $items->pluck('id'))
            ->get(['item_id', 'work_order_id', 'quantity', 'issued'])->groupBy('item_id');

        return $items->mapWithKeys(fn (Item $item) => [
            $item->id => self::balance($item, $requirements->get($item->id, collect()), $workOrderId),
        ]);
    }

    public static function balance(Item $item, Collection $requirements, ?int $workOrderId = null): array
    {
        $remaining = fn ($row) => round((float) $row->quantity - (float) $row->issued, 3);
        $demand = round($requirements->sum($remaining), 3);
        $own = $workOrderId === null ? 0 : $requirements->where('work_order_id', $workOrderId)->sum($remaining);
        // Material commitments are recorded on SPK rows. A legacy aggregate
        // reservation can cover the same rows, so only the excess is separate.
        $outside = max(0, round((float) $item->reserved - $demand, 3));
        $held = max(0, round($outside + $demand - $own, 3));
        $physical = (float) $item->stock;

        return [
            'physical' => $physical,
            'held' => $held,
            'available' => max(0, round($physical - $held, 3)),
            'before_commitments' => max(0, round($physical - $outside, 3)),
            'demand' => $demand,
            'stock_checked' => (bool) ($item->stock_verified_at ?? $item->stock_counted_at),
        ];
    }
}
