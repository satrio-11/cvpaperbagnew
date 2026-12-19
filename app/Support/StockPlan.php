<?php

namespace App\Support;

use App\Models\Item;
use App\Models\OrderLine;
use App\Models\ProductionRequest;

class StockPlan
{
    public static function for(Item $item): array
    {
        $item = $item->fresh();
        $planned = ProductionRequest::with('workOrders')->where('type', 'restock')->where('item_id', $item->id)->get()
            ->sum(fn ($r) => max(0, $r->quantity - $r->workOrders->sum('received')));
        $waiting = OrderLine::where('item_id', $item->id)->where('active', true)
            ->whereHas('order', fn ($q) => $q->where('status', 'draft')->where('waiting_stock', true))->sum('quantity');

        return ['planned' => $planned, 'waiting' => $waiting, 'suggested' => max(0, (int) ceil($item->target + $waiting - $item->available - $planned))];
    }
}
