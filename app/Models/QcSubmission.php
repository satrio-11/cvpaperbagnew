<?php

namespace App\Models;

class QcSubmission extends Record
{
    public function stage()
    {
        return $this->belongsTo(Stage::class);
    }

    public function submitter()
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function inspections()
    {
        return $this->hasMany(QcInspection::class);
    }

    public function reworks()
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function availableForRework(): int
    {
        return max(0, $this->failed - $this->scrapped - $this->scrap_proposed - $this->reworks->sum('quantity'));
    }
}
