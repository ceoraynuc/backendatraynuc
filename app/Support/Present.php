<?php

namespace App\Support;

use App\Models\Attempt;
use App\Models\AttemptAnswer;
use App\Models\EntryTest;
use App\Models\Plan;
use App\Models\Question;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

/** Small, explicit JSON shapes for the API (keeps answer keys out of exam payloads). */
class Present
{
    public static function user(User $u): array
    {
        $plan = $u->currentPlan();
        $sub = $u->activeSubscription();

        return [
            'id' => $u->id,
            'name' => $u->name,
            'email' => $u->email,
            'email_verified' => $u->hasVerifiedEmail(),
            'role' => $u->role,
            'phone' => $u->phone,
            'city' => $u->city,
            'class_level' => $u->class_level,
            'target_universities' => $u->target_universities ?? [],
            'avatar_url' => $u->avatar_path ? Storage::disk('public')->url($u->avatar_path) : null,
            'streak' => ['current' => $u->current_streak, 'longest' => $u->longest_streak, 'last_active_on' => $u->last_active_on?->toDateString()],
            'plan' => $plan ? ['slug' => $plan->slug, 'name' => $plan->name, 'is_pro' => ! $plan->is_default] : null,
            'subscription' => $sub ? ['plan' => $sub->plan->slug, 'ends_at' => $sub->ends_at?->toIso8601String()] : null,
            'test_date' => $u->test_date?->toDateString(),
            'prep' => $u->prep,
            'onboarded_at' => $u->onboarded_at?->toIso8601String(),
            'created_at' => $u->created_at?->toIso8601String(),
        ];
    }

    /** @param bool $reveal include correct answer + explanation */
    public static function question(Question $q, bool $reveal = false): array
    {
        $data = [
            'id' => $q->id,
            'stem' => $q->stem,
            'options' => $q->options,
            'difficulty' => $q->difficulty,
            'has_latex' => $q->has_latex,
            'image_url' => $q->image_path ? Storage::disk('public')->url($q->image_path) : null,
            'tags' => $q->tags ?? [],
            'subject' => $q->relationLoaded('subject') && $q->subject ? ['id' => $q->subject->id, 'name' => $q->subject->name, 'slug' => $q->subject->slug] : null,
            'topic' => $q->relationLoaded('topic') && $q->topic ? ['id' => $q->topic->id, 'name' => $q->topic->name, 'slug' => $q->topic->slug] : null,
        ];
        if ($reveal) {
            $data['correct_option'] = $q->correct_option;
            $data['explanation'] = $q->explanation;
        }

        return $data;
    }

    public static function attemptSummary(Attempt $a): array
    {
        return [
            'id' => $a->id,
            'mode' => $a->mode,
            'status' => $a->status,
            'title' => $a->event?->title ?? $a->mock?->title ?? ($a->topic?->name ? 'Practice: '.$a->topic->name : ($a->mode === 'adaptive' ? 'Adaptive test' : 'Practice session')),
            'entry_test' => $a->entryTest ? ['id' => $a->entryTest->id, 'short_name' => $a->entryTest->short_name, 'slug' => $a->entryTest->slug] : null,
            'mock_id' => $a->mock_id,
            'event_id' => $a->event_id,
            'started_at' => $a->started_at?->toIso8601String(),
            'expires_at' => $a->expires_at?->toIso8601String(),
            'submitted_at' => $a->submitted_at?->toIso8601String(),
            'server_time' => now()->toIso8601String(),
            'duration_seconds' => $a->duration_seconds,
            'total_questions' => $a->total_questions,
            'correct_count' => $a->correct_count,
            'wrong_count' => $a->wrong_count,
            'skipped_count' => $a->skipped_count,
            'score' => $a->score,
            'max_score' => $a->max_score,
            'accuracy' => $a->isSubmitted() && ($a->correct_count + $a->wrong_count) > 0
                ? round(100 * $a->correct_count / ($a->correct_count + $a->wrong_count), 1) : null,
            'percentile' => $a->percentile,
            'sections' => $a->isSubmitted() ? ($a->meta['sections'] ?? null) : null,
        ];
    }

    /** Full attempt with questions. Answers/explanations only where allowed. */
    public static function attempt(Attempt $a): array
    {
        $a->loadMissing(['answers.question.subject', 'answers.question.topic', 'answers.section', 'entryTest', 'mock', 'event', 'topic']);
        $submitted = $a->isSubmitted();

        $data = self::attemptSummary($a);
        $data['items'] = $a->answers->map(function (AttemptAnswer $ans) use ($a, $submitted) {
            // Practice reveals per question once answered; exams only after submission.
            $reveal = $submitted || (! $a->isExam() && $ans->answered_at !== null);

            return [
                'position' => $ans->position,
                'section' => $ans->section ? ['id' => $ans->section->id, 'name' => $ans->section->name, 'duration_minutes' => $ans->section->duration_minutes] : null,
                'question' => self::question($ans->question, $reveal),
                'selected_option' => $ans->selected_option,
                'is_correct' => $reveal ? $ans->is_correct : null,
                'flagged' => $ans->flagged,
                'time_spent_seconds' => $ans->time_spent_seconds,
            ];
        })->values();

        return $data;
    }

    public static function entryTest(EntryTest $t, bool $full = false): array
    {
        $data = [
            'id' => $t->id,
            'name' => $t->name,
            'short_name' => $t->short_name,
            'slug' => $t->slug,
            'university' => $t->university,
            'description' => $t->description,
            'duration_minutes' => $t->duration_minutes,
            'total_mcqs' => $t->total_mcqs,
            'marks_per_correct' => $t->marks_per_correct,
            'negative_marking' => $t->negative_marking,
            'logo_url' => $t->logo_path ? Storage::disk('public')->url($t->logo_path) : null,
            'fields' => array_values($t->fields ?? []),
            'rounds' => array_values($t->rounds ?? []),
        ];
        if ($full) {
            $t->loadMissing('sections.subject');
            $data += [
                'sections' => $t->sections->map(fn ($s) => [
                    'id' => $s->id,
                    'name' => $s->name,
                    'subject' => $s->subject ? ['id' => $s->subject->id, 'name' => $s->subject->name, 'slug' => $s->subject->slug] : null,
                    'mcq_count' => $s->mcq_count,
                    'duration_minutes' => $s->duration_minutes,
                    'marks_per_correct' => $s->marks_per_correct,
                    'negative_marking' => $s->negative_marking,
                ])->values(),
                'official_url' => $t->official_url,
                'source_urls' => $t->source_urls ?? [],
                'pattern_confidence' => $t->confidence,
                'notes' => $t->notes,
                'pattern_updated_at' => $t->updated_at?->toIso8601String(),
            ];
        }

        return $data;
    }

    public static function plan(Plan $p): array
    {
        return [
            'id' => $p->id,
            'name' => $p->name,
            'slug' => $p->slug,
            'description' => $p->description,
            'price' => $p->price,
            'currency' => $p->currency,
            'duration_days' => $p->duration_days,
            'is_free' => $p->is_default,
            'limits' => $p->limits,
            'features' => $p->features,
        ];
    }
}
