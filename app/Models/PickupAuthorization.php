<?php

namespace App\Models;

class PickupAuthorization extends Record
{
    protected function casts(): array
    {
        return ['lines' => 'array', 'order_version' => 'integer', 'voided_at' => 'datetime'];
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function shipments()
    {
        return $this->hasMany(Shipment::class);
    }

    public function available(): bool
    {
        return $this->voided_at === null
            && $this->order_version === (int) $this->order->version
            && $this->order->can_authorize_pickup;
    }
}
