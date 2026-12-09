<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Attempt extends Model
{
    use HasFactory;

    public const MODES = ['practice', 'adaptive', 'mock', 'event'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'expires_at' => 'datetime',
            'submitted_at' => 'datetime',
            'meta' => 'array',
            'score' => 'float',
            'max_score' => 'float',
            'percentile' => 'float',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function answers(): HasMany
    {
        return $this->hasMany(AttemptAnswer::class)->orderBy('position');
    }

    public function entryTest(): BelongsTo
    {
        return $this->belongsTo(EntryTest::class);
    }

    public function mock(): BelongsTo
    {
        return $this->belongsTo(Mock::class);
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function isSubmitted(): bool
    {
        return $this->status === 'submitted';
    }

    /** Timed exams (mocks, events) hide answers and explanations until submission. */
    public function isExam(): bool
    {
        return in_array($this->mode, ['mock', 'event'], true);
    }

    public function isLiveExam(): bool
    {
        return $this->isExam() && ! $this->isSubmitted();
    }

    public function hasExpired(): bool
    {
        // 30 s grace for network latency on the final submit
        return $this->expires_at !== null && now()->gt($this->expires_at->copy()->addSeconds(30));
    }
}
