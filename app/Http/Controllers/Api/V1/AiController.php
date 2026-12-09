<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Attempt;
use App\Models\Question;
use App\Services\Ai\AiManager;
use App\Services\Ai\RaynucTutor;
use App\Services\PlanLimitService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Raynuc AI study partner. */
class AiController extends Controller
{
    public function __construct(private RaynucTutor $tutor, private PlanLimitService $limits, private AiManager $ai) {}

    public function explain(Request $request): JsonResponse
    {
        $data = $request->validate([
            'question_id' => ['required', 'integer', 'exists:questions,id'],
            'attempt_id' => ['nullable', 'integer', 'exists:attempts,id'],
            'selected_option' => ['nullable', 'string', 'max:2'],
        ]);
        $question = Question::query()->with('subject', 'topic')->findOrFail($data['question_id']);
        $attempt = isset($data['attempt_id']) ? Attempt::query()->find($data['attempt_id']) : null;

        return response()->json(['data' => $this->tutor->explain($request->user(), $question, $attempt, $data['selected_option'] ?? null)]);
    }

    public function ask(Request $request): JsonResponse
    {
        $data = $request->validate([
            'message' => ['required', 'string', 'max:2000'],
            'question_id' => ['nullable', 'integer', 'exists:questions,id'],
            'attempt_id' => ['nullable', 'integer', 'exists:attempts,id'],
            'history' => ['nullable', 'array', 'max:12'],
            'history.*.role' => ['required_with:history', 'in:user,assistant'],
            'history.*.content' => ['required_with:history', 'string', 'max:4000'],
        ]);
        $question = isset($data['question_id']) ? Question::query()->with('subject', 'topic')->find($data['question_id']) : null;
        $attempt = isset($data['attempt_id']) ? Attempt::query()->find($data['attempt_id']) : null;

        return response()->json(['data' => $this->tutor->ask($request->user(), $data['message'], $question, $attempt, $data['history'] ?? [])]);
    }

    public function usage(Request $request): JsonResponse
    {
        return response()->json(['data' => [
            'enabled' => $this->ai->enabled(),
            'driver' => $this->ai->driverName(),
            'today' => $this->limits->check($request->user(), 'daily_ai_requests'),
        ]]);
    }
}
