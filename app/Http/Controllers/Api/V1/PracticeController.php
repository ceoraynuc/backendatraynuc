<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\Attempt;
use App\Models\Bookmark;
use App\Models\ErrorReport;
use App\Models\Mock;
use App\Models\Question;
use App\Services\AttemptService;
use App\Services\PlanLimitService;
use App\Support\Present;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PracticeController extends Controller
{
    public function __construct(private AttemptService $attempts, private PlanLimitService $limits) {}

    public function startPractice(Request $request): JsonResponse
    {
        $data = $request->validate([
            'entry_test_id' => ['nullable', 'integer', 'exists:entry_tests,id'],
            'subject_id' => ['nullable', 'integer', 'exists:subjects,id'],
            'topic_id' => ['nullable', 'integer', 'exists:topics,id'],
            'difficulty' => ['nullable', Rule::in(array_keys(Question::DIFFICULTIES))],
            'count' => ['nullable', 'integer', 'min:1', 'max:'.config('raynuc.practice.max_count')],
            'unseen_only' => ['nullable', 'boolean'],
        ]);
        $attempt = $this->attempts->startPractice($request->user(), $data);

        return response()->json(['data' => Present::attempt($attempt)], 201);
    }

    public function startAdaptive(Request $request): JsonResponse
    {
        $data = $request->validate([
            'entry_test_id' => ['nullable', 'integer', 'exists:entry_tests,id'],
            'subject_ids' => ['nullable', 'array'],
            'subject_ids.*' => ['integer', 'exists:subjects,id'],
            'count' => ['nullable', 'integer', 'min:5', 'max:'.config('raynuc.practice.max_count')],
        ]);
        $attempt = $this->attempts->startAdaptive($request->user(), $data);

        return response()->json(['data' => Present::attempt($attempt)], 201);
    }

    public function mocks(Request $request): JsonResponse
    {
        $user = $request->user();
        $all = $user ? $this->limits->canAccessAll($user, 'mocks') : false;
        $mocks = Mock::query()->where('is_published', true)->with('entryTest')->withCount('questions')
            ->when($request->query('entry_test'), fn ($q, $slug) => $q->whereHas('entryTest', fn ($q) => $q->where('slug', $slug)))
            ->orderBy('entry_test_id')->orderBy('id')->get();

        return response()->json(['data' => $mocks->map(fn (Mock $m) => [
            'id' => $m->id, 'title' => $m->title, 'slug' => $m->slug, 'description' => $m->description,
            'entry_test' => ['id' => $m->entryTest->id, 'short_name' => $m->entryTest->short_name, 'slug' => $m->entryTest->slug],
            'duration_minutes' => $m->duration_minutes, 'questions_count' => $m->questions_count,
            'is_pro' => $m->is_pro, 'locked' => $m->is_pro && ! $all,
        ])]);
    }

    public function mock(string $slug, Request $request): JsonResponse
    {
        $m = Mock::query()->where('slug', $slug)->where('is_published', true)->with('entryTest.sections')->withCount('questions')->firstOrFail();
        $user = $request->user();
        $best = $user ? Attempt::query()->where('user_id', $user->id)->where('mock_id', $m->id)->whereNull('event_id')
            ->where('status', 'submitted')->orderByDesc('score')->first() : null;

        return response()->json(['data' => [
            'id' => $m->id, 'title' => $m->title, 'slug' => $m->slug, 'description' => $m->description,
            'duration_minutes' => $m->duration_minutes, 'questions_count' => $m->questions_count, 'is_pro' => $m->is_pro,
            'locked' => $m->is_pro && ! ($user && $this->limits->canAccessAll($user, 'mocks')),
            'entry_test' => Present::entryTest($m->entryTest, true),
            'attempts_count' => Attempt::query()->where('mock_id', $m->id)->whereNull('event_id')->where('status', 'submitted')->count(),
            'my_best' => $best ? Present::attemptSummary($best) : null,
        ]]);
    }

    public function startMock(string $slug, Request $request): JsonResponse
    {
        $mock = Mock::query()->where('slug', $slug)->firstOrFail();

        return response()->json(['data' => Present::attempt($this->attempts->startMock($request->user(), $mock))], 201);
    }

    public function history(Request $request): JsonResponse
    {
        $request->validate(['mode' => ['nullable', Rule::in(Attempt::MODES)]]);
        $page = Attempt::query()->where('user_id', $request->user()->id)
            ->with(['entryTest', 'mock', 'event', 'topic'])
            ->when($request->query('mode'), fn ($q, $m) => $q->where('mode', $m))
            ->latest()->paginate(min(50, (int) $request->query('per_page', 20)));

        return response()->json([
            'data' => collect($page->items())->map(fn ($a) => Present::attemptSummary($a)),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function show(Attempt $attempt, Request $request): JsonResponse
    {
        $this->own($attempt, $request);
        if (! $attempt->isSubmitted() && $attempt->hasExpired()) {
            $attempt = $this->attempts->submit($attempt);
        }

        return response()->json(['data' => Present::attempt($attempt)]);
    }

    public function answer(Attempt $attempt, Request $request): JsonResponse
    {
        $this->own($attempt, $request);
        $data = $request->validate([
            'question_id' => ['required', 'integer'],
            'selected_option' => ['nullable', 'string', 'max:2'],
            'time_spent_seconds' => ['nullable', 'integer', 'min:0'],
            'flagged' => ['nullable', 'boolean'],
        ]);
        $result = $this->attempts->answer($attempt, $data['question_id'], $data['selected_option'] ?? null,
            (int) ($data['time_spent_seconds'] ?? 0), $data['flagged'] ?? null);

        return response()->json(['data' => [
            'question_id' => $data['question_id'],
            'selected_option' => $result['answer']->selected_option,
            'flagged' => $result['answer']->flagged,
            'feedback' => $result['feedback'], // null during mocks/events
        ]]);
    }

    public function submit(Attempt $attempt, Request $request): JsonResponse
    {
        $this->own($attempt, $request);
        $attempt = $this->attempts->submit($attempt);

        return response()->json(['data' => Present::attempt($attempt)]);
    }

    public function bookmarks(Request $request): JsonResponse
    {
        $items = Bookmark::query()->where('user_id', $request->user()->id)->with('question.subject', 'question.topic')->latest()->get();

        return response()->json(['data' => $items->map(fn ($b) => [
            'id' => $b->id, 'note' => $b->note, 'created_at' => $b->created_at->toIso8601String(),
            'question' => Present::question($b->question, ! $this->inLiveExam($request, $b->question_id)),
        ])]);
    }

    public function bookmark(Request $request): JsonResponse
    {
        $data = $request->validate(['question_id' => ['required', 'exists:questions,id'], 'note' => ['nullable', 'string', 'max:255']]);
        $b = Bookmark::query()->updateOrCreate(['user_id' => $request->user()->id, 'question_id' => $data['question_id']], ['note' => $data['note'] ?? null]);

        return response()->json(['data' => ['id' => $b->id, 'question_id' => $b->question_id]], 201);
    }

    public function unbookmark(int $questionId, Request $request): JsonResponse
    {
        Bookmark::query()->where('user_id', $request->user()->id)->where('question_id', $questionId)->delete();

        return response()->json(null, 204);
    }

    public function reportError(Request $request): JsonResponse
    {
        $data = $request->validate([
            'question_id' => ['required', 'exists:questions,id'],
            'reason' => ['required', Rule::in(['wrong_answer', 'typo', 'unclear', 'wrong_explanation', 'other'])],
            'message' => ['nullable', 'string', 'max:2000'],
        ]);
        $r = ErrorReport::query()->create($data + ['user_id' => $request->user()->id]);

        return response()->json(['data' => ['id' => $r->id, 'status' => $r->status], 'message' => 'Thanks! Our team will review it.'], 201);
    }

    private function own(Attempt $attempt, Request $request): void
    {
        if ($attempt->user_id !== $request->user()->id) {
            throw new ApiException('Attempt not found.', 'not_found', 404);
        }
    }

    private function inLiveExam(Request $request, int $questionId): bool
    {
        return Attempt::query()->where('user_id', $request->user()->id)->whereIn('mode', ['mock', 'event'])
            ->where('status', 'in_progress')->whereHas('answers', fn ($q) => $q->where('question_id', $questionId))->exists();
    }
}
