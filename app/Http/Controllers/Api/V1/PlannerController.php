<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\PlannerBlockRequest;
use App\Models\PlannerBlock;
use App\Models\PlannerBlockStatus;
use App\Services\HabitStats;
use App\Services\PlannerService;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Day planner. Contract: raynuclearning docs/planner-api.md. Students only see their own blocks (404 otherwise). */
class PlannerController extends Controller
{
    public const MAX_RANGE_DAYS = 62;

    public function __construct(private PlannerService $planner) {}

    public function index(Request $request): JsonResponse
    {
        [$from, $to] = $this->range($request);

        return response()->json(['data' => $this->planner->occurrences($request->user(), $from, $to)]);
    }

    public function store(PlannerBlockRequest $request): JsonResponse
    {
        $block = $request->user()->plannerBlocks()->create($request->payload() + ['skip_dates' => []]);

        return response()->json(['data' => $this->planner->block($block->fresh(['subject', 'topic']))], 201);
    }

    public function update(PlannerBlockRequest $request): JsonResponse
    {
        $block = $request->block();
        $block->fill($request->payload())->save();

        return response()->json(['data' => $this->planner->block($block->fresh(['subject', 'topic']))]);
    }

    /** DELETE ?date=Y-m-d on a repeating block removes only that day; otherwise the whole block. */
    public function destroy(int $block, Request $request): JsonResponse
    {
        $data = $request->validate(['date' => ['nullable', 'date_format:Y-m-d']]);
        $b = $this->own($block, $request);
        if (! empty($data['date']) && $b->repeat !== 'none') {
            $skip = $b->skip_dates ?? [];
            if (! in_array($data['date'], $skip, true)) {
                $skip[] = $data['date'];
                sort($skip);
            }
            $b->skip_dates = array_values($skip);
            $b->save();
            $b->statuses()->where('date', $data['date'])->delete();
        } else {
            $b->delete();
        }

        return response()->json(null, 204);
    }

    public function status(int $block, Request $request): JsonResponse
    {
        $b = $this->own($block, $request);
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'status' => ['required', Rule::in(PlannerBlock::STATUSES)],
        ]);
        if (! $this->planner->occursOn($b, $data['date'])) {
            throw ValidationException::withMessages(['date' => 'This block does not happen on that date.']);
        }
        if ($data['status'] === 'planned') {
            $b->statuses()->where('date', $data['date'])->delete();
        } else {
            PlannerBlockStatus::query()->updateOrCreate(['block_id' => $b->id, 'date' => $data['date']], ['status' => $data['status']]);
        }

        return response()->json(['data' => ['block_id' => $b->id, 'date' => $data['date'], 'status' => $data['status']]]);
    }

    public function copy(Request $request): JsonResponse
    {
        $data = $request->validate([
            'from_date' => ['required', 'date_format:Y-m-d'],
            'to_date' => ['required', 'date_format:Y-m-d', 'different:from_date'],
        ]);

        return response()->json(['data' => ['copied' => $this->planner->copyDay($request->user(), $data['from_date'], $data['to_date'])]]);
    }

    public function stats(Request $request): JsonResponse
    {
        [$from, $to] = $this->range($request);

        return response()->json(['data' => $this->planner->stats($request->user(), $from, $to)]);
    }

    /** from/to (Y-m-d, inclusive, at most 62 days apart). Defaults to the current Mon–Sun week. */
    private function range(Request $request): array
    {
        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $monday = now()->startOfWeek(CarbonInterface::MONDAY)->toDateString();
        $from = $data['from'] ?? (isset($data['to']) ? HabitStats::date($data['to'])->subDays(6)->toDateString() : $monday);
        $to = $data['to'] ?? HabitStats::date($from)->addDays(6)->toDateString();
        if ($to < $from) {
            throw ValidationException::withMessages(['to' => 'The "to" date must be on or after the "from" date.']);
        }
        if (HabitStats::date($from)->diffInDays(HabitStats::date($to)) > self::MAX_RANGE_DAYS) {
            throw ValidationException::withMessages(['to' => 'The date range can be at most '.self::MAX_RANGE_DAYS.' days.']);
        }

        return [$from, $to];
    }

    private function own(int $id, Request $request): PlannerBlock
    {
        return $request->user()->plannerBlocks()->findOrFail($id);
    }
}
