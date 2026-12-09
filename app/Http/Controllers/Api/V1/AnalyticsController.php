<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Attempt;
use App\Models\AttemptAnswer;
use App\Models\UserTopicStat;
use App\Services\AdaptiveEngine;
use App\Services\PlanLimitService;
use App\Services\RecommendationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AnalyticsController extends Controller
{
    public function __construct(
        private AdaptiveEngine $adaptive,
        private RecommendationService $recommendations,
        private PlanLimitService $limits,
    ) {}

    public function overview(Request $request): JsonResponse
    {
        $user = $request->user();
        $answers = AttemptAnswer::query()->whereNotNull('selected_option')
            ->whereHas('attempt', fn ($q) => $q->where('user_id', $user->id)
                ->where(fn ($q) => $q->whereIn('mode', ['practice', 'adaptive'])->orWhere('status', 'submitted')));
        $total = (clone $answers)->count();
        $correct = (clone $answers)->where('is_correct', true)->count();
        $avgTime = (clone $answers)->avg('time_spent_seconds');

        return response()->json(['data' => [
            'questions_answered' => $total,
            'correct' => $correct,
            'accuracy' => $total ? round(100 * $correct / $total, 1) : null,
            'avg_time_per_question_seconds' => $avgTime ? round((float) $avgTime, 1) : null,
            'mocks_taken' => Attempt::query()->where('user_id', $user->id)->where('mode', 'mock')->where('status', 'submitted')->count(),
            'adaptive_tests_taken' => Attempt::query()->where('user_id', $user->id)->where('mode', 'adaptive')->count(),
            'streak' => ['current' => $user->current_streak, 'longest' => $user->longest_streak],
            'weak_topics' => $this->adaptive->weakTopics($user, 5)->map(fn ($s) => [
                'topic' => $s->topic->name, 'topic_id' => $s->topic_id, 'subject' => $s->topic->subject->name,
                'accuracy' => round($s->accuracy() * 100, 1), 'attempted' => $s->attempted,
            ]),
            'limits' => $this->limits->summary($user),
        ]]);
    }

    public function subjects(Request $request): JsonResponse
    {
        $rows = UserTopicStat::query()->where('user_topic_stats.user_id', $request->user()->id)
            ->join('topics', 'topics.id', '=', 'user_topic_stats.topic_id')
            ->join('subjects', 'subjects.id', '=', 'topics.subject_id')
            ->groupBy('subjects.id', 'subjects.name', 'subjects.slug')
            ->select('subjects.id', 'subjects.name', 'subjects.slug',
                DB::raw('SUM(attempted) as attempted'), DB::raw('SUM(correct) as correct'), DB::raw('SUM(total_time_seconds) as time'))
            ->get();

        return response()->json(['data' => $rows->map(fn ($r) => [
            'subject' => ['id' => $r->id, 'name' => $r->name, 'slug' => $r->slug],
            'attempted' => (int) $r->attempted,
            'correct' => (int) $r->correct,
            'accuracy' => $r->attempted ? round(100 * $r->correct / $r->attempted, 1) : null,
            'avg_time_seconds' => $r->attempted ? round($r->time / $r->attempted, 1) : null,
        ])]);
    }

    public function topics(Request $request): JsonResponse
    {
        $stats = UserTopicStat::query()->where('user_id', $request->user()->id)->with('topic.subject')
            ->when($request->query('subject_id'), fn ($q, $id) => $q->whereHas('topic', fn ($q) => $q->where('subject_id', $id)))
            ->get();

        return response()->json(['data' => $stats->map(fn ($s) => [
            'topic' => ['id' => $s->topic->id, 'name' => $s->topic->name, 'slug' => $s->topic->slug],
            'subject' => ['id' => $s->topic->subject->id, 'name' => $s->topic->subject->name],
            'attempted' => $s->attempted,
            'correct' => $s->correct,
            'accuracy' => round($s->accuracy() * 100, 1),
            'mastery' => round($s->mastery * 100, 1),
            'avg_time_seconds' => $s->attempted ? round($s->total_time_seconds / $s->attempted, 1) : null,
            'last_attempted_at' => $s->last_attempted_at?->toIso8601String(),
        ])->sortBy('accuracy')->values()]);
    }

    /** Score history for charts: submitted mocks/events + daily practice accuracy (last 60 days). */
    public function history(Request $request): JsonResponse
    {
        $user = $request->user();
        $exams = Attempt::query()->where('user_id', $user->id)->whereIn('mode', ['mock', 'event', 'adaptive'])
            ->where('status', 'submitted')->with('mock', 'event')->orderBy('submitted_at')->limit(100)->get()
            ->map(fn ($a) => [
                'attempt_id' => $a->id, 'mode' => $a->mode, 'title' => $a->event?->title ?? $a->mock?->title ?? 'Adaptive test',
                'date' => $a->submitted_at->toIso8601String(), 'score' => $a->score, 'max_score' => $a->max_score,
                'percent' => $a->max_score ? round(100 * $a->score / $a->max_score, 1) : null, 'percentile' => $a->percentile,
            ]);

        $daily = AttemptAnswer::query()->whereNotNull('answered_at')->where('answered_at', '>=', now()->subDays(60))
            ->whereHas('attempt', fn ($q) => $q->where('user_id', $user->id))
            ->get(['answered_at', 'is_correct', 'time_spent_seconds'])
            ->groupBy(fn ($a) => $a->answered_at->toDateString())
            ->map(fn ($g, $day) => [
                'date' => $day, 'answered' => $g->count(), 'correct' => $g->where('is_correct', true)->count(),
                'accuracy' => round(100 * $g->where('is_correct', true)->count() / max(1, $g->count()), 1),
                'avg_time_seconds' => round($g->avg('time_spent_seconds'), 1),
            ])->sortKeys()->values();

        return response()->json(['data' => ['exams' => $exams, 'daily' => $daily]]);
    }

    public function studyNext(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->recommendations->studyNext($request->user())]);
    }
}
