<?php

namespace App\Services;

use App\Models\Item;
use App\Models\MaterialAddition;
use App\Models\MaterialRequirement;
use App\Models\MaterialTransfer;
use App\Models\Order;
use App\Models\OrderLine;
use App\Models\ProductionRequest;
use App\Models\PurchaseLine;
use App\Models\PurchaseOrder;
use App\Models\PurchaseReceipt;
use App\Models\Reservation;
use App\Models\Shipment;
use App\Models\ShipmentLine;
use App\Models\Supplier;
use App\Models\WorkOrder;
use App\Support\Format;
use App\Support\MaterialPurchasePlan;

class Warehouse extends Operation
{
    public function restock(Item $item, int $quantity, string $reason, string $token): int
    {
        return $this->run('warehouse.manage', $token, 'restock.'.$item->id, function () use ($item, $quantity, $reason) {
            $item = Item::lockForUpdate()->findOrFail($item->id);
            $this->ensure($item->kind === 'product' && $quantity > 0, 'Restock hanya untuk produk standar dengan jumlah positif.');
            $exists = ProductionRequest::with('workOrders')->where('item_id', $item->id)->where('type', 'restock')->get()
                ->contains(fn ($request) => $request->quantity > $request->workOrders->sum('received') || $request->workOrders->contains(fn ($work) => $work->status !== 'closed'));
            $this->ensure(! $exists, 'Masih ada kebutuhan restock aktif. Lanjutkan melalui kebutuhan produksi yang sudah terbit.');
            $id = ProductionRequest::create(['number' => self::number('RST'), 'type' => 'restock', 'item_id' => $item->id,
                'quantity' => $quantity, 'due_date' => now()->addDays(7), 'material_due_date' => now()->addDays(2), 'reason' => $reason])->id;
            $this->audit('request', $id, 'Kebutuhan restock dibuat', ['quantity' => $quantity, 'reason' => $reason]);

            return $id;
        });
    }

