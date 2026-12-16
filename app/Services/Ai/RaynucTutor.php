<?php

namespace App\Services\Ai;

use App\Exceptions\ApiException;
use App\Models\AiUsageLog;
use App\Models\Attempt;
use App\Models\AttemptAnswer;
use App\Models\Question;
use App\Models\User;
use App\Services\PlanLimitService;
use Throwable;

/**
 * Raynuc, the AI study partner.
 *
 * Guard rails:
 *  - During a live (unsubmitted) mock or event, Raynuc never receives the
 *    correct answer or stored explanation, and is instructed not to solve the
 *    question. "Explain" is refused outright until the attempt is submitted.
 *  - Daily request limits per plan (plans.limits.daily_ai_requests).
 *  - Every call is logged in ai_usage_logs.
 */
class RaynucTutor
{
    private const SYSTEM = 'You are Raynuc, a friendly study partner for Pakistani university entry tests '
        .'(NUST NET, ECAT, FAST, MDCAT...). Explain clearly and briefly in simple English, step by step, '
        .'using numbered steps. Use LaTeX between $...$ for maths. Never invent facts; if unsure, say so.';

    private const EXAM_GUARD = 'IMPORTANT: The student is in a live timed exam. Do NOT reveal, hint at, '
        .'eliminate options for, or compute the answer to the current question. You may only explain general '
        .'concepts or clarify wording, and remind them that the full solution is available after they submit.';

    public function __construct(private AiManager $ai, private PlanLimitService $limits) {}

    /** Step-by-step explanation of a question the student has answered. */
    public function explain(User $user, Question $question, ?Attempt $attempt = null, ?string $studentOption = null): array
    {
        if ($attempt && $attempt->user_id !== $user->id) {
            throw new ApiException('Not your attempt.', 'forbidden', 403);
        }
        if ($attempt && $attempt->isLiveExam()) {
            $this->log($user, $question, $attempt, 'explain', 'blocked');
            throw new ApiException('Raynuc can explain this after you submit the test.', 'ai_blocked_live_exam', 423);
        }
        if ($attempt) {
            $answer = AttemptAnswer::query()->where('attempt_id', $attempt->id)->where('question_id', $question->id)->first();
            if (! $answer) {
                throw new ApiException('That question is not part of this attempt.', 'invalid_question', 422);
            }
            if (! $attempt->isExam() && $answer->answered_at === null) {
                throw new ApiException('Answer the question first, then ask Raynuc to explain.', 'answer_first', 422);
            }
            $studentOption ??= $answer->selected_option;
        } elseif ($this->hasLiveExamWith($user, $question)) {
            // Asking outside the attempt must not become a back door during an exam.
            throw new ApiException('Raynuc can explain this after you submit the test.', 'ai_blocked_live_exam', 423);
        }

        // An admin-written explanation answers straight from the bank: no model call and no AI cost,
        // but it still counts as one of the student's daily Raynuc requests.
        if (trim((string) $question->explanation) !== '') {
            return $this->stored($user, $question, $attempt, $studentOption);
        }

        $prompt = $this->questionBlock($question)
            ."\nStudent's answer: ".($studentOption ? $studentOption.') '.$question->optionText($studentOption) : 'not answered')
            ."\nCorrect answer: ".$question->correct_option.') '.$question->optionText($question->correct_option)
            ."\nReference explanation: ".($question->explanation ?: 'none')
            ."\n\nExplain step by step why the correct answer is right"
            .($studentOption && ! $question->isCorrect($studentOption) ? ' and where the student\'s choice goes wrong' : '')
            .'. Keep it under 180 words.';

        return $this->run($user, $question, $attempt, 'explain', [
            ['role' => 'system', 'content' => self::SYSTEM],
            ['role' => 'user', 'content' => $prompt],
        ]);
    }

    /** Free-form question, optionally about the question on screen. */
    public function ask(User $user, string $message, ?Question $question = null, ?Attempt $attempt = null, array $history = []): array
    {
        if ($attempt && $attempt->user_id !== $user->id) {
            throw new ApiException('Not your attempt.', 'forbidden', 403);
        }
        $live = ($attempt && $attempt->isLiveExam()) || ($question && $this->hasLiveExamWith($user, $question));

        $messages = [['role' => 'system', 'content' => self::SYSTEM.($live ? "\n".self::EXAM_GUARD : '')]];
        foreach (array_slice($history, -6) as $h) {
            if (in_array($h['role'] ?? '', ['user', 'assistant'], true) && is_string($h['content'] ?? null)) {
                $messages[] = ['role' => $h['role'], 'content' => mb_substr($h['content'], 0, 2000)];
            }
        }
        $context = '';
        if ($question) {
            // In a live exam the model only sees the question, never the key or explanation.
            $context = "Question on screen:\n".$this->questionBlock($question);
            if (! $live) {
                $context .= "\nCorrect answer: ".$question->correct_option
                    ."\nReference explanation: ".($question->explanation ?: 'none');
            }
            $context .= "\n\n";
        }
        $messages[] = ['role' => 'user', 'content' => $context.'Student: '.mb_substr($message, 0, 2000)];

        $result = $this->run($user, $question, $attempt, 'ask', $messages);
        $result['exam_mode'] = $live;

        return $result;
    }

