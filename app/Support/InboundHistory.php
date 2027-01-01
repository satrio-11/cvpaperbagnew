<?php

namespace App\Support;

use App\Models\AuditEvent;
use App\Models\MaterialReturnReceipt;
use App\Models\OutputReceipt;
use App\Models\PurchaseReceipt;
use App\Models\ShipmentLine;
use Illuminate\Support\Collection;

/** Riwayat penerimaan Gudang dengan kolom yang sama untuk semua kategori barang masuk. */
final class InboundHistory
{
    private const LIMIT = 50;

    private const RETURN_ACTION = 'Retur pelanggan diperiksa';

    public static function count(string $tab): int
    {
        return match ($tab) {
            'pembelian' => PurchaseReceipt::count(),
            'produksi' => OutputReceipt::count(),
            'sisa' => MaterialReturnReceipt::count(),
            default => AuditEvent::where('action', self::RETURN_ACTION)->count(),
        };
    }

    /** @return Collection<int, array<string, mixed>> */
    public static function rows(string $tab): Collection
    {
        return match ($tab) {
            'pembelian' => self::purchases(),
            'produksi' => self::outputs(),
            'sisa' => self::materialReturns(),
            default => self::customerReturns(),
        };
    }

    private static function purchases(): Collection
    {
        return PurchaseReceipt::with(['purchaseLine.item', 'purchaseLine.purchaseOrder.supplier', 'receiver'])
            ->latest('id')->take(self::LIMIT)->get()->map(function ($receipt) {
                $line = $receipt->purchaseLine;

                return [
                    'number' => $line->purchaseOrder->number,
                    'source' => $line->purchaseOrder->supplier->name,
                    'item' => $line->item->name,
                    'quantity' => Format::qty($receipt->accepted).' '.$line->item->unit,
                    'remark' => $receipt->rejected > 0 ? Format::qty($receipt->rejected).' ditolak' : null,
                    'by' => $receipt->receiver?->name,
                    'at' => $receipt->created_at,
                    'proof' => $receipt->proof_path ? route('purchases.receipt.proof', [$receipt, 'preview' => 1]) : null,
                    'detail' => route('purchases.show', $line->purchaseOrder),
                ];
            });
    }

    private static function outputs(): Collection
    {
        return OutputReceipt::with(['handover.workOrder.productionRequest.item', 'receiver',
            ...array_map(fn ($relation) => 'handover.workOrder.productionRequest.orderLine.order.'.$relation, OrderNextStep::RELATIONS)])
            ->latest('id')->take(self::LIMIT)->get()->filter(fn ($receipt) => $receipt->handover?->workOrder)->map(function ($receipt) {
                $work = $receipt->handover->workOrder;
                $order = $work->productionRequest->type === 'custom' ? $work->productionRequest->orderLine?->order : null;
                $next = $order ? OrderNextStep::for($order) : null;

                return [
                    'number' => $receipt->handover->number,
                    'source' => $work->number.' · '.($work->productionRequest->type === 'custom' ? 'Custom' : 'Restock'),
                    'item' => $work->productionRequest->item->name,
                    'quantity' => Format::qty($receipt->quantity).' pcs',
                    'remark' => null,
                    'by' => $receipt->receiver?->name,
                    'at' => $receipt->created_at,
                    'proof' => $receipt->bukti_terima_path ? route('attachments.show', ['handover-receipt-proof', $receipt->id, 'preview' => 1]) : null,
                    'print' => route('documents.show', ['output', $receipt->output_handover_id]),
                    'status' => $next ? $next['title'] : 'Masuk stok siap jual',
                    'status_note' => $next ? ($next['owner'] ? 'Menunggu '.$next['owner'].' · '.$order->number : $order->number) : null,
                    'status_tone' => ! $next || ! $next['role'] ? 'green' : ($next['role'] === 'clerk' ? 'blue' : 'yellow'),
                    'detail' => $order ? route('orders.show', $order) : null,
                ];
            });
    }

    private static function materialReturns(): Collection
    {
        return MaterialReturnReceipt::with(['line.materialReturn.workOrder', 'line.requirement.item', 'receiver'])
            ->latest('id')->take(self::LIMIT)->get()->map(fn ($receipt) => [
                'number' => $receipt->line->materialReturn->number,
                'source' => $receipt->line->materialReturn->workOrder->number,
                'item' => $receipt->line->requirement->item->name,
                'quantity' => Format::qty($receipt->quantity).' '.$receipt->line->requirement->item->unit,
                'remark' => null,
                'by' => $receipt->receiver?->name,
                'at' => $receipt->created_at,
                'proof' => $receipt->bukti_terima_path ? route('attachments.show', ['return-receipt-proof', $receipt->id, 'preview' => 1]) : null,
                'print' => route('documents.show', ['return', $receipt->line->material_return_id]),
                'detail' => route('returns.show', $receipt->line->materialReturn),
            ]);
    }

    private static function customerReturns(): Collection
    {
        $events = AuditEvent::with('user')->where('action', self::RETURN_ACTION)->latest('id')->take(self::LIMIT)->get();
        $lines = ShipmentLine::with(['shipment.order', 'orderLine.item'])
            ->whereIn('id', $events->pluck('data.shipment_line_id')->filter()->unique())->get()->keyBy('id');

        return $events->filter(fn ($event) => $lines->has($event->data['shipment_line_id'] ?? 0))->map(function ($event) use ($lines) {
            $line = $lines->get($event->data['shipment_line_id']);
            $held = (int) ($event->data['held'] ?? 0);

            return [
                'number' => $line->shipment->number,
                'source' => $line->shipment->order->customer_name,
                'item' => $line->orderLine->item->name,
                'quantity' => Format::qty($event->data['quantity'] ?? 0).' pcs',
                'remark' => $held > 0 ? Format::qty($held).' tidak layak jual' : 'Layak jual',
                'by' => $event->user?->name,
                'at' => $event->created_at,
                'proof' => null,
                'detail' => route('orders.show', $line->shipment->order).'#retur-pelanggan',
            ];
        });
    }
}
