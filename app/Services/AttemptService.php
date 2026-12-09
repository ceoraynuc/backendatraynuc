<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Attempt;
use App\Models\AttemptAnswer;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\Mock;
use App\Models\Question;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Starts, answers and submits practice sessions, adaptive tests, mocks and events. */
class AttemptService
{
    public function __construct(
        private AdaptiveEngine $adaptive,
        private ScoringService $scoring,
        private PlanLimitService $limits,
    ) {}

    public function startPractice(User $user, array $filters): Attempt
    {
        $count = min((int) ($filters['count'] ?? config('raynuc.practice.default_count')), config('raynuc.practice.max_count'));
        $q = Question::query()->published()
            ->when($filters['topic_id'] ?? null, fn ($q, $v) => $q->where('topic_id', $v))
            ->when($filters['subject_id'] ?? null, fn ($q, $v) => $q->where('subject_id', $v))
            ->when($filters['difficulty'] ?? null, fn ($q, $v) => $q->where('difficulty', $v))
            ->when($filters['entry_test_id'] ?? null, fn ($q, $v) => $q->whereHas('entryTests', fn ($q) => $q->where('entry_tests.id', $v)));

        if (! empty($filters['unseen_only'])) {
            $q->whereNotIn('id', AttemptAnswer::query()
                ->whereHas('attempt', fn ($a) => $a->where('user_id', $user->id))
                ->select('question_id'));
        }

        $questions = $q->inRandomOrder()->limit($count)->get();
        if ($questions->isEmpty()) {
            throw new ApiException('No questions match these filters yet.', 'no_questions', 422);
        }

        return $this->create($user, 'practice', $questions, [
            'entry_test_id' => $filters['entry_test_id'] ?? null,
            'subject_id' => $filters['subject_id'] ?? null,
            'topic_id' => $filters['topic_id'] ?? null,
        ]);
    }

    public function startAdaptive(User $user, array $opts): Attempt
    {
        $check = $this->limits->check($user, 'daily_adaptive_tests');
        if (! $check['allowed']) {
            throw ApiException::limit('daily_adaptive_tests', $check);
        }
        $count = min((int) ($opts['count'] ?? config('raynuc.practice.adaptive_default_count')), config('raynuc.practice.max_count'));
        $questions = $this->adaptive->select($user, $count, $opts['subject_ids'] ?? null, $opts['entry_test_id'] ?? null);
        if ($questions->isEmpty()) {
            throw new ApiException('No questions available for an adaptive test.', 'no_questions', 422);
        }

        return $this->create($user, 'adaptive', $questions, ['entry_test_id' => $opts['entry_test_id'] ?? null]);
    }

    public function startMock(User $user, Mock $mock): Attempt
    {
        if (! $mock->is_published) {
            throw new ApiException('This mock is not available.', 'not_found', 404);
        }
        if ($mock->is_pro && ! $this->limits->canAccessAll($user, 'mocks')) {
            throw new ApiException('This mock is part of Pro.', 'pro_required', 402);
        }
        $existing = Attempt::query()->where('user_id', $user->id)->where('mock_id', $mock->id)
            ->whereNull('event_id')->where('status', 'in_progress')->first();
        if ($existing && ! $existing->hasExpired()) {
            return $existing;
        }
        if ($existing) {
            $this->submit($existing);
        }

        $questions = $mock->questions()->get();
        if ($questions->isEmpty()) {
            throw new ApiException('This mock has no questions yet.', 'no_questions', 422);
        }

        return $this->create($user, 'mock', $questions, [
            'entry_test_id' => $mock->entry_test_id,
            'mock_id' => $mock->id,
            'expires_at' => now()->addMinutes($mock->duration_minutes),
        ], fn (Question $q) => $q->pivot->test_section_id);
    }

    public function register(User $user, Event $event): EventRegistration
    {
        if (! $event->is_published) {
            throw new ApiException('Event not found.', 'not_found', 404);
        }
        if ($event->is_pro_only && ! $this->limits->canAccessAll($user, 'events')) {
            throw new ApiException('This event is for Pro members.', 'pro_required', 402);
        }
        if (! $event->registrationOpen()) {
            throw new ApiException('Registration is closed for this event.', 'registration_closed', 422);
        }
        if ($event->max_participants && $event->registrations()->count() >= $event->max_participants) {
            throw new ApiException('This event is full.', 'event_full', 422);
        }

        return EventRegistration::query()->firstOrCreate(['event_id' => $event->id, 'user_id' => $user->id]);
    }

    public function startEvent(User $user, Event $event): Attempt
    {
        $reg = EventRegistration::query()->where('event_id', $event->id)->where('user_id', $user->id)->first();
        if (! $reg) {
            throw new ApiException('Register for this event first.', 'not_registered', 403);
        }
        if (! $event->isLive()) {
            throw new ApiException('This event is not live right now.', 'event_not_live', 422);
        }
        if ($reg->attempt_id) {
            $attempt = $reg->attempt;
            if ($attempt->isSubmitted()) {
                throw new ApiException('You have already submitted this event.', 'already_submitted', 422);
            }

            return $attempt;
        }
        $mock = $event->mock;
        if (! $mock || $mock->questions()->count() === 0) {
            throw new ApiException('This event has no paper yet.', 'no_questions', 422);
        }
        $deadline = now()->addMinutes($event->duration_minutes);
        if ($deadline->gt($event->ends_at)) {
            $deadline = $event->ends_at->copy();
        }
        $attempt = $this->create($user, 'event', $mock->questions()->get(), [
            'entry_test_id' => $event->entry_test_id ?? $mock->entry_test_id,
            'mock_id' => $mock->id,
            'event_id' => $event->id,
            'expires_at' => $deadline,
        ], fn (Question $q) => $q->pivot->test_section_id);
        $reg->update(['attempt_id' => $attempt->id]);

        return $attempt;
    }

