<?php

namespace App\Services;

use App\Models\AiUsageLog;
use App\Models\Attempt;
use App\Models\AttemptAnswer;
use App\Models\User;

/**
 * Daily usage limits per plan. Limit keys stored in plans.limits:
 *  - daily_practice_questions  int|null (null = unlimited)
 *  - daily_adaptive_tests      int|null
 *  - daily_ai_requests         int|null
 *  - mocks                     "free_only" | "all"
 *  - library                   "free_only" | "all"
 *  - events                    "free_only" | "all"
 */
class PlanLimitService
{
    public const COUNTED = ['daily_practice_questions', 'daily_adaptive_tests', 'daily_ai_requests'];

    public function limit(User $user, string $key): mixed
    {
        $plan = $user->currentPlan();

        // No plan configured at all: be permissive rather than lock everyone out.
        return $plan?->limit($key);
    }

    public function used(User $user, string $key): int
    {
        $since = now()->startOfDay();

        return match ($key) {
            'daily_practice_questions' => AttemptAnswer::query()
                ->whereHas('attempt', fn ($q) => $q->where('user_id', $user->id)->whereIn('mode', ['practice', 'adaptive']))
                ->whereNotNull('answered_at')
                ->where('answered_at', '>=', $since)
                ->count(),
            'daily_adaptive_tests' => Attempt::query()->where('user_id', $user->id)
                ->where('mode', 'adaptive')->where('created_at', '>=', $since)->count(),
            'daily_ai_requests' => AiUsageLog::query()->where('user_id', $user->id)
                ->where('status', 'ok')->where('created_at', '>=', $since)->count(),
            default => 0,
        };
    }

    /** @return array{allowed: bool, limit: int|null, used: int, remaining: int|null} */
    public function check(User $user, string $key): array
    {
        $limit = $this->limit($user, $key);
        $used = $this->used($user, $key);
        if ($limit === null) {
            return ['allowed' => true, 'limit' => null, 'used' => $used, 'remaining' => null];
        }

        return [
            'allowed' => $used < (int) $limit,
            'limit' => (int) $limit,
            'used' => $used,
            'remaining' => max(0, (int) $limit - $used),
        ];
    }

    public function canAccessAll(User $user, string $area): bool
    {
        return $this->limit($user, $area) === 'all';
    }

    public function summary(User $user): array
    {
        $out = [];
        foreach (self::COUNTED as $key) {
            $out[$key] = $this->check($user, $key);
        }
        foreach (['mocks', 'library', 'events'] as $area) {
            $out[$area] = $this->limit($user, $area) ?? 'free_only';
        }

        return $out;
    }
}
