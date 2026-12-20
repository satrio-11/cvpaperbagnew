<?php

namespace App\Support;

use App\Models\Item;
use App\Models\OrderLine;
use App\Models\ProductionRequest;
use Illuminate\Support\Collection;

class StockPlan
{
    public static function for(Item $item): array
    {
        return self::forItems(collect([$item->fresh()]))->get($item->id, ['planned' => 0, 'waiting' => 0, 'suggested' => 0]);
    }

    public static function forItems(Collection $items): Collection
    {
        $products = $items->where('kind', 'product');
        if ($products->isEmpty()) {
            return collect();
        }
        $ids = $products->pluck('id');
        $planned = ProductionRequest::with('workOrders')->where('type', 'restock')->whereIn('item_id', $ids)->get()->groupBy('item_id');
        $waiting = OrderLine::whereIn('item_id', $ids)->where('active', true)
            ->whereHas('order', fn ($q) => $q->where('status', 'draft')->where('waiting_stock', true))
            ->selectRaw('item_id, SUM(quantity) AS waiting')->groupBy('item_id')->pluck('waiting', 'item_id');

        return $products->mapWithKeys(function (Item $item) use ($planned, $waiting) {
            $quantity = $planned->get($item->id, collect())->sum(fn ($r) => max(0, $r->quantity - $r->workOrders->sum('received')));
            $outstanding = $waiting->get($item->id, 0);

            return [$item->id => ['planned' => $quantity, 'waiting' => $outstanding,
                'suggested' => max(0, (int) ceil($item->target + $outstanding - $item->available - $quantity))]];
        });
    }
}
