<?php

namespace App\Support;

use App\Models\WorkOrder;
use Illuminate\Support\Collection;

class MaterialSupplyAlert
{
    /**
     * Evaluate material readiness and PO arrival dates against a WorkOrder's material deadline
     * without exposing raw warehouse stock numbers to Production.
     *
     * @return array<int, array{item_name: string, type: string, short_label: string, message: string, po_number: ?string}>
     */
    public static function forWorkOrder(WorkOrder $work, ?Collection $plans = null): array
    {
        if ($work->status === 'closed') {
            return [];
        }

        $work->loadMissing(['materials.item', 'scheduleSlot']);
        $pendingReqs = $work->materials->filter(fn ($req) => $req->initial_remaining > 0 && $req->item !== null);
        if ($pendingReqs->isEmpty()) {
            return [];
        }

        $plans ??= MaterialPurchasePlan::forItems($pendingReqs->pluck('item')->unique('id'));
        $deadline = ($work->scheduleSlot?->material_due_date ?? $work->start_date)->copy()->startOfDay();
        $today = today();
        $alerts = [];

        foreach ($pendingReqs as $req) {
            $item = $req->item;
            if ((float) $item->available >= (float) $req->initial_remaining) {
                continue;
            }

            $plan = $plans->get($item->id);
            if (! is_array($plan)) {
                continue;
            }

            $purchases = ($plan['purchases'] ?? collect())->sortBy('expected_date')->values();
            $latePo = $purchases->first(fn ($po) => $po->expected_date && $po->expected_date->gt($deadline));
            $overduePo = $purchases->first(fn ($po) => $po->expected_date && $po->expected_date->lt($today));

            if ($latePo) {
                $alerts[] = [
                    'item_name' => $item->name,
                    'type' => 'late_po',
                    'short_label' => 'PO '.$latePo->number.' tiba '.Format::dateShort($latePo->expected_date).' (lewat tenggat)',
                    'message' => 'Bahan '.$item->name.' belum siap; estimasi '.$latePo->number.' tiba '.$latePo->expected_date->translatedFormat('d M Y').' (melewati tenggat bahan '.$deadline->translatedFormat('d M Y').').',
                    'po_number' => $latePo->number,
                ];
            } elseif ($overduePo) {
                $alerts[] = [
                    'item_name' => $item->name,
                    'type' => 'overdue_po',
                    'short_label' => 'PO '.$overduePo->number.' terlambat',
                    'message' => 'Bahan '.$item->name.' belum mencukupi; '.$overduePo->number.' melewati perkiraan tiba '.$overduePo->expected_date->translatedFormat('d M Y').'.',
                    'po_number' => $overduePo->number,
                ];
            } elseif (($plan['deadline_gap'] ?? 0) > 0 || $purchases->isEmpty()) {
                $alerts[] = [
                    'item_name' => $item->name,
                    'type' => 'shortage',
                    'short_label' => 'Stok bahan kurang',
                    'message' => 'Bahan '.$item->name.' belum mencukupi untuk tenggat '.$deadline->translatedFormat('d M Y').' (menunggu pembelian Gudang).',
                    'po_number' => null,
                ];
            }
        }

        return $alerts;
    }
}
