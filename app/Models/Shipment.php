<?php

namespace App\Models;

class Shipment extends Record
{
    public const CONFIRMATION_SOURCES = [
        'whatsapp' => 'WhatsApp',
        'telepon' => 'Telepon',
        'resi' => 'Status resi ekspedisi',
        'pengantar' => 'Informasi petugas pengantar',
        'lainnya' => 'Bukti penerimaan lainnya',
    ];

    protected function casts(): array
    {
        return ['waktu_kirim' => 'datetime', 'waktu_diterima' => 'datetime', 'dikonfirmasi_pada' => 'datetime',
            'pickup_handover_at' => 'datetime', 'failed_at' => 'datetime'];
    }

    public function getAwaitingReceiptAttribute(): bool
    {
        return $this->waktu_kirim !== null && $this->waktu_diterima === null && $this->failed_at === null;
    }

    public function getIsFailedAttribute(): bool
    {
        return $this->failed_at !== null;
    }

    public function getLabelAttribute(): string
    {
        return match (true) {
            $this->failed_at !== null => 'Kiriman gagal / kembali ke Gudang',
            $this->waktu_diterima !== null => 'Diterima',
            $this->awaiting_receipt && $this->order?->delivery_method === 'pickup' => 'Menunggu bukti pengambilan',
            $this->awaiting_receipt => 'Dikirim',
            $this->order?->delivery_method === 'pickup' => 'Diserahkan',
            default => 'Pengiriman tercatat',
        };
    }

    public function pickupConfirmer()
    {
        return $this->belongsTo(User::class, 'pickup_confirmed_by');
    }

    public function failedByUser()
    {
        return $this->belongsTo(User::class, 'failed_by');
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function lines()
    {
        return $this->hasMany(ShipmentLine::class);
    }
}
