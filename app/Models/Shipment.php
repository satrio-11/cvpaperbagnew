<?php

namespace App\Models;

class Shipment extends Record
{
    public const CONFIRMATION_SOURCES = [
        'whatsapp' => 'WhatsApp',
        'telepon' => 'Telepon',
        'resi' => 'Status resi ekspedisi',
        'pengantar' => 'Informasi petugas pengantar',
        'tanda_terima' => 'Tanda terima pengambilan',
        'lainnya' => 'Bukti penerimaan lainnya',
    ];

    protected function casts(): array
    {
        return ['waktu_kirim' => 'datetime', 'waktu_diterima' => 'datetime', 'dikonfirmasi_pada' => 'datetime',
            'receipt_evidence_required' => 'boolean'];
    }

    public function getAwaitingReceiptAttribute(): bool
    {
        return $this->waktu_kirim !== null && $this->waktu_diterima === null;
    }

    public function getLabelAttribute(): string
    {
        return match (true) {
            $this->waktu_diterima !== null => 'Diterima',
            $this->awaiting_receipt && $this->pickup_authorization_id !== null => 'Menunggu bukti',
            $this->awaiting_receipt => 'Dikirim',
            $this->order->delivery_method === 'pickup' => 'Diserahkan',
            default => 'Pengiriman tercatat',
        };
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function lines()
    {
        return $this->hasMany(ShipmentLine::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function pickupAuthorization()
    {
        return $this->belongsTo(PickupAuthorization::class);
    }
}
