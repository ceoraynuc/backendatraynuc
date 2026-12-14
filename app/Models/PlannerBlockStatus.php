<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlannerBlockStatus extends Model
{
    protected $guarded = ['id'];

    public function block(): BelongsTo
    {
        return $this->belongsTo(PlannerBlock::class, 'block_id');
    }
}
