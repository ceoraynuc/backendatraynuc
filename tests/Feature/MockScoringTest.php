<?php

namespace Tests\Feature;

use App\Models\Attempt;
use App\Models\Event;
use App\Models\Question;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsContent;
use Tests\TestCase;

class MockScoringTest extends TestCase
{
    use BuildsContent, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->plans();
    }

    public function test_mock_builder_follows_pattern_and_reports_shortfall(): void
    {
        ['subject' => $s] = $this->bank(2, 6); // 12 questions
        $test = $this->entryTestWith($s, 20);
        $mock = $this->mockFor($test);
        $this->assertSame(12, $mock->questions()->count());
        $this->assertSame($test->sections->first()->id, $mock->questions()->first()->pivot->test_section_id);
    }

    public function test_mock_hides_answers_and_scores_with_negative_marking(): void
    {
        ['subject' => $s] = $this->bank(2, 5);
        $test = $this->entryTestWith($s, 10, 4, 1); // +4 / -1
        $mock = $this->mockFor($test);
        $user = $this->student();

        $data = $this->actingAs($user)->postJson("/api/v1/mocks/{$mock->slug}/start")->assertCreated()->json('data');
        $this->assertSame('mock', $data['mode']);
        $this->assertNotNull($data['expires_at']);
        $this->assertArrayNotHasKey('correct_option', $data['items'][0]['question']);

        // 6 correct, 3 wrong, 1 skipped -> 6*4 - 3*1 = 21 / 40
        foreach ($data['items'] as $i => $item) {
            $q = Question::query()->find($item['question']['id']);
            if ($i === 9) {
                continue;
            }
            $opt = $i < 6 ? $q->correct_option : collect(['A', 'B', 'C', 'D'])->first(fn ($k) => $k !== $q->correct_option);
            $res = $this->postJson("/api/v1/attempts/{$data['id']}/answers", ['question_id' => $q->id, 'selected_option' => $opt])->assertOk();
            $this->assertNull($res->json('data.feedback'), 'no feedback during a mock');
        }
        // Answers can be changed during a mock
        $q0 = Question::query()->find($data['items'][0]['question']['id']);
        $this->postJson("/api/v1/attempts/{$data['id']}/answers", ['question_id' => $q0->id, 'selected_option' => $q0->correct_option, 'flagged' => true])->assertOk();

        $mid = $this->getJson("/api/v1/attempts/{$data['id']}")->json('data');
        $this->assertArrayNotHasKey('correct_option', $mid['items'][0]['question']);
        $this->assertNull($mid['items'][0]['is_correct']);

        $result = $this->postJson("/api/v1/attempts/{$data['id']}/submit")->assertOk()->json('data');
        $this->assertSame(6, $result['correct_count']);
        $this->assertSame(3, $result['wrong_count']);
        $this->assertSame(1, $result['skipped_count']);
        $this->assertEquals(21, $result['score']);
        $this->assertEquals(40, $result['max_score']);
        $this->assertEquals(100, $result['percentile']); // first attempt
        $this->assertArrayHasKey('correct_option', $result['items'][0]['question'], 'review shows answers after submit');
        $this->assertDatabaseCount('user_topic_stats', 2);
    }

    public function test_percentile_among_other_students(): void
    {
        ['subject' => $s] = $this->bank(1, 4);
        $mock = $this->mockFor($this->entryTestWith($s, 4, 1, 0));
        foreach ([1, 2, 3] as $score) {
            Attempt::query()->create(['user_id' => $this->student()->id, 'mode' => 'mock', 'mock_id' => $mock->id, 'status' => 'submitted',
                'started_at' => now(), 'submitted_at' => now(), 'score' => $score, 'max_score' => 4]);
        }
        $user = $this->student();
        $data = $this->actingAs($user)->postJson("/api/v1/mocks/{$mock->slug}/start")->json('data');
        foreach ($data['items'] as $item) {
            $q = Question::query()->find($item['question']['id']);
            $this->postJson("/api/v1/attempts/{$data['id']}/answers", ['question_id' => $q->id, 'selected_option' => $q->correct_option]);
        }
        $res = $this->postJson("/api/v1/attempts/{$data['id']}/submit")->json('data');
        $this->assertEquals(4, $res['score']);
        $this->assertEquals(87.5, $res['percentile']); // (3 below + 0.5) / 4
    }

    public function test_expired_mock_is_auto_submitted(): void
    {
        ['subject' => $s] = $this->bank(1, 3);
        $mock = $this->mockFor($this->entryTestWith($s, 3), minutes: 10);
        $user = $this->student();
        $data = $this->actingAs($user)->postJson("/api/v1/mocks/{$mock->slug}/start")->json('data');
        $this->travel(11)->minutes();
        $this->postJson("/api/v1/attempts/{$data['id']}/answers", ['question_id' => $data['items'][0]['question']['id'], 'selected_option' => 'A'])
            ->assertStatus(422)->assertJsonPath('error.code', 'time_up');
        $this->assertSame('submitted', Attempt::query()->find($data['id'])->status);
    }

    public function test_pro_mock_requires_pro(): void
    {
        ['subject' => $s] = $this->bank(1, 3);
        $mock = $this->mockFor($this->entryTestWith($s, 3), pro: true);
        $user = $this->student();
        $this->actingAs($user)->getJson('/api/v1/mocks')->assertOk()->assertJsonPath('data.0.locked', true);
        $this->postJson("/api/v1/mocks/{$mock->slug}/start")->assertStatus(402)->assertJsonPath('error.code', 'pro_required');
        $this->makePro($user);
        $this->postJson("/api/v1/mocks/{$mock->slug}/start")->assertCreated();
    }

    public function test_event_registration_live_attempt_and_leaderboard(): void
    {
        ['subject' => $s] = $this->bank(1, 4);
        $test = $this->entryTestWith($s, 4, 1, 0);
        $paper = $this->mockFor($test);
        $event = Event::query()->create([
            'type' => 'mockathon', 'title' => 'Test Mockathon', 'slug' => 'test-mockathon', 'entry_test_id' => $test->id, 'mock_id' => $paper->id,
            'registration_opens_at' => now()->subDay(), 'starts_at' => now()->addHour(), 'ends_at' => now()->addHours(3), 'duration_minutes' => 30,
        ]);
        $user = $this->student(['name' => 'Sana Iqbal']);
        $this->actingAs($user)->postJson('/api/v1/events/test-mockathon/register')->assertCreated();
        $this->postJson('/api/v1/events/test-mockathon/start')->assertStatus(422)->assertJsonPath('error.code', 'event_not_live');
        // The paper must stay hidden until the event is over.
        $this->getJson('/api/v1/events/test-mockathon')->assertOk()->assertJsonPath('data.replay_mock', null);

        $this->travel(2)->hours();
        $data = $this->postJson('/api/v1/events/test-mockathon/start')->assertCreated()->json('data');
        $this->assertSame('event', $data['mode']);
        foreach ($data['items'] as $item) {
            $q = Question::query()->find($item['question']['id']);
            $this->postJson("/api/v1/attempts/{$data['id']}/answers", ['question_id' => $q->id, 'selected_option' => $q->correct_option]);
        }
        $this->postJson("/api/v1/attempts/{$data['id']}/submit")->assertOk();
        $this->getJson('/api/v1/events/test-mockathon/leaderboard')->assertOk()
            ->assertJsonPath('data.rows.0.rank', 1)->assertJsonPath('data.rows.0.name', 'Sana')->assertJsonPath('data.rows.0.is_me', true);
        $this->getJson('/api/v1/events/test-mockathon')->assertJsonPath('data.replay_mock', null);

        // After the event ends, its paper can be replayed as a normal mock.
        $this->travel(2)->hours();
        $this->getJson('/api/v1/events/test-mockathon')->assertOk()->assertJsonPath('data.replay_mock.slug', $paper->slug);
    }
}
