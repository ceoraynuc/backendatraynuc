<?php

namespace App\Services;

use App\Models\LibraryItem;
use App\Models\Topic;
use App\Models\User;
use App\Models\UserTopicStat;

/** "Study next": for each weak topic, the notes/lectures to read and a practice link. */
class RecommendationService
{
    public function __construct(private AdaptiveEngine $adaptive) {}

    public function studyNext(User $user, int $limit = 5): array
    {
        $weak = $this->adaptive->weakTopics($user, $limit);

        if ($weak->isEmpty()) {
            // Not enough data: suggest topics never attempted, so the engine can learn.
            $seen = UserTopicStat::query()->where('user_id', $user->id)->pluck('topic_id');

            return [
                'reason' => 'not_enough_data',
                'items' => Topic::query()->with('subject')
                    ->whereNotIn('id', $seen)->whereHas('questions')
                    ->inRandomOrder()->limit($limit)->get()
                    ->map(fn ($t) => [
                        'topic' => ['id' => $t->id, 'name' => $t->name, 'slug' => $t->slug],
                        'subject' => ['id' => $t->subject->id, 'name' => $t->subject->name, 'slug' => $t->subject->slug],
                        'accuracy' => null,
                        'attempted' => 0,
                        'why' => 'Not practised yet',
                        'resources' => [],
                        'practice' => ['topic_id' => $t->id, 'count' => 10],
                    ])->values()->all(),
            ];
        }

        $isPro = $user->isPro();

        return [
            'reason' => 'weak_topics',
            'items' => $weak->map(function (UserTopicStat $s) use ($isPro) {
                $resources = LibraryItem::query()->where('is_published', true)
                    ->where(fn ($q) => $q->where('topic_id', $s->topic_id)
                        ->orWhere(fn ($q) => $q->whereNull('topic_id')->where('subject_id', $s->topic->subject_id)))
                    ->orderByRaw('CASE WHEN topic_id IS NULL THEN 1 ELSE 0 END')
                    ->limit(3)->get()
                    ->map(fn (LibraryItem $i) => [
                        'id' => $i->id, 'type' => $i->type, 'title' => $i->title, 'slug' => $i->slug,
                        'access' => $i->access, 'locked' => $i->isPro() && ! $isPro,
                    ])->all();

                return [
                    'topic' => ['id' => $s->topic->id, 'name' => $s->topic->name, 'slug' => $s->topic->slug],
                    'subject' => ['id' => $s->topic->subject->id, 'name' => $s->topic->subject->name, 'slug' => $s->topic->subject->slug],
                    'accuracy' => round($s->accuracy() * 100, 1),
                    'attempted' => $s->attempted,
                    'why' => sprintf('%d%% accuracy over %d questions', round($s->accuracy() * 100), $s->attempted),
                    'resources' => $resources,
                    'practice' => ['topic_id' => $s->topic_id, 'count' => 10],
                ];
            })->all(),
        ];
    }
}
