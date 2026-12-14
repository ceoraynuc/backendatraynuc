<?php

namespace App\Services;

use App\Models\PlannerBlock;
use App\Models\PlannerBlockStatus;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Day planner: recurrence expansion and stats. All dates are the student's local "Y-m-d" dates
 * sent by the client; weekdays are 0..6 with 0 = Sunday (JavaScript Date.getDay()).
 */
class PlannerService
{
    /** Does this block happen on the given date (before per-day statuses)? */
    public function occursOn(PlannerBlock $block, string $date): bool
    {
        $start = self::day($block->start_date);
        if ($date < $start) {
            return false;
        }
        if ($block->repeat === 'none') {
            return $date === $start;
        }
        if ($block->repeat_until && $date > self::day($block->repeat_until)) {
            return false;
        }
        if (in_array($date, $block->skip_dates ?? [], true)) {
            return false;
        }
        $dow = CarbonImmutable::createFromFormat('!Y-m-d', $date)->dayOfWeek;

        return match ($block->repeat) {
            'daily' => true,
            'weekdays' => $dow >= 1 && $dow <= 5,
            'custom' => in_array($dow, array_map('intval', $block->repeat_days ?? []), true),
            default => false,
        };
    }

    /**
     * Every occurrence of the user's blocks between $from and $to (inclusive), sorted by date then start time.
     *
     * @return Collection<int, array>
     */
    public function occurrences(User $user, string $from, string $to): Collection
    {
        $blocks = PlannerBlock::query()
            ->where('user_id', $user->id)
            ->where('start_date', '<=', $to)
            ->where(fn ($q) => $q
                ->where(fn ($q) => $q->where('repeat', 'none')->where('start_date', '>=', $from))
                ->orWhere(fn ($q) => $q->where('repeat', '!=', 'none')
                    ->where(fn ($q) => $q->whereNull('repeat_until')->orWhere('repeat_until', '>=', $from))))
            ->with(['subject:id,name', 'topic:id,name'])
            ->get();

        $statuses = PlannerBlockStatus::query()
            ->whereIn('block_id', $blocks->pluck('id'))
            ->whereBetween('date', [$from, $to])
            ->get()
            ->mapWithKeys(fn ($s) => [$s->block_id.'|'.self::day($s->date) => $s->status]);

        $out = [];
        foreach ($this->dates($from, $to) as $date) {
            foreach ($blocks as $block) {
                if ($this->occursOn($block, $date)) {
                    $out[] = $this->block($block) + [
                        'date' => $date,
                        'status' => $statuses[$block->id.'|'.$date] ?? 'planned',
                        'minutes' => $block->minutes(),
                    ];
                }
            }
        }

        return collect($out)->sortBy([['date', 'asc'], ['start_time', 'asc'], ['end_time', 'asc'], ['id', 'asc']])->values();
    }

    /** Planned vs done minutes per day. Breaks are not study time, so they are left out of the minutes. */
    public function stats(User $user, string $from, string $to): array
    {
        $days = [];
        foreach ($this->dates($from, $to) as $date) {
            $days[$date] = ['date' => $date, 'planned_minutes' => 0, 'done_minutes' => 0, 'blocks' => 0, 'done_blocks' => 0];
        }
        foreach ($this->occurrences($user, $from, $to) as $o) {
            $d = &$days[$o['date']];
            $done = $o['status'] === 'done';
            $d['blocks']++;
            $d['done_blocks'] += $done ? 1 : 0;
            if ($o['type'] !== 'break') {
                $d['planned_minutes'] += $o['minutes'];
                $d['done_minutes'] += $done ? $o['minutes'] : 0;
            }
            unset($d);
        }
        $days = array_values($days);

        return [
            'planned_minutes' => array_sum(array_column($days, 'planned_minutes')),
            'done_minutes' => array_sum(array_column($days, 'done_minutes')),
            'blocks' => array_sum(array_column($days, 'blocks')),
            'done_blocks' => array_sum(array_column($days, 'done_blocks')),
            'days' => $days,
        ];
    }

    /** Copy the one-off blocks of one day to another. Statuses are not copied. */
    public function copyDay(User $user, string $fromDate, string $toDate): int
    {
        $blocks = PlannerBlock::query()->where('user_id', $user->id)
            ->where('repeat', 'none')->where('start_date', $fromDate)->get();
        foreach ($blocks as $block) {
            $copy = $block->replicate(['created_at', 'updated_at']);
            $copy->start_date = $toDate;
            $copy->repeat_until = null;
            $copy->skip_dates = [];
            $copy->save();
        }

        return $blocks->count();
    }

    public function block(PlannerBlock $b): array
    {
        return [
            'id' => $b->id,
            'title' => $b->title,
            'type' => $b->type,
            'start_date' => self::day($b->start_date),
            'start_time' => $b->start_time,
            'end_time' => $b->end_time,
            'subject' => $b->subject ? ['id' => $b->subject->id, 'name' => $b->subject->name] : null,
            'topic' => $b->topic ? ['id' => $b->topic->id, 'name' => $b->topic->name] : null,
            'description' => $b->description,
            'color' => $b->color,
            'repeat' => $b->repeat,
            'repeat_days' => $b->repeat === 'custom' ? array_values(array_map('intval', $b->repeat_days ?? [])) : [],
            'repeat_until' => $b->repeat_until ? self::day($b->repeat_until) : null,
            'reminder_minutes' => $b->reminder_minutes,
            'created_at' => $b->created_at?->toIso8601String(),
        ];
    }

    /** @return list<string> */
    public function dates(string $from, string $to): array
    {
        $out = [];
        $d = CarbonImmutable::createFromFormat('!Y-m-d', $from);
        $end = CarbonImmutable::createFromFormat('!Y-m-d', $to);
        while ($d <= $end) {
            $out[] = $d->toDateString();
            $d = $d->addDay();
        }

        return $out;
    }

    /** Normalise a stored date (some drivers return "Y-m-d 00:00:00") to "Y-m-d". */
    public static function day(string $value): string
    {
        return substr($value, 0, 10);
    }
}
