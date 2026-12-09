<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\FlashcardDeck;
use App\Models\LibraryItem;
use App\Services\PlanLimitService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LibraryController extends Controller
{
    public function __construct(private PlanLimitService $limits) {}

    private function hasFullAccess(Request $request): bool
    {
        $user = $request->user('sanctum');

        return $user && $this->limits->canAccessAll($user, 'library');
    }

    public function index(Request $request): JsonResponse
    {
        $request->validate(['type' => ['nullable', Rule::in(array_keys(LibraryItem::TYPES))], 'access' => ['nullable', Rule::in(['free', 'pro'])]]);
        $full = $this->hasFullAccess($request);
        $page = LibraryItem::query()->where('is_published', true)->with('subject', 'topic', 'entryTest')
            ->when($request->query('type'), fn ($q, $v) => $q->where('type', $v))
            ->when($request->query('access'), fn ($q, $v) => $q->where('access', $v))
            ->when($request->query('subject'), fn ($q, $v) => $q->whereHas('subject', fn ($q) => $q->where('slug', $v)))
            ->when($request->query('topic_id'), fn ($q, $v) => $q->where('topic_id', $v))
            ->when($request->query('entry_test'), fn ($q, $v) => $q->whereHas('entryTest', fn ($q) => $q->where('slug', $v)))
            ->when($request->query('q'), fn ($q, $v) => $q->where('title', 'like', '%'.$v.'%'))
            ->orderBy('type')->orderBy('title')->paginate(min(50, (int) $request->query('per_page', 24)));

        return response()->json([
            'data' => collect($page->items())->map(fn ($i) => $this->present($i, $full)),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total(), 'types' => LibraryItem::TYPES],
        ]);
    }

    public function show(string $slug, Request $request): JsonResponse
    {
        $item = LibraryItem::query()->where('slug', $slug)->where('is_published', true)->with('subject', 'topic', 'entryTest')->firstOrFail();
        $full = $this->hasFullAccess($request);
        $item->increment('views');
        $data = $this->present($item, $full);
        if (! $data['locked']) {
            $data['body'] = $item->body;
            $data['video_url'] = $item->video_url;
            $data['file_url'] = $item->file_path ? url('/api/v1/library/'.$item->slug.'/file') : null;
        }

        return response()->json(['data' => $data]);
    }

    /** Stream the uploaded file (PDF slides, past papers...) after checking access. */
    public function file(string $slug, Request $request): StreamedResponse
    {
        $item = LibraryItem::query()->where('slug', $slug)->where('is_published', true)->firstOrFail();
        if ($item->isPro() && ! $this->hasFullAccess($request)) {
            throw new ApiException('This resource is part of Pro.', 'pro_required', 402);
        }
        abort_unless($item->file_path && Storage::disk('local')->exists($item->file_path), 404);

        return Storage::disk('local')->response($item->file_path);
    }

    public function decks(Request $request): JsonResponse
    {
        $full = $this->hasFullAccess($request);
        $decks = FlashcardDeck::query()->where('is_published', true)->with('subject')->withCount('cards')->orderBy('title')->get();

        return response()->json(['data' => $decks->map(fn ($d) => [
            'id' => $d->id, 'title' => $d->title, 'slug' => $d->slug, 'description' => $d->description,
            'subject' => $d->subject?->name, 'cards_count' => $d->cards_count, 'access' => $d->access,
            'locked' => $d->access === 'pro' && ! $full, 'is_sample' => $d->is_sample,
        ])]);
    }

    public function deck(string $slug, Request $request): JsonResponse
    {
        $d = FlashcardDeck::query()->where('slug', $slug)->where('is_published', true)->with('cards')->firstOrFail();
        if ($d->access === 'pro' && ! $this->hasFullAccess($request)) {
            throw new ApiException('This deck is part of Pro.', 'pro_required', 402);
        }

        return response()->json(['data' => [
            'id' => $d->id, 'title' => $d->title, 'slug' => $d->slug, 'description' => $d->description,
            'cards' => $d->cards->map(fn ($c) => ['id' => $c->id, 'front' => $c->front, 'back' => $c->back, 'example' => $c->example]),
        ]]);
    }

    private function present(LibraryItem $i, bool $full): array
    {
        return [
            'id' => $i->id,
            'type' => $i->type,
            'title' => $i->title,
            'slug' => $i->slug,
            'description' => $i->description,
            'subject' => $i->subject ? ['id' => $i->subject->id, 'name' => $i->subject->name, 'slug' => $i->subject->slug] : null,
            'topic' => $i->topic ? ['id' => $i->topic->id, 'name' => $i->topic->name] : null,
            'entry_test' => $i->entryTest?->short_name,
            'year' => $i->year,
            'access' => $i->access,
            'locked' => $i->isPro() && ! $full,
            'has_file' => (bool) $i->file_path,
            'has_video' => (bool) $i->video_url,
            'is_sample' => $i->is_sample,
        ];
    }
}
