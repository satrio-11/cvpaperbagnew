<?php

namespace App\Models;

class PriceProposal extends Record
{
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
}
