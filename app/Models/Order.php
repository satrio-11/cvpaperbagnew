<?php

namespace App\Models;

use App\Support\OrderPricing;
use App\Support\ShippingTerms;

class Order extends Record
{
    protected $table = 'pesanan';

    protected function casts(): array
    {
        return ['specification' => 'array', 'due_date' => 'date', 'confirmed_at' => 'datetime', 'waiting_stock' => 'boolean',
            'ongkos_kirim' => 'integer', 'ketentuan_pengiriman' => 'array'];
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function lines()
    {
        return $this->hasMany(OrderLine::class, 'order_id')->where('active', true);
    }

    public function allLines()
    {
        return $this->hasMany(OrderLine::class, 'order_id');
    }

    public function revisions()
    {
        return $this->hasMany(OrderRevision::class, 'order_id');
    }

    public function pickupAuthorization(): ?AuditEvent
    {
        return AuditEvent::query()
            ->where('subject_type', 'order')->where('subject_id', $this->id)
            ->where('action', 'Otorisasi pengambilan diterbitkan')
            ->where('data->version', (int) $this->version)
            ->where('data->shipping_revision', $this->pickupShippingRevision())
            ->latest('id')->first();
    }

    public function pickupShippingRevision(): int
    {
        return (int) $this->revisions()->where('proposal->jenis', 'pengiriman')->max('id');
    }

    /**
     * Initial customer design references (distinct from agreed final design).
     *
     * @return array{files: array<int, array<string, mixed>>, notes: ?string}
     */
    public function designReferences(): array
    {
        $event = AuditEvent::query()
            ->where('subject_type', 'order')
            ->where('subject_id', $this->id)
            ->where('action', 'Referensi desain awal dicatat')
            ->latest('id')
            ->first();

        $data = is_array($event?->data) ? $event->data : [];
        $files = array_values(array_filter($data['files'] ?? [], fn ($file) => is_array($file) && ! empty($file['path'])));
        $notes = isset($data['notes']) && trim((string) $data['notes']) !== '' ? (string) $data['notes'] : null;

        return ['files' => $files, 'notes' => $notes];
    }

    public function canIssuePickupAuthorization(): bool
    {
        return $this->delivery_method === 'pickup' && $this->status === 'confirmed'
            && $this->outstanding === 0 && $this->available_to_ship > 0;
    }

    public function payments()
    {
        return $this->hasMany(Payment::class, 'order_id');
    }

    public function agreements()
    {
        return $this->hasMany(Agreement::class, 'order_id');
    }

    public function shipments()
    {
        return $this->hasMany(Shipment::class, 'order_id');
    }

    public function referenceProduct()
    {
        return $this->belongsTo(Item::class, 'produk_acuan_id');
    }

    public function pendingReceipts()
    {
        return $this->shipments()->whereNotNull('waktu_kirim')->whereNull('waktu_diterima');
    }

    public function completeWhenFulfilled(): bool
    {
        if ($this->status !== 'confirmed'
            || $this->lines()->whereColumn('delivered', '<', 'quantity')->exists()
            || $this->pendingReceipts()->exists()
            || $this->load('payments')->outstanding > 0) {
            return false;
        }

        return $this->update(['status' => 'completed']);
    }

    public function getDeliveryLabelAttribute(): string
    {
        return ShippingTerms::METHODS[$this->delivery_method] ?? $this->delivery_method;
    }

    public function confirmedProductionSlot(): ?ScheduleSlot
    {
        if ($this->type !== 'custom') {
            return null;
        }

        return ScheduleSlot::query()
            ->where('status', 'confirmed')
            ->where(function ($q) {
                $q->where(fn ($sub) => $sub->where('order_id', $this->id)->where('order_version', $this->version))
                    ->orWhereIn('production_request_id', ProductionRequest::query()
                        ->whereIn('order_line_id', $this->lines()->select('id'))
                        ->select('id'));
            })
            ->latest('id')
            ->first();
    }

    public function effectiveDueDate(): ?\Illuminate\Support\Carbon
    {
        if ($this->type === 'custom') {
            return $this->confirmedProductionSlot()?->end_date ?? $this->due_date;
        }

        return $this->due_date;
    }

    public function getDateLabelAttribute(): string
    {
        if ($this->type === 'custom') {
            return $this->confirmedProductionSlot() ? 'Jadwal selesai pasti' : 'Estimasi selesai';
        }

        return match ($this->delivery_method) {
            'delivery' => 'Rencana pengiriman',
            'pickup' => 'Rencana pengambilan',
            default => 'Rencana penyerahan',
        };
    }

    /**
     * Estimate availability from production schedule/SPK for Ready Stock waiting restock.
     *
     * @return array{date: \Illuminate\Support\Carbon, source: string, label: string}|null
     */
    public function restockEstimate(): ?array
    {
        if ($this->type !== 'ready') {
            return null;
        }
        $itemIds = $this->lines->pluck('item_id')->filter()->values();
        if ($itemIds->isEmpty()) {
            return null;
        }
        $reqIds = ProductionRequest::query()
            ->where('type', 'restock')
            ->whereIn('item_id', $itemIds)
            ->pluck('id');
        if ($reqIds->isEmpty()) {
            return null;
        }

        $slotEnd = ScheduleSlot::query()
            ->whereIn('production_request_id', $reqIds)
            ->where('status', 'confirmed')
            ->whereDoesntHave('workOrder', fn ($q) => $q->where('status', 'closed'))
            ->max('end_date');
        if ($slotEnd) {
            return [
                'date' => \Illuminate\Support\Carbon::parse($slotEnd),
                'source' => 'schedule',
                'label' => 'Estimasi jadwal produksi',
            ];
        }

        $workDue = WorkOrder::query()
            ->whereIn('production_request_id', $reqIds)
            ->where('status', '!=', 'closed')
            ->max('due_date');
        if ($workDue) {
            return [
                'date' => \Illuminate\Support\Carbon::parse($workDue),
                'source' => 'spk',
                'label' => 'Estimasi SPK restock',
            ];
        }

        return null;
    }

    public function getShippingPaymentLabelAttribute(): ?string
    {
        return match ($this->ketentuan_pengiriman['pembayaran'] ?? null) {
            'langsung_ekspedisi' => 'Pelanggan membayar langsung ke ekspedisi',
            'gratis' => 'Gratis ongkir',
            'bersama_pelunasan' => 'Ongkir dibayar bersama pelunasan',
            default => null,
        };
    }

    public function getSubtotalProdukAttribute(): int
    {
        return (int) $this->total - (int) $this->ongkos_kirim;
    }

    public function getPaidAttribute(): int
    {
        return (int) $this->payments->where('status', 'verified')->sum(fn ($p) => $p->kind === 'refund' ? -$p->amount : $p->amount);
    }

    public function getOutstandingAttribute(): int
    {
        return max(0, $this->total - $this->paid);
    }

    public function getOverpaidAttribute(): int
    {
        return max(0, $this->paid - $this->total);
    }

    public function getPaymentLabelAttribute(): string
    {
        if ($this->status === 'cancelled') {
            return $this->paid > 0 ? 'Dana tersisa' : 'Saldo pembayaran nol';
        }
        if ($this->outstanding === 0) {
            return 'Lunas';
        }
        if ($this->paid <= 0) {
            return 'Belum dibayar';
        }

        return $this->status === 'draft' && $this->type === 'custom' && $this->paid >= $this->confirmation_amount
            ? 'DP diterima' : 'Dibayar sebagian';
    }

    public function getCurrentAgreementAttribute()
    {
        return $this->agreements->firstWhere('version', $this->version);
    }

    public function getReadyAttribute(): bool
    {
        return $this->lines->every(fn ($l) => ($l->reservation?->quantity ?? 0) >= $l->quantity - $l->delivered);
    }

    public function getCanConfirmAttribute(): bool
    {
        return $this->status === 'draft' && $this->label === 'Siap disahkan';
    }

    /**
     * Draf selalu dapat direvisi. Setelah disahkan, revisi ditutup begitu pesanan lunas,
     * SPK terbit, atau barangnya mulai keluar.
     */
    public function getCanReviseAttribute(): bool
    {
        return $this->status === 'draft'
            || ($this->status === 'confirmed' && $this->outstanding > 0 && ! $this->has_work_order && $this->shipments->isEmpty());
    }

    public function getHasWorkOrderAttribute(): bool
    {
        return $this->lines->contains(fn ($line) => (bool) $line->productionRequest?->workOrders->isNotEmpty());
    }

    public function getAvailableToShipAttribute(): int
    {
        return (int) $this->lines->sum(fn ($line) => min($line->quantity - $line->delivered, $line->reservation?->quantity ?? 0));
    }

    public function getConfirmationAmountAttribute(): int
    {
        return $this->type === 'ready' ? (int) $this->total : OrderPricing::percentageRoundedUp($this->total, $this->deposit_percent);
    }

    public function getLabelAttribute(): string
    {
        if ($this->status === 'cancelled') {
            return 'Dibatalkan';
        }
        if ($this->status === 'completed') {
            return 'Selesai';
        }
        if ($this->status === 'draft') {
            if ($this->type === 'custom' && ! $this->current_agreement) {
                return 'Menunggu kesepakatan';
            }
            if ($this->type === 'ready' && $this->lines->contains(fn ($l) => $l->item->available < $l->quantity)) {
                return 'Menunggu stok';
            }
            if ($this->paid >= $this->confirmation_amount) {
                return 'Siap disahkan';
            }

            return $this->payments->contains(fn ($payment) => $payment->status === 'pending' && $payment->kind === 'receipt')
                ? 'Menunggu konfirmasi pembayaran' : 'Menunggu pembayaran';
        }
        if ($this->shipments->contains(fn ($shipment) => $shipment->awaiting_receipt)) {
            return $this->delivery_method === 'pickup' ? 'Menunggu bukti pengambilan' : 'Dikirim';
        }
        if ($this->outstanding > 0 && $this->lines->every(fn ($line) => $line->delivered >= $line->quantity)) {
            return 'Menunggu pelunasan';
        }
        if ($this->delivery_method !== 'pickup' && $this->shipments->contains(fn ($shipment) => $shipment->waktu_diterima !== null) && $this->available_to_ship === 0) {
            return 'Diterima sebagian';
        }
        if ($this->ready) {
            return $this->outstanding === 0 ? 'Siap diserahkan' : 'Menunggu pelunasan';
        }

        return $this->type === 'custom' ? 'Dalam produksi' : 'Menunggu stok';
    }
}
