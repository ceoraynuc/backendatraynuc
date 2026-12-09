<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Question extends Model
{
    use HasFactory;

    public const DIFFICULTIES = ['easy' => 'Easy', 'medium' => 'Medium', 'hard' => 'Hard'];

    public const KEYS = ['A', 'B', 'C', 'D', 'E'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'options' => 'array',
            'tags' => 'array',
            'has_latex' => 'boolean',
            'is_sample' => 'boolean',
        ];
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class);
    }

    public function entryTests(): BelongsToMany
    {
        return $this->belongsToMany(EntryTest::class);
    }

    public function errorReports(): HasMany
    {
        return $this->hasMany(ErrorReport::class);
    }

    public function scopePublished(Builder $q): Builder
    {
        return $q->where('status', 'published');
    }

    public function isCorrect(?string $option): bool
    {
        return $option !== null && strtoupper($option) === strtoupper($this->correct_option);
    }

    public function optionKeys(): array
    {
        return array_column($this->options ?? [], 'key');
    }

    public function optionText(?string $key): ?string
    {
        foreach ($this->options ?? [] as $o) {
            if ($o['key'] === $key) {
                return $o['text'];
            }
        }

        return null;
    }

    public function difficultyWeight(): float
    {
        return match ($this->difficulty) {
            'easy' => 1.0,
            'hard' => 2.0,
            default => 1.5,
        };
    }
}
