<?php

namespace App\Services;

use App\Models\AttemptAnswer;
use App\Models\Question;
use App\Models\Topic;
use App\Models\User;
use App\Models\UserTopicStat;
use Illuminate\Support\Collection;

/**
 * Adaptive question selection.
 *
 * Each candidate topic gets a weakness weight:
 *   weakness = (1 - mastery) blended with a prior for topics with few answers,
 *   + a recency boost for topics not practised for a while,
 *   + an exploration bonus for topics never attempted.
 * Topics are sampled proportionally to that weight, then within a topic we pick
 * questions the student has not seen recently, preferring a difficulty close to
 * their current mastery (weak topic -> easier first, strong topic -> harder).
 */
class AdaptiveEngine
{
    /** Beta prior: behaves like 2 answers at 50 % before real data arrives. */
    private const PRIOR_ANSWERS = 2;

    private const PRIOR_ACCURACY = 0.5;

    /** Exponential-moving-average factor for mastery updates. */
    private const EMA_ALPHA = 0.3;

    /** @return Collection<int, float> topic_id => weight */
    public function topicWeights(User $user, Collection $topicIds): Collection
    {
        $stats = UserTopicStat::query()->where('user_id', $user->id)->whereIn('topic_id', $topicIds)->get()->keyBy('topic_id');

        return $topicIds->mapWithKeys(function ($topicId) use ($stats) {
            /** @var UserTopicStat|null $s */
            $s = $stats->get($topicId);
            if (! $s || $s->attempted === 0) {
                return [$topicId => 1.0]; // unexplored: high, but not above clearly weak topics
            }
            $n = $s->attempted;
            $smoothedAcc = ($s->correct + self::PRIOR_ACCURACY * self::PRIOR_ANSWERS) / ($n + self::PRIOR_ANSWERS);
            // Blend long-run accuracy with recency-weighted mastery.
            $skill = 0.5 * $smoothedAcc + 0.5 * (float) $s->mastery;
            $weakness = 1 - $skill;
            $daysSince = $s->last_attempted_at ? $s->last_attempted_at->diffInDays(now()) : 30;
            $recency = min(0.3, $daysSince * 0.02); // forgetting: +0.02/day, capped
            $weight = 0.1 + $weakness * 1.6 + $recency;

            return [$topicId => round($weight, 4)];
        });
    }

    /**
     * Pick $count questions for an adaptive test.
     *
     * @param  array<int>|null  $subjectIds  restrict to subjects
     * @return Collection<int, Question>
     */
    public function select(User $user, int $count, ?array $subjectIds = null, ?int $entryTestId = null): Collection
    {
        $topicQuery = Topic::query()->whereHas('questions', fn ($q) => $q->published());
        if ($subjectIds) {
            $topicQuery->whereIn('subject_id', $subjectIds);
        }
        $topicIds = $topicQuery->pluck('id');
        if ($topicIds->isEmpty()) {
            return collect();
        }

        $weights = $this->topicWeights($user, $topicIds);
        $mastery = UserTopicStat::query()->where('user_id', $user->id)->pluck('mastery', 'topic_id');

        // Questions answered in the last 7 days are avoided when possible.
        $recentlySeen = AttemptAnswer::query()
            ->whereHas('attempt', fn ($q) => $q->where('user_id', $user->id))
            ->where('created_at', '>=', now()->subDays(7))
            ->pluck('question_id')->all();

        // Allocate slots per topic by weighted sampling with replacement.
        $allocation = [];
        for ($i = 0; $i < $count; $i++) {
            $t = $this->weightedPick($weights);
            $allocation[$t] = ($allocation[$t] ?? 0) + 1;
        }

        $picked = collect();
        foreach ($allocation as $topicId => $n) {
            $target = $this->targetDifficulty((float) ($mastery[$topicId] ?? 0.5));
            $base = Question::query()->published()->where('topic_id', $topicId)
                ->when($entryTestId, fn ($q) => $q->where(fn ($q) => $q
                    ->whereHas('entryTests', fn ($q) => $q->where('entry_tests.id', $entryTestId))
                    ->orWhereDoesntHave('entryTests')));

            $candidates = (clone $base)->whereNotIn('id', array_merge($recentlySeen, $picked->pluck('id')->all()))->get();
            if ($candidates->count() < $n) {
                $candidates = $candidates->merge((clone $base)->whereNotIn('id', $picked->pluck('id')->all())->get())->unique('id');
            }

            $sorted = $candidates->shuffle()->sortBy(fn (Question $q) => abs($q->difficultyWeight() - $target))->values();
            $picked = $picked->merge($sorted->take($n));
        }

        // Top up from any topic if some topics ran out.
        if ($picked->count() < $count) {
            $extra = Question::query()->published()
                ->whereIn('topic_id', $topicIds)
                ->whereNotIn('id', $picked->pluck('id'))
                ->inRandomOrder()->limit($count - $picked->count())->get();
            $picked = $picked->merge($extra);
        }

        return $picked->unique('id')->shuffle()->values()->take($count);
    }

    /** Update the per-topic statistics after an answer. */
    public function record(User $user, Question $question, bool $correct, int $timeSpent = 0): void
    {
        if (! $question->topic_id) {
            return;
        }
        $stat = UserTopicStat::query()->firstOrNew(['user_id' => $user->id, 'topic_id' => $question->topic_id]);
        $wasEmpty = ! $stat->exists || (int) $stat->attempted === 0;
        $stat->attempted = (int) $stat->attempted + 1;
        $stat->correct = (int) $stat->correct + ($correct ? 1 : 0);
        $stat->total_time_seconds = (int) $stat->total_time_seconds + max(0, $timeSpent);
        $prev = $wasEmpty ? self::PRIOR_ACCURACY : (float) $stat->mastery;
        // Hard questions move mastery more when right, easy ones more when wrong.
        $signal = $correct ? 1.0 : 0.0;
        $alpha = self::EMA_ALPHA * ($correct ? $question->difficultyWeight() / 1.5 : 1.5 / $question->difficultyWeight());
        $stat->mastery = round(max(0, min(1, $prev + min(0.6, $alpha) * ($signal - $prev))), 4);
        $stat->last_attempted_at = now();
        $stat->save();

        $question->increment('times_answered');
        if ($correct) {
            $question->increment('times_correct');
        }
    }

    /** Weak topics ordered weakest first (only topics with enough data). */
    public function weakTopics(User $user, int $limit = 5, int $minAnswers = 3): Collection
    {
        return UserTopicStat::query()->with('topic.subject')
            ->where('user_id', $user->id)
            ->where('attempted', '>=', $minAnswers)
            ->get()
            ->sortBy(fn (UserTopicStat $s) => 0.5 * $s->accuracy() + 0.5 * $s->mastery)
            ->filter(fn (UserTopicStat $s) => (0.5 * $s->accuracy() + 0.5 * $s->mastery) < 0.75)
            ->take($limit)
            ->values();
    }

    private function targetDifficulty(float $mastery): float
    {
        // mastery 0 -> 1.0 (easy) ... mastery 1 -> 2.0 (hard)
        return 1.0 + $mastery;
    }

    private function weightedPick(Collection $weights): int
    {
        $total = $weights->sum();
        $r = mt_rand() / mt_getrandmax() * $total;
        foreach ($weights as $id => $w) {
            $r -= $w;
            if ($r <= 0) {
                return (int) $id;
            }
        }

        return (int) $weights->keys()->last();
    }
}
