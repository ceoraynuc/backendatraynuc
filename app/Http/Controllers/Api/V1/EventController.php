<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Services\AttemptService;
use App\Support\Present;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Prepathon / Mockathon events with registration and leaderboards. */
class EventController extends Controller
{
    public function __construct(private AttemptService $attempts) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate(['type' => ['nullable', Rule::in(['prepathon', 'mockathon'])], 'status' => ['nullable', Rule::in(['upcoming', 'live', 'finished'])]]);
        $events = Event::query()->where('is_published', true)->with('entryTest')->withCount('registrations')
            ->when($request->query('type'), fn ($q, $t) => $q->where('type', $t))
            ->when($request->query('status') === 'upcoming', fn ($q) => $q->where('starts_at', '>', now()))
            ->when($request->query('status') === 'live', fn ($q) => $q->where('starts_at', '<=', now())->where('ends_at', '>=', now()))
            ->when($request->query('status') === 'finished', fn ($q) => $q->where('ends_at', '<', now()))
            ->orderBy('starts_at')->get();
        $mine = $request->user() ? EventRegistration::query()->where('user_id', $request->user()->id)->pluck('event_id')->all() : [];

        return response()->json(['data' => $events->map(fn ($e) => $this->present($e, in_array($e->id, $mine, true)))]);
    }

    public function show(string $slug, Request $request): JsonResponse
    {
        $e = Event::query()->where('slug', $slug)->where('is_published', true)->with('entryTest', 'mock')->withCount('registrations')->firstOrFail();
        $reg = $request->user() ? EventRegistration::query()->where('event_id', $e->id)->where('user_id', $request->user()->id)->first() : null;

        return response()->json(['data' => $this->present($e, (bool) $reg) + [
            'my_registration' => $reg ? ['attempt_id' => $reg->attempt_id, 'score' => $reg->score, 'rank' => $reg->rank] : null,
            'questions_count' => $e->mock?->questions()->count() ?? 0,
            // The paper is only revealed for replay once the event is over, so nobody can open it early.
            'replay_mock' => $e->status() === 'finished' && $e->mock
                ? ['slug' => $e->mock->slug, 'title' => $e->mock->title, 'duration_minutes' => $e->mock->duration_minutes]
                : null,
        ]]);
    }

    public function leaderboard(string $slug, Request $request): JsonResponse
    {
        $e = Event::query()->where('slug', $slug)->where('is_published', true)->firstOrFail();
        $rows = EventRegistration::query()->where('event_id', $e->id)->whereNotNull('rank')
            ->with('user:id,name,city')->orderBy('rank')->limit(min(200, (int) $request->query('limit', 100)))->get();
        $total = EventRegistration::query()->where('event_id', $e->id)->whereNotNull('score')->count();

        return response()->json(['data' => [
            'event' => ['id' => $e->id, 'title' => $e->title, 'status' => $e->status()],
            'participants_finished' => $total,
            'rows' => $rows->map(fn ($r) => [
                'rank' => $r->rank,
                // Only first name + city for privacy on a public board.
                'name' => explode(' ', trim($r->user->name))[0],
                'city' => $r->user->city,
                'score' => $r->score,
                'duration_seconds' => $r->duration_seconds,
                'is_me' => $request->user()?->id === $r->user_id,
            ]),
        ]]);
    }

    public function register(string $slug, Request $request): JsonResponse
    {
        $e = Event::query()->where('slug', $slug)->firstOrFail();
        $reg = $this->attempts->register($request->user(), $e);

        return response()->json(['data' => ['event_id' => $e->id, 'registered' => true, 'registration_id' => $reg->id]], 201);
    }

    public function start(string $slug, Request $request): JsonResponse
    {
        $e = Event::query()->where('slug', $slug)->firstOrFail();

        return response()->json(['data' => Present::attempt($this->attempts->startEvent($request->user(), $e))], 201);
    }

    private function present(Event $e, bool $registered): array
    {
        return [
            'id' => $e->id,
            'type' => $e->type,
            'title' => $e->title,
            'slug' => $e->slug,
            'description' => $e->description,
            'status' => $e->status(),
            'entry_test' => $e->entryTest ? ['id' => $e->entryTest->id, 'short_name' => $e->entryTest->short_name, 'slug' => $e->entryTest->slug] : null,
            'registration_opens_at' => $e->registration_opens_at?->toIso8601String(),
            'registration_closes_at' => $e->registration_closes_at?->toIso8601String(),
            'registration_open' => $e->registrationOpen(),
            'starts_at' => $e->starts_at->toIso8601String(),
            'ends_at' => $e->ends_at->toIso8601String(),
            'duration_minutes' => $e->duration_minutes,
            'max_participants' => $e->max_participants,
            'registrations_count' => $e->registrations_count,
            'is_pro_only' => $e->is_pro_only,
            'registered' => $registered,
        ];
    }
}