    public function purchase(array $data, string $token): int
    {
        return $this->run('purchase.request', $token, 'purchase.create', function () use ($data) {
            $itemIds = array_column($data['lines'], 'item_id');
            // Lock before the first consistent read so a waiting MySQL transaction sees the latest request.
            $items = Item::where('kind', 'material')->whereIn('id', $itemIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            Supplier::findOrFail($data['supplier_id']);
            $this->ensure($items->count() === count($itemIds), 'Setiap baris pengadaan harus berupa bahan baku yang berbeda.');
            $plans = MaterialPurchasePlan::forItems($items);
            $recommendation = $data['recommendation_item_id'] ?? null;
            $this->ensure($recommendation === null || $items->has($recommendation), 'Sertakan bahan asal rekomendasi atau buka formulir pengadaan manual.');
            $override = trim($data['supply_override'] ?? '');
            $total = 0;
            foreach ($data['lines'] as $line) {
                $item = $items[$line['item_id']];
                $plan = $plans[$item->id];
                if (($plan['purchases']->isNotEmpty() && (float) $line['quantity'] > $plan['suggested'])
                    || ($recommendation == $item->id && $plan['suggested'] <= 0)) {
                    $this->ensure(mb_strlen($override) >= 10, $item->name.': saran terbaru '.Format::qty($plan['suggested']).' '.$item->unit
                        .'. Periksa pasokan aktif dan isi alasan pembelian tambahan jika masih dibutuhkan.');
                }
                $total += (int) round($line['quantity'] * $line['unit_price']);
            }
            $po = PurchaseOrder::create(['number' => self::number('PO'), 'supplier_id' => $data['supplier_id'],
                'work_order_id' => $data['work_order_id'] ?? null, 'expected_date' => $data['expected_date'],
                'total' => $total, 'reason' => $data['reason'], 'status' => 'requested',
                'channel' => $data['channel'], 'created_by' => $this->actor->id]);
            $po->lines()->createMany($data['lines']);
            $this->audit('purchase', $po->id, 'Permintaan barang diajukan',
                ['total' => $total, 'status' => $po->status, 'reason' => $override !== '' ? 'Pembelian tambahan: '.$override : $data['reason']]);

            return $po->id;
        });
    }

    public function stockLimits(Item $item, float $minimum, float $target, string $token): int
    {
        return $this->run('warehouse.manage', $token, 'stock.limits.'.$item->id, function () use ($item, $minimum, $target) {
            $item = Item::lockForUpdate()->findOrFail($item->id);
            $this->ensure(in_array($item->kind, ['material', 'product'], true), 'Batas stok tersedia untuk bahan baku dan produk standar.');
            $precision = $item->kind === 'material' ? 3 : 0;
            $this->ensure($minimum >= 0 && $target >= $minimum && $target <= 10000000
                && round($minimum, $precision) === $minimum && round($target, $precision) === $target,
                'Target minimal sebesar batas minimum dan harus mengikuti presisi satuan barang.');
            $before = $item->only(['minimum', 'target']);
            $item->update(['minimum' => $minimum, 'target' => $target]);
            $this->audit('item', $item->id, 'Batas stok diperbarui', ['before' => $before, 'after' => $item->only(['minimum', 'target'])]);

            return $item->id;
        });
    }

    public function reviewPurchase(PurchaseOrder $po, bool $approve, string $reason, string $token): int
    {
        return $this->run('purchase.approve', $token, 'purchase.review.'.$po->id.'.'.($approve ? 'accept' : 'reject'), function () use ($po, $approve, $reason) {
            $po = PurchaseOrder::lockForUpdate()->findOrFail($po->id);
            $this->ensure(in_array($po->status, PurchaseOrder::AWAITING_APPROVAL, true), 'Permintaan sudah diputuskan.');
            $po->update(['status' => $approve ? 'supplier' : 'rejected', 'approved_by' => $approve ? $this->actor->id : null,
                'closing_reason' => $approve ? null : $reason]);
            $this->audit('purchase', $po->id, $approve ? 'Permintaan disetujui Asisten Pimpinan' : 'Permintaan barang ditolak', ['reason' => $reason]);

            return $po->id;
        });
    }

    public function contactSupplier(PurchaseOrder $po, array $data, bool $dispatch, string $token): int
    {
        return $this->run('purchase.communicate', $token, 'purchase.contact.'.$po->id.'.'.($dispatch ? 'dispatch' : 'note'), function () use ($po, $data, $dispatch) {
            $po = PurchaseOrder::lockForUpdate()->findOrFail($po->id);
            $this->ensure($dispatch ? $po->status === 'supplier' : in_array($po->status, ['requested', 'approval', 'verified', 'supplier', 'ordered', 'partial', 'completed'], true),
                'Status permintaan tidak mengizinkan tindakan ini.');
            if ($dispatch) {
                $po->update(['status' => 'ordered', 'channel' => $data['channel'] ?? $po->channel, 'sent_at' => now()]);
            }
            $details = array_filter([$data['channel'] ?? null, $data['contact'] ?? null, $data['notes'] ?? null]);
            $this->audit('purchase', $po->id, $dispatch ? 'Pengiriman PO ke supplier dikonfirmasi' : 'Komunikasi supplier dicatat',
                ['reason' => implode(' · ', $details)]);

            return $po->id;
        });
    }

    public function receivePurchase(PurchaseLine $line, array $data, string $token): int
    {
        return $this->run('warehouse.execute', $token, 'purchase.receive.'.$line->id, function () use ($line, $data, $token) {
            $po = PurchaseOrder::lockForUpdate()->findOrFail($line->purchase_order_id);
            $line = PurchaseLine::lockForUpdate()->findOrFail($line->id);
            $this->ensure(in_array($po->status, ['ordered', 'partial']), 'PO belum diterbitkan atau sudah ditutup.');
            $reference = trim($data['reference'] ?? '') ?: null;
            $notes = $data['notes'] ?? null;
            $rejection = $data['rejected'] > 0 ? trim($data['rejection_reason'] ?? $notes ?? '') : null;
            $this->ensure($data['accepted'] >= 0 && $data['rejected'] >= 0, 'Jumlah hasil pemeriksaan harus nol atau lebih.');
            $this->ensure($rejection === null || mb_strlen($rejection) >= 5, 'Isi alasan untuk bahan yang ditolak.');
            $this->ensure($reference === null || ! $line->receipts()->where('reference', $reference)->exists(), 'Referensi penerimaan ini sudah dicatat untuk bahan yang sama.');
            $arrived = round($data['accepted'] + $data['rejected'], 3);
            $this->ensure($arrived > 0 && $arrived <= round($line->quantity - $line->accepted, 3), 'Barang datang melebihi sisa kewajiban PO.');
            $receipt = $line->receipts()->create(['reference' => $reference, 'accepted' => $data['accepted'],
                'rejected' => $data['rejected'], 'notes' => $notes, 'rejection_reason' => $rejection,
                'proof_path' => $data['proof_path'] ?? null, 'received_by' => $this->actor->id]);
            $line->update(['accepted' => round($line->accepted + $data['accepted'], 3)]);
            Ledger::move($this->actor, $line->item, $data['accepted'], 'Penerimaan supplier', $po->number, $token, $receipt->number.($notes ? ' · '.$notes : ''));
            $po->update(['status' => $po->lines()->get()->every(fn ($l) => $l->accepted >= $l->quantity) ? 'completed' : 'partial']);
            $this->audit('purchase', $po->id, 'Bahan datang dan inbound QC dicatat', ['receipt_id' => $receipt->id, 'accepted' => $data['accepted'], 'rejected' => $data['rejected']]);

            return $po->id;
        });
    }

    public function returnSupplier(PurchaseReceipt $receipt, float $quantity, string $reason, string $token): int
    {
        return $this->run('warehouse.execute', $token, 'purchase.return.'.$receipt->id, function () use ($receipt, $quantity, $reason) {
            $receipt = PurchaseReceipt::lockForUpdate()->findOrFail($receipt->id);
            $this->ensure($quantity > 0 && $quantity <= round($receipt->rejected - $receipt->returned, 3), 'Retur melebihi barang ditolak yang belum dikembalikan.');
            $receipt->update(['returned' => round($receipt->returned + $quantity, 3)]);
            $this->audit('purchase', $receipt->purchaseLine->purchase_order_id, 'Barang gagal dikembalikan ke supplier', ['receipt_id' => $receipt->id, 'quantity' => $quantity, 'reason' => $reason]);

            return $receipt->purchaseLine->purchase_order_id;
        });
    }

    public function closePurchase(PurchaseOrder $po, string $reason, string $token): int
    {
        return $this->run('warehouse.manage', $token, 'purchase.close.'.$po->id, function () use ($po, $reason) {
            $po = PurchaseOrder::lockForUpdate()->findOrFail($po->id);
            $this->ensure(in_array($po->status, PurchaseOrder::OPEN_SENT, true), 'PO sudah ditutup atau belum diterbitkan.');
            $po->update(['status' => 'closed', 'closing_reason' => $reason]);
            $this->audit('purchase', $po->id, 'Sisa PO ditutup', ['reason' => $reason]);

            return $po->id;
        });
    }

    public function issueMaterial(MaterialRequirement $requirement, float $quantity, string $token, ?bool $requireConfirmation = null): int
    {
        return $this->run('warehouse.execute', $token, 'material.issue.'.$requirement->id, function () use ($requirement, $quantity, $token, $requireConfirmation) {
            $work = WorkOrder::lockForUpdate()->findOrFail($requirement->work_order_id);
            $requirement = $requirement->fresh();
            $this->checkMaterialHandover($work, $quantity, $requirement->initial_remaining);
            Ledger::move($this->actor, $requirement->item, -$quantity, 'Penyerahan bahan', $work->number, $token);
            $requirement->update(['issued' => round($requirement->issued + $quantity, 3)]);
            $twoParty = $requireConfirmation ?? (bool) $work->require_material_handover;
            MaterialTransfer::create([
                'number' => self::number('TRF'),
                'work_order_id' => $work->id,
                'material_requirement_id' => $requirement->id,
                'item_id' => $requirement->item_id,
                'issued_quantity' => $quantity,
                'received_quantity' => $twoParty ? null : $quantity,
                'discrepancy_quantity' => 0,
                'status' => $twoParty ? 'pending' : 'received',
                'issued_by' => $this->actor->id,
                'issued_at' => now(),
                'received_by' => $twoParty ? null : $this->actor->id,
                'received_at' => $twoParty ? null : now(),
                'notes' => $twoParty ? 'Menunggu konfirmasi penerimaan fisik oleh Produksi/Operator.' : 'Serah terima bahan awal tercatat.',
            ]);
            $work->refresh()->load(['materials', 'materialTransfers']);
            if ($work->status === 'materials' && $work->hasInitialMaterials() && $work->hasConfirmedMaterials()) {
                $work->update(['status' => 'ready']);
                Scheduling::syncForWorkOrder($work, $this->actor->id);
            }
            $this->audit('work', $work->id, $twoParty ? 'Bahan diserahkan Gudang (menunggu konfirmasi Produksi)' : 'Bahan diserahkan',
                ['requirement_id' => $requirement->id, 'quantity' => $quantity]);

            return $work->id;
        });
    }

    public function issueAddition(MaterialAddition $addition, float $quantity, string $token, ?bool $requireConfirmation = null): int
    {
        return $this->run('warehouse.execute', $token, 'material.addition-issue.'.$addition->id, function () use ($addition, $quantity, $token, $requireConfirmation) {
            $work = WorkOrder::whereHas('materialAdditions', fn ($rows) => $rows->whereKey($addition->id))->lockForUpdate()->firstOrFail();
            $addition = $addition->fresh(['requirement.item']);
            $requirement = $addition->requirement;
            $this->checkMaterialHandover($work, $quantity, $addition->remaining);
            $this->ensure($requirement->initial_remaining <= 0, 'Serahkan sisa bahan awal ini sebelum memenuhi tambahan.');
            Ledger::move($this->actor, $requirement->item, -$quantity, 'Penyerahan bahan tambahan', $work->number, $token);
            $addition->increment('issued', $quantity);
            $requirement->increment('issued', $quantity);
            $twoParty = $requireConfirmation ?? (bool) $work->require_material_handover;
            MaterialTransfer::create([
                'number' => self::number('TRF'),
                'work_order_id' => $work->id,
                'material_requirement_id' => $requirement->id,
                'material_addition_id' => $addition->id,
                'item_id' => $requirement->item_id,
                'issued_quantity' => $quantity,
                'received_quantity' => $twoParty ? null : $quantity,
                'discrepancy_quantity' => 0,
                'status' => $twoParty ? 'pending' : 'received',
                'issued_by' => $this->actor->id,
                'issued_at' => now(),
                'received_by' => $twoParty ? null : $this->actor->id,
                'received_at' => $twoParty ? null : now(),
                'notes' => $twoParty ? 'Bahan tambahan menunggu konfirmasi Produksi.' : 'Serah terima bahan tambahan.',
            ]);
            $this->audit('work', $work->id, 'Bahan tambahan diserahkan', ['addition_id' => $addition->id, 'quantity' => $quantity]);

            return $work->id;
        });
    }

    private function checkMaterialHandover(WorkOrder $work, float $quantity, float $remaining): void
    {
        $this->ensure($work->status !== 'closed', 'SPK sudah ditutup.');
        $this->ensure(! $work->isHeld(), 'Pesanan sedang direvisi atau tidak aktif. Penyerahan bahan baru ditahan.');
        $this->ensure($quantity > 0 && $quantity <= $remaining && round($quantity, 3) === $quantity, 'Jumlah melebihi sisa kebutuhan bahan atau presisinya tidak valid.');
    }

    public function returnMaterial(MaterialRequirement $requirement, float $quantity, string $notes, string $token): int
    {
        return $this->run('warehouse.execute', $token, 'material.return.'.$requirement->id, function () use ($requirement, $quantity, $notes, $token) {
            $work = WorkOrder::lockForUpdate()->findOrFail($requirement->work_order_id);
            $requirement = $requirement->fresh();
            $this->ensure($work->status !== 'closed', 'SPK sudah ditutup.');
            $remaining = $requirement->unreconciled;
            $this->ensure($quantity > 0 && $quantity <= $remaining, 'Pengembalian melebihi sisa bahan yang belum direkonsiliasi.');
            Ledger::move($this->actor, $requirement->item, $quantity, 'Bahan kembali', $work->number, $token, $notes);
            $requirement->update(['returned' => round($requirement->returned + $quantity, 3)]);
            $this->audit('work', $work->id, 'Sisa bahan diterima dan diperiksa', ['requirement_id' => $requirement->id, 'quantity' => $quantity, 'notes' => $notes]);

            return $work->id;
        });
    }

    public function receiveOutput(WorkOrder $work, int $quantity, string $notes, string $token): int
    {
        return $this->run('warehouse.execute', $token, 'work.receive.'.$work->id, function () use ($work, $quantity, $notes, $token) {
            $work = WorkOrder::lockForUpdate()->findOrFail($work->id)->load(['stages.submissions', 'productionRequest.orderLine']);
            $this->ensure($work->status !== 'closed', 'SPK telah ditutup.');
            $this->ensure($quantity > 0 && $quantity <= $work->final_passed - $work->received, 'Hasil diterima melebihi sisa lolos QC final.');
            $request = $work->productionRequest;
            $item = $request->item;
            Ledger::move($this->actor, $item, $quantity, 'Hasil produksi', $work->number, $token, $notes);
            if ($request->type === 'custom') {
                $line = $request->orderLine;
                $r = Reservation::firstOrCreate(['order_line_id' => $line->id], ['item_id' => $item->id, 'quantity' => 0]);
                $r->increment('quantity', $quantity);
                $item->increment('reserved', $quantity);
            }
            $work->increment('received', $quantity);
            $this->audit('work', $work->id, 'Hasil QC final diterima Gudang', ['quantity' => $quantity, 'notes' => $notes]);

            return $work->id;
        });
    }

    public function ship(Order $order, array $data, string $token): int
    {
        return $this->run('warehouse.execute', $token, 'order.ship.'.$order->id, function () use ($order, $data, $token) {
            $order = Order::with(['lines.reservation', 'payments'])->lockForUpdate()->findOrFail($order->id);
            $this->ensure($order->status === 'confirmed', 'Pesanan belum disahkan atau telah selesai.');
            $this->ensure($order->outstanding === 0, 'Pesanan belum lunas. Barang boleh disiapkan, belum boleh diserahkan.');
            $dispatch = $order->delivery_method !== 'pickup';
            $this->ensure(! $dispatch || trim($order->address ?? '') !== '', 'Alamat tujuan diperlukan sebelum barang dikirim.');

            $awaitPickupProof = ! $dispatch && (
                ! empty($data['await_pickup_proof'])
                || ($order->pickup_authorized_at !== null && empty($data['pickup_proof_completed']) && empty($data['pickup_proof_path']) && empty($data['pickup_collector_contact']))
            );

            $collectorName = ! $dispatch ? ($data['pickup_collector_name'] ?? $data['recipient']) : null;
            $handoverAt = (! $dispatch && ! $awaitPickupProof) ? ($data['pickup_handover_at'] ?? now()) : null;

            $shipment = Shipment::create([
                'number' => self::number('SJ'),
                'order_id' => $order->id,
                'recipient' => $data['recipient'],
                'reference' => $data['reference'] ?? null,
                'notes' => $data['notes'] ?? null,
                'created_by' => $this->actor->id,
                'waktu_kirim' => ($dispatch || $awaitPickupProof) ? now() : null,
                'nama_ekspedisi' => $order->delivery_method === 'expedition' ? ($data['nama_ekspedisi'] ?? null) : null,
                'pickup_collector_name' => $collectorName,
                'pickup_collector_contact' => $data['pickup_collector_contact'] ?? null,
                'pickup_handover_at' => $handoverAt,
                'pickup_proof_path' => $data['pickup_proof_path'] ?? null,
                'pickup_handover_notes' => $data['pickup_handover_notes'] ?? null,
                'pickup_confirmed_by' => (! $dispatch && ! $awaitPickupProof) ? $this->actor->id : null,
            ]);
            $sum = 0;
            foreach ($data['lines'] as $row) {
                $line = $order->lines->firstWhere('id', (int) $row['line_id']);
                $this->ensure((bool) $line, 'Baris pengeluaran bukan milik pesanan ini.');
                $qty = (int) $row['quantity'];
                if (! $qty) {
                    continue;
                } $sum += $qty;
                $this->ensure($qty > 0 && $qty <= $line->quantity - $line->delivered && $qty <= ($line->reservation?->quantity ?? 0), 'Jumlah melebihi sisa pesanan atau alokasi.');
                $line->reservation->decrement('quantity', $qty);
                Item::whereKey($line->item_id)->decrement('reserved', $qty);
                Ledger::move($this->actor, $line->item, -$qty, 'Pengeluaran penjualan', $shipment->number, $token.'-'.$line->id);
                $shipment->lines()->create(['order_line_id' => $line->id, 'quantity' => $qty]);
                $line->increment('delivered', $qty);
            }
            $this->ensure($sum > 0, 'Isi setidaknya satu jumlah pengeluaran.');
            $order->completeWhenFulfilled();
            $action = match (true) {
                $dispatch => 'Barang dikirim',
                $awaitPickupProof => 'Barang keluar gudang (menunggu bukti serah terima pengambilan)',
                default => 'Barang diserahkan',
            };
            $this->audit('order', $order->id, $action,
                ['shipment_id' => $shipment->id, 'quantity' => $sum, 'recipient' => $data['recipient']]);

            return $order->id;
        });
    }

    public function confirmPickupHandover(Shipment $shipment, array $data, string $token): int
    {
        return $this->run('warehouse.execute', $token, 'shipment.pickup-handover.'.$shipment->id, function () use ($shipment, $data) {
            $order = Order::lockForUpdate()->findOrFail($shipment->order_id);
            $shipment = $shipment->fresh();
            $this->ensure($order->status === 'confirmed' && $order->delivery_method === 'pickup' && $shipment->awaiting_receipt,
                'Pengambilan ini tidak sedang menunggu bukti serah terima.');
            $this->ensure(trim($data['pickup_collector_name'] ?? '') !== '' && trim($data['pickup_collector_contact'] ?? '') !== '',
                'Nama pengambil dan kontak/identitas pengambil wajib dicatat.');

            $handoverAt = $data['pickup_handover_at'] ?? now();
            $shipment->update([
                'waktu_diterima' => $handoverAt,
                'diterima_oleh' => $data['pickup_collector_name'],
                'pickup_collector_name' => $data['pickup_collector_name'],
                'pickup_collector_contact' => $data['pickup_collector_contact'],
                'pickup_handover_at' => $handoverAt,
                'pickup_handover_notes' => $data['pickup_handover_notes'] ?? null,
                'pickup_proof_path' => $data['pickup_proof_path'] ?? $shipment->pickup_proof_path,
                'pickup_confirmed_by' => $this->actor->id,
            ]);

            $completed = $order->completeWhenFulfilled();
            $this->audit('order', $order->id, 'Bukti serah terima pengambilan dilengkapi', [
                'shipment_id' => $shipment->id,
                'collector' => $shipment->pickup_collector_name,
                'pesanan_selesai' => $completed,
            ]);

            return $order->id;
        });
    }

    public function failShipment(Shipment $shipment, string $reason, string $token): int
    {
        return $this->run('warehouse.execute', $token, 'shipment.fail.'.$shipment->id, function () use ($shipment, $reason, $token) {
            $order = Order::lockForUpdate()->findOrFail($shipment->order_id);
            $shipment = Shipment::with(['lines.orderLine.item', 'lines.orderLine.reservation'])->lockForUpdate()->findOrFail($shipment->id);
            $this->ensure($order->status === 'confirmed' && $order->delivery_method !== 'pickup' && $shipment->awaiting_receipt,
                'Hanya kiriman berstatus Dikirim yang dapat dicatat gagal sampai / kembali ke Gudang.');
            $this->ensure(mb_strlen(trim($reason)) >= 5, 'Alasan pengiriman gagal wajib diisi minimal 5 karakter.');

            $restoredTotal = 0;
            foreach ($shipment->lines as $sl) {
                $qty = (int) ($sl->quantity - $sl->returned);
                if ($qty <= 0) {
                    continue;
                }
                $restoredTotal += $qty;
                $orderLine = OrderLine::lockForUpdate()->findOrFail($sl->order_line_id);
                $item = Item::lockForUpdate()->findOrFail($orderLine->item_id);
                Ledger::move($this->actor, $item, $qty, 'Retur kiriman gagal', $shipment->number, $token.'-fail-'.$sl->id, $reason);
                $reservation = Reservation::firstOrCreate(['order_line_id' => $orderLine->id], ['item_id' => $item->id, 'quantity' => 0]);
                $reservation->increment('quantity', $qty);
                $item->increment('reserved', $qty);
                $orderLine->update(['delivered' => max(0, $orderLine->delivered - $qty)]);
                $sl->increment('returned', $qty);
            }

            $shipment->update([
                'failed_at' => now(),
                'failure_reason' => $reason,
                'failed_by' => $this->actor->id,
            ]);

            $this->audit('order', $order->id, 'Pengiriman gagal dan stok kembali dialokasikan', [
                'shipment_id' => $shipment->id,
                'quantity' => $restoredTotal,
                'reason' => $reason,
            ]);

            return $order->id;
        });
    }

    public function returnCustomer(ShipmentLine $line, int $quantity, int $accepted, string $reason, string $token): int
    {
        return $this->run('warehouse.execute', $token, 'shipment.return.'.$line->id, function () use ($line, $quantity, $accepted, $reason, $token) {
            $line = ShipmentLine::lockForUpdate()->findOrFail($line->id);
            $this->ensure(! $line->shipment->awaiting_receipt, 'Konfirmasi penerimaan pelanggan sebelum mencatat retur pelanggan.');
            $this->ensure($quantity > 0 && $quantity <= $line->quantity - $line->returned && $accepted <= $quantity && $accepted >= 0, 'Retur melebihi pengeluaran asal atau hasil pemeriksaan tidak valid.');
            $line->increment('returned', $quantity);
            Ledger::move($this->actor, $line->orderLine->item, $accepted, 'Retur pelanggan', $line->shipment->number, $token, $reason);
            $this->audit('order', $line->shipment->order_id, 'Retur pelanggan diperiksa', ['shipment_line_id' => $line->id, 'quantity' => $quantity, 'accepted' => $accepted, 'held' => $quantity - $accepted, 'reason' => $reason]);

            return $line->shipment->order_id;
        });
    }

    public function adjust(Item $item, float $baseline, float $counted, string $reason, string $token): int
    {
        return $this->run('warehouse.manage', $token, 'stock.adjust.'.$item->id, function () use ($item, $baseline, $counted, $reason, $token) {
            $item = $item->fresh();
            $this->ensure(round($item->stock - $baseline, 3) === 0.0, 'Saldo berubah sejak formulir dibuka. Hitung ulang sebelum koreksi.');
            $this->ensure($counted >= $item->reserved, 'Hasil hitung lebih kecil dari alokasi aktif. Selesaikan alokasi dahulu.');
            Ledger::move($this->actor, $item, $counted - $baseline, 'Penyesuaian opname', self::number('OPN'), $token, $reason);
            $this->audit('item', $item->id, 'Opname divalidasi', ['baseline' => $baseline, 'counted' => $counted, 'reason' => $reason]);

            return $item->id;
        });
    }
}
