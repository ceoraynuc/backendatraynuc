<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Habit extends Model
{
    public const FREQUENCIES = ['daily', 'days', 'weekly'];

    public const STATUSES = ['active', 'paused', 'archived'];

    protected $guarded = ['id'];

    protected $attributes = ['frequency' => 'daily', 'target_count' => 1, 'status' => 'active'];

    protected function casts(): array
    {
        return [
            'days' => 'array',
            'times_per_week' => 'integer',
            'target_count' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function checkins(): HasMany
    {
        return $this->hasMany(HabitCheckin::class);
    }
}
