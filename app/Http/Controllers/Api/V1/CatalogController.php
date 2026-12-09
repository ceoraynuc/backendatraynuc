<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\EntryTest;
use App\Models\Event;
use App\Models\FlashcardDeck;
use App\Models\LibraryItem;
use App\Models\Mock;
use App\Models\Question;
use App\Models\Subject;
use App\Models\Topic;
use App\Support\Present;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CatalogController extends Controller
{
    /** Real, live counts straight from the database (used for marketing copy). */
    public function stats(): JsonResponse
    {
        return response()->json(['data' => [
            'questions' => Question::query()->published()->count(),
            'subjects' => Subject::query()->count(),
            'topics' => Topic::query()->count(),
            'entry_tests' => EntryTest::query()->where('is_active', true)->count(),
            'mocks' => Mock::query()->where('is_published', true)->count(),
            'library_items' => LibraryItem::query()->where('is_published', true)->count(),
            'flashcard_decks' => FlashcardDeck::query()->where('is_published', true)->count(),
            'upcoming_events' => Event::query()->where('is_published', true)->where('ends_at', '>', now())->count(),
            'generated_at' => now()->toIso8601String(),
        ]]);
    }

    public function entryTests(): JsonResponse
    {
        $tests = EntryTest::query()->where('is_active', true)->orderBy('sort_order')->withCount('mocks')->get();

        return response()->json(['data' => $tests->map(fn ($t) => Present::entryTest($t) + ['mocks_count' => $t->mocks_count])]);
    }

    public function entryTest(EntryTest $entryTest): JsonResponse
    {
        abort_unless($entryTest->is_active, 404);
        $entryTest->load(['sections.subject', 'aggregateFormulas' => fn ($q) => $q->where('is_active', true)]);
        $subjectIds = $entryTest->sections->pluck('subject_id')->filter()->unique();

        return response()->json(['data' => Present::entryTest($entryTest, true) + [
            'subjects' => Subject::query()->whereIn('id', $subjectIds)->withCount(['questions' => fn ($q) => $q->published()])->get()
                ->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'slug' => $s->slug, 'questions_count' => $s->questions_count]),
            'mocks' => $entryTest->mocks()->where('is_published', true)->withCount('questions')->get()
                ->map(fn ($m) => ['id' => $m->id, 'title' => $m->title, 'slug' => $m->slug, 'is_pro' => $m->is_pro, 'duration_minutes' => $m->duration_minutes, 'questions_count' => $m->questions_count]),
            'aggregate_formulas' => $entryTest->aggregateFormulas->map(fn ($f) => ['slug' => $f->slug, 'program' => $f->program]),
        ]]);
    }

    public function subjects(): JsonResponse
    {
        $subjects = Subject::query()->orderBy('sort_order')
            ->withCount(['questions' => fn ($q) => $q->published()])
            ->with(['topics' => fn ($q) => $q->withCount(['questions' => fn ($q) => $q->published()])])
            ->get();

        return response()->json(['data' => $subjects->map(fn ($s) => [
            'id' => $s->id, 'name' => $s->name, 'slug' => $s->slug, 'icon' => $s->icon, 'description' => $s->description,
            'questions_count' => $s->questions_count,
            'topics' => $s->topics->map(fn ($t) => ['id' => $t->id, 'name' => $t->name, 'slug' => $t->slug, 'questions_count' => $t->questions_count])->values(),
        ])]);
    }

    public function subject(string $slug): JsonResponse
    {
        $s = Subject::query()->where('slug', $slug)->firstOrFail();
        $s->load(['topics' => fn ($q) => $q->withCount(['questions' => fn ($q) => $q->published()])]);

        return response()->json(['data' => [
            'id' => $s->id, 'name' => $s->name, 'slug' => $s->slug, 'icon' => $s->icon, 'description' => $s->description,
            'topics' => $s->topics->map(fn ($t) => ['id' => $t->id, 'name' => $t->name, 'slug' => $t->slug, 'description' => $t->description, 'questions_count' => $t->questions_count])->values(),
        ]]);
    }

    /** Public sample: a few questions of a topic without answers (for SEO / preview pages). */
    public function topicPreview(string $slug, Request $request): JsonResponse
    {
        $topic = Topic::query()->with('subject')->where('slug', $slug)->firstOrFail();
        $questions = $topic->questions()->published()->with(['subject', 'topic'])->orderBy('id')->limit(5)->get();

        return response()->json(['data' => [
            'topic' => ['id' => $topic->id, 'name' => $topic->name, 'slug' => $topic->slug, 'subject' => ['name' => $topic->subject->name, 'slug' => $topic->subject->slug]],
            'questions_count' => $topic->questions()->published()->count(),
            'sample' => $questions->map(fn ($q) => Present::question($q)),
        ]]);
    }
}
