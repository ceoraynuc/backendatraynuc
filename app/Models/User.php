<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements FilamentUser, MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    public const ROLES = ['admin' => 'Admin', 'editor' => 'Content editor', 'student' => 'Student'];

    protected $fillable = ['name', 'email', 'password', 'phone', 'city', 'class_level', 'target_universities', 'avatar_path', 'test_date', 'prep'];

    protected $hidden = ['password', 'remember_token', 'google_id'];

    protected $attributes = ['role' => 'student', 'current_streak' => 0, 'longest_streak' => 0, 'is_banned' => false];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'target_universities' => 'array',
            'prep' => 'array',
            'last_active_on' => 'date',
            'test_date' => 'date',
            'onboarded_at' => 'datetime',
            'is_banned' => 'boolean',
        ];
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isEditor(): bool
    {
        return $this->role === 'editor';
    }

    public function isStaff(): bool
    {
        return in_array($this->role, ['admin', 'editor'], true);
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->isStaff() && ! $this->is_banned;
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(Attempt::class);
    }

    public function topicStats(): HasMany
    {
        return $this->hasMany(UserTopicStat::class);
    }

    public function bookmarks(): HasMany
    {
        return $this->hasMany(Bookmark::class);
    }

    public function plannerBlocks(): HasMany
    {
        return $this->hasMany(PlannerBlock::class);
    }

    public function habits(): HasMany
    {
        return $this->hasMany(Habit::class);
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function aiUsage(): HasMany
    {
        return $this->hasMany(AiUsageLog::class);
    }

    public function activeSubscription(): ?Subscription
    {
        return $this->subscriptions()
            ->with('plan')
            ->where('status', 'active')
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->latest('ends_at')
            ->first();
    }

    /** The plan currently in force: an active paid subscription or the default free plan. */
    public function currentPlan(): ?Plan
    {
        return $this->activeSubscription()?->plan ?? Plan::free();
    }

    public function isPro(): bool
    {
        $plan = $this->currentPlan();

        return $plan !== null && ! $plan->is_default;
    }

    /** Update the daily streak when the student does any learning activity. */
    public function touchStreak(): void
    {
        $today = now()->startOfDay();
        $last = $this->last_active_on;
        if ($last && $last->equalTo($today)) {
            return;
        }
        $this->current_streak = ($last && $last->equalTo($today->copy()->subDay())) ? $this->current_streak + 1 : 1;
        $this->longest_streak = max($this->longest_streak, $this->current_streak);
        $this->last_active_on = $today;
        $this->save();
    }
}
