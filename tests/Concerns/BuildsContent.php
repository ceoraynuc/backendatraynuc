<?php

namespace Tests\Concerns;

use App\Models\EntryTest;
use App\Models\Mock;
use App\Models\Plan;
use App\Models\Question;
use App\Models\Subject;
use App\Models\Topic;
use App\Models\User;
use App\Services\MockBuilder;

trait BuildsContent
{
    protected Plan $free;

    protected Plan $pro;

    protected function plans(): void
    {
        $this->free = Plan::factory()->create();
        $this->pro = Plan::factory()->pro()->create();
    }

    /** @return array{subject: Subject, topics: array<Topic>} */
    protected function bank(int $topics = 3, int $perTopic = 10, string $subjectName = 'Physics'): array
    {
        $subject = Subject::factory()->create(['name' => $subjectName, 'slug' => strtolower($subjectName).'-'.uniqid()]);
        $made = [];
        for ($i = 0; $i < $topics; $i++) {
            $topic = Topic::factory()->create(['subject_id' => $subject->id]);
            Question::factory()->count($perTopic)->create(['topic_id' => $topic->id, 'subject_id' => $subject->id]);
            $made[] = $topic;
        }

        return ['subject' => $subject, 'topics' => $made];
    }

    protected function entryTestWith(Subject $subject, int $mcqs = 10, float $plus = 1, float $minus = 0.25): EntryTest
    {
        $test = EntryTest::factory()->create(['total_mcqs' => $mcqs, 'marks_per_correct' => $plus, 'negative_marking' => $minus]);
        $test->sections()->create(['name' => $subject->name, 'subject_id' => $subject->id, 'mcq_count' => $mcqs]);

        return $test;
    }

    protected function mockFor(EntryTest $test, bool $pro = false, int $minutes = 30): Mock
    {
        $mock = Mock::query()->create([
            'entry_test_id' => $test->id, 'title' => 'Mock '.uniqid(), 'slug' => 'mock-'.uniqid(),
            'duration_minutes' => $minutes, 'is_pro' => $pro,
        ]);
        app(MockBuilder::class)->build($mock);

        return $mock;
    }

    protected function student(array $attrs = []): User
    {
        return User::factory()->create($attrs);
    }

    protected function makePro(User $user): void
    {
        $user->subscriptions()->create(['plan_id' => $this->pro->id, 'status' => 'active', 'starts_at' => now(), 'ends_at' => now()->addDays(30)]);
    }
}
