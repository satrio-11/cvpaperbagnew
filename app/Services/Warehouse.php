<?php

namespace App\Services;

use App\Models\Item;
use App\Models\MaterialAddition;
use App\Models\MaterialRequirement;
use App\Models\MaterialTransferLine;
use App\Models\Order;
use App\Models\ProductionRequest;
use App\Models\PurchaseLine;
use App\Models\PurchaseOrder;
use App\Models\PurchaseReceipt;
use App\Models\Reservation;
use App\Models\Shipment;
use App\Models\ShipmentLine;
use App\Models\Supplier;
use App\Models\WorkOrder;
use App\Models\MaterialTransfer;
use App\Models\OutputHandover;
use App\Support\Format;
use App\Support\MaterialPurchasePlan;
use Illuminate\Support\Facades\Gate;

class Warehouse extends Operation
{
    public function restock(Item $item, int $quantity, string $reason, string $token): int
    {
        return $this->run('warehouse.manage', $token, 'restock.'.$item->id, function () use ($item, $quantity, $reason) {
            $item = Item::lockForUpdate()->findOrFail($item->id);
            $this->ensure($item->kind === 'product' && $quantity > 0, 'Restock hanya untuk produk standar dengan jumlah positif.');
            $pendingUnplanned = ProductionRequest::with('workOrders')->where('item_id', $item->id)->where('type', 'restock')->get()
                ->first(fn ($request) => $request->remaining > 0);
            $this->ensure(! $pendingUnplanned, 'Sudah ada permintaan restock '.$pendingUnplanned?->number.' ('.Format::qty($pendingUnplanned?->remaining ?? 0).' pcs) menunggu SPK di Produksi.');
            $id = ProductionRequest::create(['number' => self::number('RST'), 'type' => 'restock', 'item_id' => $item->id,
                'quantity' => $quantity, 'due_date' => now()->addDays(7), 'reason' => $reason])->id;
            $this->audit('request', $id, 'Kebutuhan restock dibuat', ['quantity' => $quantity, 'reason' => $reason]);
            NotificationHub::notifyRoles(
                ['production'],
                'restock_requested',
                'Permintaan restock baru dari Gudang',
                $item->name.' ('.$quantity.' pcs): '.$reason,
                route('production.need', $id),
                'production_request',
                $id,
                $this->actor
            );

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
            $autoWorkId = $data['work_order_id'] ?? null;
            if ($autoWorkId === null && $recommendation !== null && isset($plans[$recommendation])) {
                $autoWorkId = $plans[$recommendation]['work']?->id;
            }
            $po = PurchaseOrder::create(['number' => self::sequentialNumber('PO', 'pesanan_pembelian'), 'supplier_id' => $data['supplier_id'],
                'work_order_id' => $autoWorkId, 'expected_date' => $data['expected_date'],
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

    public function issueMaterial(MaterialRequirement $requirement, float $quantity, string $token, array $evidence = []): int
    {
        return $this->run('warehouse.execute', $token, 'material.issue.'.$requirement->id, function () use ($requirement, $quantity, $token, $evidence) {
            $work = WorkOrder::lockForUpdate()->findOrFail($requirement->work_order_id);
            $requirement = $requirement->fresh();
            $this->checkMaterialHandover($work, $quantity, $requirement->initial_remaining);
            Ledger::move($this->actor, $requirement->item, -$quantity, 'Penyerahan bahan', $work->number, $token, $evidence['notes'] ?? null);
            $requirement->update(['issued' => round($requirement->issued + $quantity, 3)]);
            $transfer = $this->recordMaterialTransfer($work, $requirement, $quantity, null, $evidence);
            if ($work->status === 'materials' && $work->hasInitialMaterials()) {
                $work->update(['status' => 'ready']);
            }
            $this->audit('work', $work->id, 'Bahan diserahkan', [
                'requirement_id' => $requirement->id,
                'quantity' => $quantity,
                'notes' => $evidence['notes'] ?? null,
                'has_proof' => (bool) ($evidence['bukti_keluar_path'] ?? null),
            ]);
            $this->notifyStbDispatched($work, $transfer);

            return $work->id;
        });
    }

    public function issueAddition(MaterialAddition $addition, float $quantity, string $token, array $evidence = []): int
    {
        return $this->run('warehouse.execute', $token, 'material.addition-issue.'.$addition->id, function () use ($addition, $quantity, $token, $evidence) {
            $work = WorkOrder::whereHas('materialAdditions', fn ($rows) => $rows->whereKey($addition->id))->lockForUpdate()->firstOrFail();
            $addition = $addition->fresh(['requirement.item']);
            $requirement = $addition->requirement;
            $this->checkMaterialHandover($work, $quantity, $addition->remaining);
            $this->ensure($requirement->initial_remaining <= 0, 'Serahkan sisa bahan awal ini sebelum memenuhi tambahan.');
            Ledger::move($this->actor, $requirement->item, -$quantity, 'Penyerahan bahan tambahan', $work->number, $token, $evidence['notes'] ?? null);
            $addition->increment('issued', $quantity);
            $requirement->increment('issued', $quantity);
            $transfer = $this->recordMaterialTransfer($work, $requirement, $quantity, $addition->id, $evidence);
            $this->audit('work', $work->id, 'Bahan tambahan diserahkan', [
                'addition_id' => $addition->id,
                'quantity' => $quantity,
                'notes' => $evidence['notes'] ?? null,
                'has_proof' => (bool) ($evidence['bukti_keluar_path'] ?? null),
            ]);
            $this->notifyStbDispatched($work, $transfer);

            return $work->id;
        });
    }

    public function issueWorkOrderMaterials(WorkOrder $work, array $entries, string $token, array $evidence = []): int
    {
        return $this->run('warehouse.execute', $token, 'work.issue-all.'.$work->id, function () use ($work, $entries, $token, $evidence) {
            $work = WorkOrder::lockForUpdate()->findOrFail($work->id);
            $this->ensure($work->status !== 'closed', 'SPK sudah ditutup.');
            $this->ensure(! $work->isHeld(), 'Pesanan sedang direvisi atau tidak aktif. Penyerahan bahan baru ditahan.');

            $reqs = $work->materials()->with('item')->get()->keyBy('id');
            $adds = $work->materialAdditions()->with('requirement.item')->whereNull('cancelled_at')->get()->keyBy('id');
            $notes = trim((string) ($evidence['notes'] ?? '')) ?: null;
            $proofPath = $evidence['bukti_keluar_path'] ?? null;
            $signaturePath = $evidence['ttd_pengirim_path'] ?? null;

            $linesToCreate = [];
            $summary = [];

            foreach ($entries as $entry) {
                $qty = round((float) ($entry['quantity'] ?? 0), 3);
                if ($qty <= 0) {
                    $this->ensure($qty == 0.0, 'Jumlah diserahkan tidak boleh negatif.');

                    continue;
                }
                $this->ensure($qty == (float) ($entry['quantity'] ?? 0), 'Presisi jumlah maksimal 3 desimal.');

                if (! empty($entry['addition_id'])) {
                    $addition = $adds->get((int) $entry['addition_id']);
                    $this->ensure($addition !== null, 'Bahan tambahan tidak sesuai dengan SPK ini.');
                    $requirement = $reqs->get($addition->material_requirement_id);
                    $this->ensure($requirement !== null && $qty <= $addition->remaining, 'Jumlah melebihi sisa kebutuhan bahan tambahan.');
                    $this->ensure($requirement->initial_remaining <= 0, 'Serahkan sisa bahan awal '.$requirement->item->name.' terlebih dahulu.');
                    Ledger::move($this->actor, $requirement->item, -$qty, 'Penyerahan bahan tambahan', $work->number, $token.'-add-'.$addition->id, $notes);
                    $addition->increment('issued', $qty);
                    $requirement->increment('issued', $qty);
                    $linesToCreate[] = [
                        'material_requirement_id' => $requirement->id,
                        'material_addition_id' => $addition->id,
                        'quantity' => $qty,
                    ];
                    $summary[] = ['addition_id' => $addition->id, 'quantity' => $qty];
                } else {
                    $requirement = $reqs->get((int) ($entry['requirement_id'] ?? 0));
                    $this->ensure($requirement !== null, 'Baris kebutuhan bahan tidak sesuai dengan SPK ini.');
                    $this->ensure($qty <= $requirement->initial_remaining, 'Jumlah '.$requirement->item->name.' melebihi sisa kebutuhan awal.');
                    Ledger::move($this->actor, $requirement->item, -$qty, 'Penyerahan bahan', $work->number, $token.'-req-'.$requirement->id, $notes);
                    $requirement->update(['issued' => round($requirement->issued + $qty, 3)]);
                    $linesToCreate[] = [
                        'material_requirement_id' => $requirement->id,
                        'material_addition_id' => null,
                        'quantity' => $qty,
                    ];
                    $summary[] = ['requirement_id' => $requirement->id, 'quantity' => $qty];
                }
            }

            $this->ensure(! empty($linesToCreate), 'Isi minimal satu jumlah bahan yang diserahkan.');

            $transfer = MaterialTransfer::create([
                'number' => self::number('STB'),
                'work_order_id' => $work->id,
                'created_by' => $this->actor->id,
                'issued_by' => $this->actor->id,
                'issued_at' => now(),
                'notes' => $notes,
                'ttd_pengirim_path' => $signaturePath,
                'bukti_keluar_path' => $proofPath,
            ]);
            $transfer->lines()->createMany($linesToCreate);

            if ($work->status === 'materials' && $work->fresh()->hasInitialMaterials()) {
                $work->update(['status' => 'ready']);
            }
            $this->audit('work', $work->id, 'Bahan diserahkan', [
                'transfer_id' => $transfer->id,
                'lines' => $summary,
                'notes' => $notes,
                'has_proof' => (bool) $proofPath,
            ]);
            $this->notifyStbDispatched($work, $transfer);

            return $work->id;
        });
    }

    public function previewWorkOrderStb(WorkOrder $work, array $entries, ?string $notes = null): MaterialTransfer
    {
        Gate::forUser($this->actor)->authorize('warehouse.execute');
        $work->loadMissing(['productionRequest.item', 'operator', 'materials.item', 'materialAdditions.requirement.item']);
        $reqs = $work->materials->keyBy('id');
        $adds = $work->materialAdditions->keyBy('id');

        $transfer = new MaterialTransfer([
            'number' => self::number('STB'),
            'work_order_id' => $work->id,
            'created_by' => $this->actor->id,
            'issued_by' => $this->actor->id,
            'issued_at' => now(),
            'notes' => $notes,
        ]);
        $transfer->created_at = now();

        $previewLines = collect();
        foreach ($entries as $entry) {
            $qty = (float) ($entry['quantity'] ?? 0);
            if ($qty <= 0) {
                continue;
            }
            $req = ! empty($entry['addition_id'])
                ? $adds->get((int) $entry['addition_id'])?->requirement
                : $reqs->get((int) ($entry['requirement_id'] ?? 0));
            if (! $req) {
                continue;
            }
            $line = new MaterialTransferLine([
                'material_requirement_id' => $req->id,
                'material_addition_id' => ! empty($entry['addition_id']) ? (int) $entry['addition_id'] : null,
                'quantity' => $qty,
            ]);
            $line->setRelation('requirement', $req);
            $line->setRelation('receipts', collect());
            $line->setRelation('resolver', null);
            $previewLines->push($line);
        }

        if ($previewLines->isEmpty()) {
            foreach ($reqs as $req) {
                if ($req->initial_remaining > 0) {
                    $line = new MaterialTransferLine(['material_requirement_id' => $req->id, 'quantity' => $req->initial_remaining]);
                    $line->setRelation('requirement', $req);
                    $line->setRelation('receipts', collect());
                    $line->setRelation('resolver', null);
                    $previewLines->push($line);
                }
            }
        }

        return $transfer
            ->setRelation('workOrder', $work)
            ->setRelation('creator', $this->actor)
            ->setRelation('issuer', $this->actor)
            ->setRelation('lines', $previewLines);
    }

    public function previewMaterialTransfer(WorkOrder $work, MaterialRequirement $requirement, float $quantity, ?int $additionId = null, ?string $notes = null): MaterialTransfer
    {
        Gate::forUser($this->actor)->authorize('warehouse.execute');
        $work->loadMissing(['productionRequest.item', 'operator']);
        $requirement->loadMissing('item');
        $transfer = new MaterialTransfer([
            'number' => self::number('STB'),
            'work_order_id' => $work->id,
            'created_by' => $this->actor->id,
            'issued_by' => $this->actor->id,
            'issued_at' => now(),
            'notes' => $notes,
        ]);
        $transfer->created_at = now();
        $line = new MaterialTransferLine([
            'material_requirement_id' => $requirement->id,
            'material_addition_id' => $additionId,
            'quantity' => $quantity,
        ]);
        $line->setRelation('requirement', $requirement);
        $line->setRelation('receipts', collect());
        $line->setRelation('resolver', null);

        return $transfer
            ->setRelation('workOrder', $work)
            ->setRelation('creator', $this->actor)
            ->setRelation('issuer', $this->actor)
            ->setRelation('lines', collect([$line]));
    }

    private function checkMaterialHandover(WorkOrder $work, float $quantity, float $remaining): void
    {
        $this->ensure($work->status !== 'closed', 'SPK sudah ditutup.');
        $this->ensure(! $work->isHeld(), 'Pesanan sedang direvisi atau tidak aktif. Penyerahan bahan baru ditahan.');
        $this->ensure($quantity > 0 && $quantity <= $remaining && round($quantity, 3) === $quantity, 'Jumlah melebihi sisa kebutuhan bahan atau presisinya tidak valid.');
    }

    private function recordMaterialTransfer(WorkOrder $work, MaterialRequirement $requirement, float $quantity, ?int $additionId = null, array $evidence = []): MaterialTransfer
    {
        $proofPath = $evidence['bukti_keluar_path'] ?? null;
        $signaturePath = $evidence['ttd_pengirim_path'] ?? null;
        $notes = trim((string) ($evidence['notes'] ?? '')) ?: null;

        if ($additionId === null) {
            $openBatch = MaterialTransfer::where('work_order_id', $work->id)
                ->whereNotNull('issued_at')
                ->whereNull('cancelled_at')
                ->where('issued_by', $this->actor->id)
                ->whereDate('issued_at', today())
                ->whereHas('lines')
                ->whereDoesntHave('lines', fn ($q) => $q->whereNotNull('material_addition_id')
                    ->orWhere('material_requirement_id', $requirement->id)
                    ->orWhere('discrepancy_quantity', '>', 0)
                    ->orWhereHas('receipts'))
                ->when($proofPath !== null, fn ($q) => $q->whereNull('bukti_keluar_path'))
                ->when($signaturePath !== null, fn ($q) => $q->whereNull('ttd_pengirim_path'))
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if ($openBatch) {
                $updates = array_filter([
                    'bukti_keluar_path' => $proofPath,
                    'ttd_pengirim_path' => $signaturePath,
                    'notes' => $notes ? ($openBatch->notes ? $openBatch->notes."\n".$notes : $notes) : null,
                ], fn ($v) => $v !== null);
                if (! empty($updates)) {
                    $openBatch->update($updates);
                }
                $openBatch->lines()->create([
                    'material_requirement_id' => $requirement->id,
                    'material_addition_id' => null,
                    'quantity' => $quantity,
                ]);

                return $openBatch->fresh('lines');
            }
        }

        $transfer = MaterialTransfer::create([
            'number' => self::number('STB'),
            'work_order_id' => $work->id,
            'created_by' => $this->actor->id,
            'issued_by' => $this->actor->id,
            'issued_at' => now(),
            'notes' => $notes,
            'ttd_pengirim_path' => $signaturePath,
            'bukti_keluar_path' => $proofPath,
        ]);
        $transfer->lines()->create(['material_requirement_id' => $requirement->id,
            'material_addition_id' => $additionId, 'quantity' => $quantity]);

        return $transfer;
    }

    private function notifyStbDispatched(WorkOrder $work, MaterialTransfer $transfer): void
    {
        $lineCount = $transfer->lines()->count();
        $detail = $lineCount > 1 ? " ({$lineCount} bahan)" : '';
        $msg = $transfer->number.' untuk '.$work->number.$detail.' telah dikeluarkan Gudang dan menunggu konfirmasi penerimaan fisik.';
        $url = route('transfers.show', $transfer);
        $updated = \App\Models\InterdivisionNotification::where('subject_type', 'transfer')
            ->where('subject_id', $transfer->id)
            ->where('event_key', 'stb_dispatched')
            ->whereNull('read_at')
            ->update(['message' => $msg]);
        if ($updated === 0) {
            NotificationHub::notifyUsers([$work->operator_id], 'stb_dispatched', 'Bahan dikirim ke Produksi', $msg, $url, 'transfer', $transfer->id, $this->actor);
            NotificationHub::notifyRoles(['production'], 'stb_dispatched', 'Bahan dikirim ke Produksi', $msg, $url, 'transfer', $transfer->id, $this->actor);
        }
    }

    public function returnMaterial(MaterialRequirement $requirement, float $quantity, string $notes, string $token): int
    {
        return $this->run('warehouse.execute', $token, 'material.return.'.$requirement->id, function () use ($requirement, $quantity, $notes, $token) {
            $work = WorkOrder::lockForUpdate()->findOrFail($requirement->work_order_id);
            $requirement = $requirement->fresh();
            $this->ensure($work->status !== 'closed', 'SPK sudah ditutup.');
            $remaining = $requirement->unreconciled;
            if ($work->requires_material_receipt) {
                $this->ensure($work->isHeld() || $work->stages()->whereNotNull('started_at')->exists(), 'Sisa bahan baru dikembalikan setelah pekerjaan dimulai. Jika pekerjaan batal/revisi sebelum mulai, tahan SPK dan rekonsiliasi terlebih dahulu.');
                $accepted = $requirement->transferLines()->with('receipts')->get()->sum('accepted');
                $this->ensure($quantity <= round($accepted - $requirement->consumed - $requirement->production_waste - $requirement->returned - $requirement->open_return_pending, 3), 'Sisa belum tercatat diterima Produksi atau sudah diajukan pada pengembalian bahan aktif.');
            } else {
                $this->ensure($quantity <= round($remaining - $requirement->open_return_pending, 3), 'Jumlah pengembalian melebihi sisa bahan atau sudah diajukan pada pengembalian bahan aktif.');
            }
            $this->ensure($quantity > 0 && $quantity <= $remaining, 'Pengembalian melebihi sisa bahan yang belum direkonsiliasi.');
            Ledger::move($this->actor, $requirement->item, $quantity, 'Bahan kembali', $work->number, $token, $notes);
            $requirement->update(['returned' => round($requirement->returned + $quantity, 3)]);
            $this->audit('work', $work->id, 'Sisa bahan diterima dan diperiksa', ['requirement_id' => $requirement->id, 'quantity' => $quantity, 'notes' => $notes]);

            return $work->id;
        });
    }

    public function receiveOutput(WorkOrder $work, int $quantity, string $notes, string $token, array $evidence = []): int
    {
        return $this->run('warehouse.execute', $token, 'work.receive.'.$work->id, function () use ($work, $quantity, $notes, $token, $evidence) {
            $work = WorkOrder::lockForUpdate()->findOrFail($work->id)->load(['stages.submissions', 'productionRequest.orderLine']);
            $this->ensure($work->status !== 'closed', 'SPK telah ditutup.');
            $this->ensure($quantity > 0 && $quantity <= $work->final_passed - $work->received, 'Hasil diterima melebihi sisa lolos QC final.');
            $handovers = OutputHandover::where('work_order_id', $work->id)->with('receipts')->orderBy('id')->get();
            $this->ensure(! $work->requires_material_receipt || $quantity <= $handovers->sum('remaining'), 'Produksi belum menerbitkan dokumen serah hasil untuk jumlah ini.');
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
            $remaining = $quantity;
            foreach ($handovers as $handover) {
                $take = min($remaining, $handover->remaining);
                if ($take > 0) {
                    $handover->receipts()->create([
                        'quantity' => $take,
                        'received_by' => $this->actor->id,
                        'notes' => $notes,
                        'ttd_penerima_path' => $evidence['ttd_penerima_path'] ?? null,
                        'bukti_terima_path' => $evidence['bukti_terima_path'] ?? null,
                    ]);
                    $remaining -= $take;
                }
            }
            $this->audit('work', $work->id, 'Hasil QC final diterima Gudang', ['quantity' => $quantity, 'notes' => $notes]);
            if ($request->type === 'custom' && $request->orderLine?->order) {
                $custOrder = $request->orderLine->order->load('payments');
                $nextNote = $custOrder->outstanding > 0
                    ? 'Menunggu pelunasan ('.Format::money($custOrder->outstanding).') sebelum pengeluaran.'
                    : 'Sudah lunas dan siap dikeluarkan Gudang.';
                NotificationHub::notifyRoles(
                    ['sales'],
                    'custom_output_received',
                    'Hasil produksi Custom diterima Gudang',
                    $custOrder->number.' · '.$quantity.' pcs diterima Gudang. '.$nextNote,
                    route('orders.show', $custOrder),
                    'order',
                    $custOrder->id,
                    $this->actor
                );
            }

            return $work->id;
        });
    }

    public function previewShipment(Order $order, array $data, string $token): Shipment
    {
        Gate::forUser($this->actor)->authorize('sales.ship');

        return $this->prepareShipment($order->load(['lines.reservation', 'payments']), $data, $token);
    }

    private function prepareShipment(Order $order, array $data, string $token): Shipment
    {
        $this->ensure($order->status === 'confirmed', 'Pesanan belum disahkan atau telah selesai.');
        $this->ensure($order->outstanding === 0, 'Pesanan belum lunas. Barang boleh disiapkan, belum boleh diserahkan.');
        $pickup = $order->delivery_method === 'pickup';
        $this->ensure($pickup || trim($order->address ?? '') !== '', 'Alamat tujuan diperlukan sebelum barang dikirim.');
        $courier = $order->delivery_method === 'delivery' ? trim($data['nama_kurir'] ?? '') : '';
        $this->ensure(mb_strlen($courier) <= 150, 'Nama kurir maksimal 150 karakter.');
        $shipment = new Shipment([
            'number' => self::sequentialNumber('SJ', 'penyerahan'), 'order_id' => $order->id,
            'recipient' => $data['recipient'], 'nama_kurir' => $courier !== '' ? $courier : null,
            'reference' => $pickup ? null : ($data['reference'] ?? null), 'notes' => $data['notes'] ?? null,
            'created_by' => $this->actor->id, 'requires_receipt' => ! $pickup,
            'nama_ekspedisi' => $order->delivery_method === 'expedition' ? ($data['nama_ekspedisi'] ?? null) : null,
        ]);
        $lines = collect();
        foreach ($data['lines'] as $row) {
            $line = $order->lines->firstWhere('id', (int) $row['line_id']);
            $this->ensure($line !== null, 'Baris pengeluaran bukan milik pesanan ini.');
            $qty = (int) $row['quantity'];
            if ($qty === 0) {
                continue;
            }
            $this->ensure(! $lines->contains('order_line_id', $line->id), 'Baris pengeluaran tidak boleh berulang.');
            $this->ensure($qty > 0 && $qty <= $line->quantity - $line->delivered && $qty <= ($line->reservation?->quantity ?? 0), 'Jumlah melebihi sisa pesanan atau alokasi.');
            $lines->push((new ShipmentLine(['order_line_id' => $line->id, 'quantity' => $qty]))->setRelation('orderLine', $line));
        }
        $this->ensure($lines->isNotEmpty(), 'Isi setidaknya satu jumlah pengeluaran.');

        return $shipment->setRelation('order', $order)->setRelation('creator', $this->actor)->setRelation('lines', $lines);
    }

    public function ship(Order $order, array $data, string $token): int
    {
        return $this->run('sales.ship', $token, 'order.ship.'.$order->id, function () use ($order, $data, $token) {
            $order = Order::with(['lines.reservation', 'payments'])->lockForUpdate()->findOrFail($order->id);
            $shipment = $this->prepareShipment($order, $data, $token);
            $pickup = $order->delivery_method === 'pickup';
            $shipment->waktu_kirim = now();
            $shipment->bukti_keluar_path = $data['bukti_keluar_path'] ?? null;
            $shipment->ttd_gudang_path = $data['ttd_gudang_path'] ?? null;
            if ($pickup) {
                $shipment->diterima_oleh = $shipment->recipient;
                $shipment->waktu_diterima = $shipment->waktu_kirim;
                $shipment->dikonfirmasi_oleh = $this->actor->id;
                $shipment->dikonfirmasi_pada = $shipment->waktu_kirim;
                $shipment->sumber_konfirmasi = 'tanda_tangan';
            }
            $shipment->save();
            foreach ($shipment->lines as $row) {
                $line = $row->orderLine;
                $qty = $row->quantity;
                $line->reservation->decrement('quantity', $qty);
                Item::whereKey($line->item_id)->decrement('reserved', $qty);
                Ledger::move($this->actor, $line->item, -$qty, 'Pengeluaran penjualan', $shipment->number, $token.'-'.$line->id);
                $shipment->lines()->create(['order_line_id' => $line->id, 'quantity' => $qty]);
                $line->increment('delivered', $qty);
            }
            $order->completeWhenFulfilled();
            $this->audit('order', $order->id, $pickup ? 'Barang diserahkan' : 'Barang dikirim',
                ['shipment_id' => $shipment->id, 'quantity' => $shipment->lines->sum('quantity'), 'recipient' => $data['recipient']]);
            if (! $pickup) {
                NotificationHub::notifyRoles(
                    ['sales'],
                    'shipment_dispatched',
                    'Surat jalan dikirim ke pelanggan',
                    $shipment->number.' untuk '.$order->number.' telah dikirim Gudang dan menunggu konfirmasi penerimaan.',
                    route('orders.show', $order).'#retur-pelanggan',
                    'order',
                    $order->id,
                    $this->actor
                );
            }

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
            $item->update(['stock_verified_at' => now()]);
            $this->audit('item', $item->id, 'Opname divalidasi', ['baseline' => $baseline, 'counted' => $counted, 'reason' => $reason]);

            return $item->id;
        });
    }
}
