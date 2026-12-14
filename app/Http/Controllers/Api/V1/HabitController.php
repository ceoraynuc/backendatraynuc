<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\HabitRequest;
use App\Models\Habit;
use App\Models\HabitCheckin;
use App\Services\HabitStats;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Habits + daily check-ins. Contract: raynuclearning docs/planner-api.md.
 * Every endpoint accepts an optional `today` (the client's local Y-m-d date) used for the stats;
 * without it "today" is the server date in config('app.timezone').
 */
class HabitController extends Controller
{
    public function __construct(private HabitStats $stats) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::in([...Habit::STATUSES, 'all'])],
        ]);
        $today = $this->today($request);
        $status = $data['status'] ?? 'active';
        $habits = $request->user()->habits()
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->with('checkins')->orderBy('id')->get();

        return response()->json(['data' => $habits->map(fn (Habit $h) => $this->stats->present($h, $today))->values()]);
    }

    public function store(HabitRequest $request): JsonResponse
    {
        $today = $this->today($request);
        $habit = $request->user()->habits()->create($request->payload());

        return response()->json(['data' => $this->stats->present($habit->fresh(), $today)], 201);
    }

    public function update(HabitRequest $request): JsonResponse
    {
        $today = $this->today($request);
        $habit = $request->habit();
        $habit->fill($request->payload())->save();

        return response()->json(['data' => $this->stats->present($habit->fresh(), $today)]);
    }

    public function destroy(int $habit, Request $request): JsonResponse
    {
        $this->own($habit, $request)->delete();

        return response()->json(null, 204);
    }

    /** Add `count` (default 1) to a day, or with `set: true` set that day's count. */
    public function checkin(int $habit, Request $request): JsonResponse
    {
        $h = $this->own($habit, $request);
        $data = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
            'count' => ['nullable', 'integer', 'between:-10000,10000', Rule::requiredIf($request->boolean('set'))],
            'set' => ['nullable', 'boolean'],
        ]);
        $today = $this->today($request);
        $date = $data['date'] ?? $today;

        $row = HabitCheckin::query()->firstOrNew(['habit_id' => $h->id, 'date' => $date]);
        $count = $request->boolean('set') ? (int) $data['count'] : (int) $row->count + (int) ($data['count'] ?? 1);
        $count = max(0, $count);
        if ($count === 0) {
            if ($row->exists) {
                $row->delete();
            }
        } else {
            $row->count = $count;
            $row->save();
        }

        return response()->json(['data' => $this->stats->present($h->fresh(), $today)]);
    }

    /** Undo a day (count back to 0). */
    public function uncheckin(int $habit, string $date, Request $request): JsonResponse
    {
        $h = $this->own($habit, $request);
        Validator::make(['date' => $date], ['date' => ['required', 'date_format:Y-m-d']])->validate();
        $h->checkins()->where('date', $date)->delete();

        return response()->json(['data' => $this->stats->present($h->fresh(), $this->today($request))]);
    }

    /**
     * The client's "today": the `today` parameter, else a check-in `date` that is ahead of the server
     * (student in a timezone ahead of the server's), else the server's date.
     */
    private function today(Request $request): string
    {
        $data = $request->validate(['today' => ['nullable', 'date_format:Y-m-d']]);
        $server = now()->toDateString();
        if (! empty($data['today'])) {
            return $data['today'];
        }
        $date = $request->input('date');
        if (is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) && $date > $server
            && HabitStats::date($date)->lessThanOrEqualTo(HabitStats::date($server)->addDay())) {
            return $date;
        }

        return $server;
    }

    private function own(int $id, Request $request): Habit
    {
        return $request->user()->habits()->findOrFail($id);
    }
}