    /**
     * Save one answer. Practice/adaptive return instant feedback; exams do not.
     *
     * @return array{answer: AttemptAnswer, feedback: array|null}
     */
    public function answer(Attempt $attempt, int $questionId, ?string $option, int $timeSpent = 0, ?bool $flagged = null): array
    {
        if ($attempt->isSubmitted()) {
            throw new ApiException('This attempt has already been submitted.', 'already_submitted', 422);
        }
        if ($attempt->hasExpired()) {
            $this->submit($attempt);
            throw new ApiException('Time is up. Your attempt was submitted automatically.', 'time_up', 422);
        }
        /** @var AttemptAnswer|null $answer */
        $answer = $attempt->answers()->where('question_id', $questionId)->with('question')->first();
        if (! $answer) {
            throw new ApiException('That question is not part of this attempt.', 'invalid_question', 422);
        }
        $question = $answer->question;
        if ($option !== null && ! in_array(strtoupper($option), $question->optionKeys(), true)) {
            throw new ApiException('Unknown option.', 'invalid_option', 422);
        }

        $user = $attempt->user;
        $isPractice = ! $attempt->isExam();
        $firstAnswer = $answer->answered_at === null;

        if ($isPractice && $firstAnswer && $option !== null) {
            $check = $this->limits->check($user, 'daily_practice_questions');
            if (! $check['allowed']) {
                throw ApiException::limit('daily_practice_questions', $check);
            }
        }
        if ($isPractice && ! $firstAnswer) {
            // Instant feedback was already shown; changing it would be cheating the stats.
            throw new ApiException('You already answered this question.', 'already_answered', 422);
        }

        $answer->fill([
            'selected_option' => $option !== null ? strtoupper($option) : null,
            'is_correct' => $option !== null ? $question->isCorrect($option) : null,
            'time_spent_seconds' => $answer->time_spent_seconds + max(0, min($timeSpent, 3600)),
            'answered_at' => $option !== null ? now() : $answer->answered_at,
        ]);
        if ($flagged !== null) {
            $answer->flagged = $flagged;
        }
        $answer->save();

        $feedback = null;
        if ($isPractice && $option !== null) {
            $this->adaptive->record($user, $question, (bool) $answer->is_correct, $timeSpent);
            $user->touchStreak();
            $feedback = [
                'is_correct' => (bool) $answer->is_correct,
                'correct_option' => $question->correct_option,
                'explanation' => $question->explanation,
            ];
        }

        return ['answer' => $answer, 'feedback' => $feedback];
    }

    public function submit(Attempt $attempt): Attempt
    {
        if ($attempt->isSubmitted()) {
            return $attempt;
        }

        return DB::transaction(function () use ($attempt) {
            $attempt->load('answers.question', 'user');
            $this->scoring->score($attempt);
            $attempt->status = 'submitted';
            $attempt->submitted_at = now();
            $end = $attempt->expires_at && now()->gt($attempt->expires_at) ? $attempt->expires_at : now();
            $attempt->duration_seconds = (int) $attempt->started_at->diffInSeconds($end);

            if ($attempt->isExam()) {
                // Exams update topic stats only at submission time.
                foreach ($attempt->answers as $a) {
                    if ($a->selected_option !== null) {
                        $this->adaptive->record($attempt->user, $a->question, (bool) $a->is_correct, $a->time_spent_seconds);
                    }
                }
                $attempt->user->touchStreak();
            }
            $attempt->save();
            $attempt->percentile = $this->scoring->percentile($attempt);
            $attempt->save();

            if ($attempt->event_id) {
                EventRegistration::query()->where('event_id', $attempt->event_id)->where('user_id', $attempt->user_id)
                    ->update(['score' => $attempt->score, 'duration_seconds' => $attempt->duration_seconds]);
                $this->scoring->rankEvent($attempt->event_id);
            }

            return $attempt;
        });
    }

    /** @param  Collection<int, Question>  $questions */
    private function create(User $user, string $mode, Collection $questions, array $attrs, ?callable $sectionOf = null): Attempt
    {
        return DB::transaction(function () use ($user, $mode, $questions, $attrs, $sectionOf) {
            $attempt = Attempt::query()->create(array_merge([
                'user_id' => $user->id,
                'mode' => $mode,
                'status' => 'in_progress',
                'started_at' => now(),
                'total_questions' => $questions->count(),
            ], $attrs));
            $rows = $questions->values()->map(fn (Question $q, $i) => [
                'attempt_id' => $attempt->id,
                'question_id' => $q->id,
                'test_section_id' => $sectionOf ? $sectionOf($q) : null,
                'position' => $i + 1,
                'created_at' => now(),
                'updated_at' => now(),
            ])->all();
            AttemptAnswer::query()->insert($rows);

            return $attempt->fresh();
        });
    }
}
