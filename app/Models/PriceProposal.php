<?php

namespace App\Models;

class PriceProposal extends Record
{
    protected function casts(): array
    {
        return ['decided_at' => 'datetime', 'item_id' => 'integer'];
    }

    public function item()
    {
        return $this->belongsTo(Item::class);
    }

    public function author()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function followUp()
    {
        return $this->hasOne(self::class, 'source_proposal_id');
    }
}
