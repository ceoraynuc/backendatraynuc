<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Event extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'registration_opens_at' => 'datetime',
            'registration_closes_at' => 'datetime',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'is_pro_only' => 'boolean',
            'is_published' => 'boolean',
        ];
    }

    public function entryTest(): BelongsTo
    {
        return $this->belongsTo(EntryTest::class);
    }

    public function mock(): BelongsTo
    {
        return $this->belongsTo(Mock::class);
    }

    public function registrations(): HasMany
    {
        return $this->hasMany(EventRegistration::class);
    }

    public function status(): string
    {
        $now = now();
        if ($now->lt($this->starts_at)) {
            return 'upcoming';
        }
        if ($now->gt($this->ends_at)) {
            return 'finished';
        }

        return 'live';
    }

    public function isLive(): bool
    {
        return $this->status() === 'live';
    }

    public function registrationOpen(): bool
    {
        $now = now();
        $opens = $this->registration_opens_at ?? $this->created_at;
        $closes = $this->registration_closes_at ?? $this->ends_at;

        return $now->between($opens, $closes);
    }
}
