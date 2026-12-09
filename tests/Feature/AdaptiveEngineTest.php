<?php

namespace Tests\Feature;

use App\Models\Question;
use App\Models\UserTopicStat;
use App\Services\AdaptiveEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsContent;
use Tests\TestCase;

class AdaptiveEngineTest extends TestCase
{
    use BuildsContent, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->plans();
    }

    public function test_weak_topics_get_more_weight(): void
    {
        ['topics' => [$weak, $strong, $new]] = $this->bank(3, 15);
        $user = $this->student();
        UserTopicStat::query()->create(['user_id' => $user->id, 'topic_id' => $weak->id, 'attempted' => 20, 'correct' => 4, 'mastery' => 0.2, 'last_attempted_at' => now()]);
        UserTopicStat::query()->create(['user_id' => $user->id, 'topic_id' => $strong->id, 'attempted' => 20, 'correct' => 19, 'mastery' => 0.95, 'last_attempted_at' => now()]);

        $w = app(AdaptiveEngine::class)->topicWeights($user, collect([$weak->id, $strong->id, $new->id]));
        $this->assertGreaterThan($w[$new->id], $w[$weak->id]);
        $this->assertGreaterThan($w[$strong->id], $w[$new->id]);
    }

    public function test_selection_is_biased_toward_weak_topics(): void
    {
        ['topics' => [$weak, $strong]] = $this->bank(2, 40);
        $user = $this->student();
        UserTopicStat::query()->create(['user_id' => $user->id, 'topic_id' => $weak->id, 'attempted' => 30, 'correct' => 6, 'mastery' => 0.15, 'last_attempted_at' => now()]);
        UserTopicStat::query()->create(['user_id' => $user->id, 'topic_id' => $strong->id, 'attempted' => 30, 'correct' => 29, 'mastery' => 0.97, 'last_attempted_at' => now()]);

        mt_srand(7);
        $picked = app(AdaptiveEngine::class)->select($user, 30);
        $this->assertCount(30, $picked);
        $this->assertCount(30, $picked->unique('id'));
        $fromWeak = $picked->where('topic_id', $weak->id)->count();
        $this->assertGreaterThan(20, $fromWeak, "expected most questions from the weak topic, got $fromWeak/30");
    }

    public function test_record_updates_mastery_both_ways(): void
    {
        ['topics' => [$topic]] = $this->bank(1, 2);
        $user = $this->student();
        $q = Question::query()->first();
        $engine = app(AdaptiveEngine::class);

        $engine->record($user, $q, true, 20);
        $m1 = UserTopicStat::query()->first()->mastery;
        $this->assertGreaterThan(0.5, $m1);
        $engine->record($user, $q, false, 20);
        $this->assertLessThan($m1, UserTopicStat::query()->first()->mastery);
        $this->assertSame(2, $q->fresh()->times_answered);
    }

    public function test_adaptive_session_endpoint_and_daily_limit(): void
    {
        $this->bank(3, 10);
        $user = $this->student();
        $this->actingAs($user)->postJson('/api/v1/adaptive/sessions', ['count' => 10])->assertCreated()
            ->assertJsonPath('data.mode', 'adaptive')->assertJsonCount(10, 'data.items');
        // Free plan: 1 adaptive test per day
        $this->postJson('/api/v1/adaptive/sessions', ['count' => 10])->assertStatus(429)->assertJsonPath('error.code', 'plan_limit_reached');

        $this->makePro($user);
        $this->postJson('/api/v1/adaptive/sessions', ['count' => 10])->assertCreated();
    }

    public function test_study_next_recommends_weak_topics(): void
    {
        ['topics' => [$weak]] = $this->bank(2, 5);
        $user = $this->student();
        UserTopicStat::query()->create(['user_id' => $user->id, 'topic_id' => $weak->id, 'attempted' => 10, 'correct' => 2, 'mastery' => 0.2, 'last_attempted_at' => now()]);
        $this->actingAs($user)->getJson('/api/v1/analytics/study-next')->assertOk()
            ->assertJsonPath('data.reason', 'weak_topics')->assertJsonPath('data.items.0.topic.id', $weak->id);
        $this->getJson('/api/v1/analytics/overview')->assertOk()->assertJsonPath('data.weak_topics.0.topic_id', $weak->id);
    }
}
