<?php

namespace App\Models;

class Order extends Record
{
    protected function casts(): array
    {
        return ['specification' => 'array', 'due_date' => 'date', 'confirmed_at' => 'datetime', 'waiting_stock' => 'boolean'];
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function lines()
    {
        return $this->hasMany(OrderLine::class)->where('active', true);
    }

    public function allLines()
    {
        return $this->hasMany(OrderLine::class);
    }

    public function revisions()
    {
        return $this->hasMany(OrderRevision::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    public function agreements()
    {
        return $this->hasMany(Agreement::class);
    }

    public function shipments()
    {
        return $this->hasMany(Shipment::class);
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

        return $this->status === 'draft' && $this->type === 'custom' && $this->paid >= ceil($this->total * $this->deposit_percent / 100)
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

    public function getAvailableToShipAttribute(): int
    {
        return (int) $this->lines->sum(fn ($line) => min($line->quantity - $line->delivered, $line->reservation?->quantity ?? 0));
    }

    public function getConfirmationAmountAttribute(): int
    {
        return $this->type === 'ready' ? (int) $this->total : (int) ceil($this->total * $this->deposit_percent / 100);
    }

    public function getLabelAttribute(): string
    {
        if ($this->status === 'cancelled') {
            return 'Dibatalkan';
        }
        if ($this->status === 'completed') {
            return 'Selesai';
        }
        if ($this->status === 'revision') {
            return 'Revisi ditinjau';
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
        if ($this->ready) {
            return $this->outstanding === 0 ? 'Siap diserahkan' : 'Menunggu pelunasan';
        }

        return $this->type === 'custom' ? 'Dalam produksi' : 'Menunggu stok';
    }
}
