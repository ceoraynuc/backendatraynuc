<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TestSection extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'marks_per_correct' => 'float',
            'negative_marking' => 'float',
        ];
    }

    public function entryTest(): BelongsTo
    {
        return $this->belongsTo(EntryTest::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function marksPerCorrect(): float
    {
        return (float) ($this->marks_per_correct ?? $this->entryTest->marks_per_correct);
    }

    public function negativeMarking(): float
    {
        return (float) ($this->negative_marking ?? $this->entryTest->negative_marking);
    }
}
