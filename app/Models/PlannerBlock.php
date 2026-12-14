<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A block in a student's day planner. Dates are stored as plain "Y-m-d" strings (the student's
 * local date) and times as "HH:MM", so they compare correctly as strings on every database.
 */
class PlannerBlock extends Model
{
    public const TYPES = ['study', 'practice', 'test', 'revision', 'break', 'class', 'prayer', 'other'];

    public const REPEATS = ['none', 'daily', 'weekdays', 'custom'];

    public const COLORS = ['blue', 'green', 'orange', 'pink', 'purple', 'teal', 'yellow', 'gray'];

    public const STATUSES = ['planned', 'done', 'skipped'];

    protected $guarded = ['id'];

    protected $attributes = ['repeat' => 'none'];

    protected function casts(): array
    {
        return [
            'repeat_days' => 'array',
            'skip_dates' => 'array',
            'reminder_minutes' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class);
    }

    public function statuses(): HasMany
    {
        return $this->hasMany(PlannerBlockStatus::class, 'block_id');
    }

    /** Minutes between start_time and end_time. */
    public function minutes(): int
    {
        [$sh, $sm] = array_map('intval', explode(':', $this->start_time));
        [$eh, $em] = array_map('intval', explode(':', $this->end_time));

        return max(0, ($eh * 60 + $em) - ($sh * 60 + $sm));
    }
}
