<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AggregateFormula extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'components' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function entryTest(): BelongsTo
    {
        return $this->belongsTo(EntryTest::class);
    }
}
