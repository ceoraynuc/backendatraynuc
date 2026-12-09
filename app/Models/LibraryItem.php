<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LibraryItem extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_sample' => 'boolean',
            'is_published' => 'boolean',
        ];
    }

    public const TYPES = ['note' => 'Notes', 'slide' => 'Slides', 'lecture' => 'Lecture', 'formula_sheet' => 'Formula sheet', 'past_paper' => 'Past paper'];

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class);
    }

    public function entryTest(): BelongsTo
    {
        return $this->belongsTo(EntryTest::class);
    }

    public function isPro(): bool
    {
        return $this->access === 'pro';
    }
}
