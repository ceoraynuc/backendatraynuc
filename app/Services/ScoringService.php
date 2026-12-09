<?php

namespace App\Services;

use App\Models\Attempt;
use App\Models\AttemptAnswer;
use App\Models\EventRegistration;

/**
 * Scores attempts using the entry test's marking scheme (marks per correct,
 * negative marking, per-section overrides) and computes percentiles among
 * other submitted attempts of the same mock / event.
 */
class ScoringService
{
    public function score(Attempt $attempt): Attempt
    {
        $attempt->loadMissing(['answers.question', 'answers.section.entryTest', 'entryTest']);
        $test = $attempt->entryTest;

        $correct = $wrong = $skipped = 0;
        $score = $max = 0.0;
        $bySection = [];

        foreach ($attempt->answers as $answer) {
            /** @var AttemptAnswer $answer */
            $plus = $answer->section?->marksPerCorrect() ?? ($test ? (float) $test->marks_per_correct : 1.0);
            $minus = $answer->section?->negativeMarking() ?? ($test ? (float) $test->negative_marking : 0.0);
            if (! $attempt->isExam()) {
                $minus = 0.0; // practice never penalises
            }
            $max += $plus;
            $key = $answer->section?->name ?? 'All';
            $bySection[$key] ??= ['correct' => 0, 'wrong' => 0, 'skipped' => 0, 'score' => 0.0, 'max' => 0.0];
            $bySection[$key]['max'] += $plus;

            if ($answer->selected_option === null) {
                $skipped++;
                $bySection[$key]['skipped']++;

                continue;
            }
            if ($answer->is_correct) {
                $correct++;
                $score += $plus;
                $bySection[$key]['correct']++;
                $bySection[$key]['score'] += $plus;
            } else {
                $wrong++;
                $score -= $minus;
                $bySection[$key]['wrong']++;
                $bySection[$key]['score'] -= $minus;
            }
        }

        $attempt->fill([
            'correct_count' => $correct,
            'wrong_count' => $wrong,
            'skipped_count' => $skipped,
            'total_questions' => $attempt->answers->count(),
            'score' => round($score, 2),
            'max_score' => round($max, 2),
            'meta' => array_merge($attempt->meta ?? [], ['sections' => $bySection]),
        ]);

        return $attempt;
    }

    /**
     * Percentile = share of other submitted attempts on the same mock/event
     * that scored strictly lower, plus half of ties (standard mid-rank).
     */
    public function percentile(Attempt $attempt): ?float
    {
        if (! $attempt->mock_id && ! $attempt->event_id) {
            return null;
        }
        $peers = Attempt::query()
            ->where('status', 'submitted')
            ->where('id', '!=', $attempt->id)
            ->when($attempt->event_id, fn ($q) => $q->where('event_id', $attempt->event_id),
                fn ($q) => $q->where('mock_id', $attempt->mock_id)->whereNull('event_id'))
            ->pluck('score');

        if ($peers->isEmpty()) {
            return 100.0;
        }
        $below = $peers->filter(fn ($s) => (float) $s < (float) $attempt->score)->count();
        $ties = $peers->filter(fn ($s) => (float) $s === (float) $attempt->score)->count();

        return round(100 * ($below + 0.5 * $ties + 0.5) / ($peers->count() + 1), 2);
    }

    public function rankAmongPeers(Attempt $attempt): ?int
    {
        if (! $attempt->mock_id && ! $attempt->event_id) {
            return null;
        }

        return Attempt::query()->where('status', 'submitted')
            ->when($attempt->event_id, fn ($q) => $q->where('event_id', $attempt->event_id),
                fn ($q) => $q->where('mock_id', $attempt->mock_id)->whereNull('event_id'))
            ->where('score', '>', $attempt->score)
            ->count() + 1;
    }

    /** Recompute ranks for an event leaderboard: higher score first, then faster time. */
    public function rankEvent(int $eventId): void
    {
        $regs = EventRegistration::query()->where('event_id', $eventId)->whereNotNull('score')
            ->orderByDesc('score')->orderBy('duration_seconds')->get();
        $rank = 0;
        $prev = null;
        foreach ($regs as $i => $reg) {
            $key = $reg->score.'|'.$reg->duration_seconds;
            if ($key !== $prev) {
                $rank = $i + 1;
                $prev = $key;
            }
            $reg->update(['rank' => $rank]);
        }
    }
}