    private function run(User $user, ?Question $question, ?Attempt $attempt, string $kind, array $messages): array
    {
        if (! $this->ai->enabled()) {
            throw new ApiException('Raynuc AI is turned off right now.', 'ai_disabled', 503);
        }
        $check = $this->limits->check($user, 'daily_ai_requests');
        if (! $check['allowed']) {
            throw ApiException::limit('daily_ai_requests', $check);
        }

        $driver = $this->ai->driver();
        $start = microtime(true);
        try {
            $response = $driver->chat($messages, [
                'max_tokens' => config('raynuc.ai.max_tokens'),
                'temperature' => config('raynuc.ai.temperature'),
            ]);
        } catch (AiUnavailableException|Throwable $e) {
            report($e);
            $this->log($user, $question, $attempt, $kind, 'error', $driver->name());
            throw new ApiException('Raynuc is not available right now. Please try again shortly.', 'ai_unavailable', 503);
        }

        AiUsageLog::query()->create([
            'user_id' => $user->id,
            'question_id' => $question?->id,
            'attempt_id' => $attempt?->id,
            'kind' => $kind,
            'driver' => $driver->name(),
            'model' => $response->model,
            'prompt_tokens' => $response->promptTokens,
            'completion_tokens' => $response->completionTokens,
            'latency_ms' => (int) ((microtime(true) - $start) * 1000),
            'status' => 'ok',
        ]);

        $remaining = $check['remaining'] === null ? null : max(0, $check['remaining'] - 1);

        return [
            'reply' => $response->content,
            'driver' => $driver->name(),
            'model' => $response->model,
            'usage' => ['limit' => $check['limit'], 'remaining' => $remaining],
        ];
    }

    private function stored(User $user, Question $question, ?Attempt $attempt, ?string $studentOption): array
    {
        $check = $this->limits->check($user, 'daily_ai_requests');
        if (! $check['allowed']) {
            throw ApiException::limit('daily_ai_requests', $check);
        }

        AiUsageLog::query()->create([
            'user_id' => $user->id,
            'question_id' => $question->id,
            'attempt_id' => $attempt?->id,
            'kind' => 'explain',
            'driver' => 'stored',
            'model' => null,
            'prompt_tokens' => 0,
            'completion_tokens' => 0,
            'latency_ms' => 0,
            'status' => 'ok',
        ]);

        $wrong = $studentOption && ! $question->isCorrect($studentOption);
        $intro = $wrong
            ? "You chose {$studentOption}; the correct answer is {$question->correct_option}."
            : "The correct answer is {$question->correct_option}.";
        $remaining = $check['remaining'] === null ? null : max(0, $check['remaining'] - 1);

        return [
            'reply' => $intro."\n\n".trim((string) $question->explanation),
            'driver' => 'stored',
            'model' => null,
            'usage' => ['limit' => $check['limit'], 'remaining' => $remaining],
        ];
    }

    private function questionBlock(Question $q): string
    {
        $opts = collect($q->options)->map(fn ($o) => $o['key'].') '.$o['text'])->implode("\n");

        return 'Subject: '.($q->subject?->name ?? '-').' / Topic: '.($q->topic?->name ?? '-')."\n".$q->stem."\n".$opts;
    }

    private function hasLiveExamWith(User $user, Question $question): bool
    {
        return Attempt::query()->where('user_id', $user->id)
            ->whereIn('mode', ['mock', 'event'])->where('status', 'in_progress')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->whereHas('answers', fn ($q) => $q->where('question_id', $question->id))
            ->exists();
    }

    private function log(User $user, ?Question $q, ?Attempt $a, string $kind, string $status, ?string $driver = null): void
    {
        AiUsageLog::query()->create([
            'user_id' => $user->id, 'question_id' => $q?->id, 'attempt_id' => $a?->id,
            'kind' => $kind, 'driver' => $driver ?? $this->ai->driverName(), 'status' => $status,
        ]);
    }
}
