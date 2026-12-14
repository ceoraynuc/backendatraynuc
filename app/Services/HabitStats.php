<?php

namespace App\Services;

use App\Models\Habit;
use Carbon\CarbonImmutable;

/**
 * Habit streaks and stats, computed from the check-ins relative to the client's "today".
 *
 * A day counts when its check-in count >= target_count.
 *  - daily:  consecutive counting days ending today; an unfinished today does not break the streak.
 *  - days:   the same over the scheduled weekdays only (0..6, 0 = Sunday); other days are skipped.
 *  - weekly: consecutive Mon–Sun weeks with >= times_per_week counting days; the current week
 *            counts only once it has met the target.
 */
class HabitStats
{
    public const RECENT_DAYS = 120;

    public function present(Habit $habit, string $today): array
    {
        $habit->loadMissing('checkins');
        $counts = [];
        foreach ($habit->checkins as $c) {
            $counts[PlannerService::day($c->date)] = (int) $c->count;
        }

        $since = self::date($today)->subDays(self::RECENT_DAYS - 1)->toDateString();
        $recent = collect($counts)
            ->filter(fn ($count, $date) => $count > 0 && $date >= $since && $date <= $today)
            ->sortKeys()
            ->map(fn ($count, $date) => ['date' => $date, 'count' => $count])
            ->values();

        return [
            'id' => $habit->id,
            'name' => $habit->name,
            'icon' => $habit->icon,
            'color' => $habit->color,
            'frequency' => $habit->frequency,
            'days' => $habit->frequency === 'days' ? array_values(array_map('intval', $habit->days ?? [])) : [],
            'times_per_week' => $habit->frequency === 'weekly' ? $habit->times_per_week : null,
            'target_count' => $habit->target_count,
            'unit' => $habit->unit,
            'time_of_day' => $habit->time_of_day,
            'status' => $habit->status,
            'created_at' => $habit->created_at?->toIso8601String(),
            'stats' => $this->stats($habit, $counts, $today),
            'recent' => $recent,
        ];
    }

    /** @param array<string, int> $counts date => count */
    public function stats(Habit $habit, array $counts, string $today): array
    {
        $target = max(1, (int) $habit->target_count);
        $counting = [];
        foreach ($counts as $date => $count) {
            if ($count >= $target && $date <= $today) {
                $counting[$date] = true;
            }
        }
        ksort($counting);

        $t = self::date($today);
        $monday = $t->startOfWeek(CarbonImmutable::MONDAY);
        $weekDone = 0;
        for ($i = 0; $i < 7; $i++) {
            $weekDone += isset($counting[$monday->addDays($i)->toDateString()]) ? 1 : 0;
        }

        [$current, $best] = match ($habit->frequency) {
            'weekly' => $this->weeklyStreaks($counting, $t, max(1, (int) ($habit->times_per_week ?? 1))),
            'days' => $this->dayStreaks($counting, $t, array_map('intval', $habit->days ?? [])),
            default => $this->dayStreaks($counting, $t, null),
        };

        $todayDone = isset($counting[$today]);
        $active = $habit->status === 'active';
        $due = $active && match ($habit->frequency) {
            'days' => in_array($t->dayOfWeek, array_map('intval', $habit->days ?? []), true),
            'weekly' => $todayDone || $weekDone < max(1, (int) ($habit->times_per_week ?? 1)),
            default => true,
        };

        return [
            'current_streak' => $current,
            'best_streak' => max($best, $current),
            'streak_unit' => $habit->frequency === 'weekly' ? 'week' : 'day',
            'total_days' => count($counting),
            'today_count' => $counts[$today] ?? 0,
            'today_done' => $todayDone,
            'due_today' => $due,
            'week_done' => $weekDone,
        ];
    }

    /**
     * Streaks over days. $days = null means every day is scheduled.
     *
     * @param  array<string, true>  $counting
     * @return array{0: int, 1: int}
     */
    private function dayStreaks(array $counting, CarbonImmutable $today, ?array $days): array
    {
        if ($counting === [] || $days === []) {
            return [0, 0];
        }
        $scheduled = fn (CarbonImmutable $d) => $days === null || in_array($d->dayOfWeek, $days, true);
        $earliest = self::date(array_key_first($counting));

        // Current: walk back from today (or yesterday if today isn't done yet) over scheduled days.
        $current = 0;
        $d = $today;
        if (! isset($counting[$d->toDateString()])) {
            $d = $d->subDay();
        }
        for (; $d >= $earliest; $d = $d->subDay()) {
            if (! $scheduled($d)) {
                continue;
            }
            if (! isset($counting[$d->toDateString()])) {
                break;
            }
            $current++;
        }

        // Best: longest run of counting scheduled days in history.
        $best = $run = 0;
        for ($d = $earliest; $d <= $today; $d = $d->addDay()) {
            if (! $scheduled($d)) {
                continue;
            }
            $run = isset($counting[$d->toDateString()]) ? $run + 1 : 0;
            $best = max($best, $run);
        }

        return [$current, $best];
    }

    /**
     * @param  array<string, true>  $counting
     * @return array{0: int, 1: int}
     */
    private function weeklyStreaks(array $counting, CarbonImmutable $today, int $perWeek): array
    {
        $weeks = []; // monday => counting days
        foreach (array_keys($counting) as $date) {
            $mon = self::date($date)->startOfWeek(CarbonImmutable::MONDAY)->toDateString();
            $weeks[$mon] = ($weeks[$mon] ?? 0) + 1;
        }
        $met = array_filter($weeks, fn ($n) => $n >= $perWeek);
        if ($met === []) {
            return [0, 0];
        }

        $w = $today->startOfWeek(CarbonImmutable::MONDAY);
        if (! isset($met[$w->toDateString()])) {
            $w = $w->subWeek(); // the current week only counts once it has met the target
        }
        $current = 0;
        while (isset($met[$w->toDateString()])) {
            $current++;
            $w = $w->subWeek();
        }

        ksort($met);
        $best = $run = 0;
        $prev = null;
        foreach (array_keys($met) as $mon) {
            $d = self::date($mon);
            $run = ($prev && $prev->addWeek()->equalTo($d)) ? $run + 1 : 1;
            $best = max($best, $run);
            $prev = $d;
        }

        return [$current, $best];
    }

    public static function date(string $ymd): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', substr($ymd, 0, 10));
    }
}
