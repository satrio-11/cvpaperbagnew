<?php

namespace App\Support;

use App\Models\Item;
use App\Models\MaterialRequirement;
use App\Models\PurchaseLine;
use App\Models\PurchaseOrder;
use Illuminate\Support\Collection;

class MaterialPurchasePlan
{
    public static function forItems(Collection $items): Collection
    {
        $materials = $items->where('kind', 'material');
        if ($materials->isEmpty()) {
            return collect();
        }

        $ids = $materials->pluck('id');
        $requirements = MaterialRequirement::with('workOrder')->whereIn('item_id', $ids)->awaitingIssue()->get()->groupBy('item_id');
        $open = PurchaseLine::with('purchaseOrder')->whereIn('item_id', $ids)->whereColumn('accepted', '<', 'quantity')
            ->whereHas('purchaseOrder', fn ($pos) => $pos->whereIn('status', [...PurchaseOrder::OPEN_SENT, ...PurchaseOrder::OPEN_UNSENT]))
            ->get()->groupBy('item_id');

        return $materials->mapWithKeys(fn (Item $item) => [$item->id => self::calculate(
            $item, $requirements->get($item->id, collect()), $open->get($item->id, collect())
        )]);
    }

    private static function calculate(Item $item, Collection $requirements, Collection $open): array
    {
        $today = today();
        $remaining = fn (PurchaseLine $line) => round($line->quantity - $line->accepted, 3);
        $sent = $open->filter(fn ($line) => in_array($line->purchaseOrder->status, PurchaseOrder::OPEN_SENT, true));
        $pending = round($open->diff($sent)->sum($remaining), 3);
        $ordered = round($sent->sum($remaining), 3);
        $balance = MaterialAvailability::balance($item, $requirements);
        $demand = $balance['demand'];
        $projection = round($balance['before_commitments'] + $ordered - $demand, 3);
        $required = $projection < $item->minimum || $projection < 0
            ? round(max(0, max($item->target, $item->minimum) - $projection), 3) : 0.0;

        $expected = $sent->filter(fn ($line) => $line->purchaseOrder->expected_date->gte($today))
            ->sortBy(fn ($line) => $line->purchaseOrder->expected_date)->values();
        $supply = $balance['before_commitments'];
        $index = 0;
        $deadlineGap = 0.0;
        foreach ($requirements->sortBy(fn ($row) => $row->workOrder->due_date) as $row) {
            $deadline = $row->workOrder->due_date;
            while (isset($expected[$index]) && $expected[$index]->purchaseOrder->expected_date->lte($deadline)) {
                $supply += $remaining($expected[$index]);
                $index++;
            }
            $supply -= $row->quantity - $row->issued;
            $deadlineGap = max($deadlineGap, round(-$supply, 3));
        }

        return $balance + [
            'ordered' => $ordered,
            'pending' => $pending,
            'projection' => $projection,
            'required' => $required,
            'suggested' => round(max(0, $required - $pending), 3),
            'shortage' => round(max(0, $demand - $balance['before_commitments']), 3),
            'deadline_gap' => $deadlineGap,
            'overdue' => round($sent->filter(fn ($line) => $line->purchaseOrder->expected_date->lt($today))->sum($remaining), 3),
            'work' => $requirements->count() === 1 ? $requirements->first()->workOrder : null,
            'purchases' => $open->pluck('purchaseOrder')->unique('id')->values(),
        ];
    }
}
