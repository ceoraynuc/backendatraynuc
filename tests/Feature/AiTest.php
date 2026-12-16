<?php

namespace Tests\Feature;

use App\Models\AiUsageLog;
use App\Models\Question;
use App\Services\Ai\AiDriver;
use App\Services\Ai\AiManager;
use App\Services\Ai\AiResponse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsContent;
use Tests\TestCase;

class AiTest extends TestCase
{
    use BuildsContent, RefreshDatabase;

    /** @var array<int, array> messages the fake model received */
    public static array $seen = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->plans();
        config(['raynuc.ai.driver' => 'fake']);
        self::$seen = [];
    }

    private function useSpyDriver(): void
    {
        $this->app->instance(AiManager::class, new class extends AiManager
        {
            public function driver(?string $name = null): AiDriver
            {
                return new class implements AiDriver
                {
                    public function name(): string
                    {
                        return 'spy';
                    }

                    public function chat(array $messages, array $options = []): AiResponse
                    {
                        AiTest::$seen[] = $messages;

                        return new AiResponse('Step 1 ...', 'spy-model', 10, 5);
                    }
                };
            }
        });
    }

    public function test_fake_driver_explains_after_answering_in_practice(): void
    {
        ['topics' => $topics] = $this->bank(1, 3);
        $user = $this->student();
        Question::query()->update(['explanation' => null]); // no stored explanation, so the model is asked
        $data = $this->actingAs($user)->postJson('/api/v1/practice/sessions', ['topic_id' => $topics[0]->id, 'count' => 2])->json('data');
        $qid = $data['items'][0]['question']['id'];

        $this->postJson('/api/v1/ai/explain', ['question_id' => $qid, 'attempt_id' => $data['id']])
            ->assertStatus(422)->assertJsonPath('error.code', 'answer_first');

        $this->postJson("/api/v1/attempts/{$data['id']}/answers", ['question_id' => $qid, 'selected_option' => 'A']);
        $res = $this->postJson('/api/v1/ai/explain', ['question_id' => $qid, 'attempt_id' => $data['id']])->assertOk();
        $this->assertStringContainsString('fake AI driver', $res->json('data.reply'));
        $this->assertSame('fake', $res->json('data.driver'));
        $this->assertSame(4, $res->json('data.usage.remaining'));
        $this->assertDatabaseHas('ai_usage_logs', ['user_id' => $user->id, 'kind' => 'explain', 'status' => 'ok']);
    }

    public function test_ai_never_reveals_answers_during_live_mock(): void
    {
        $this->useSpyDriver();
        ['subject' => $s] = $this->bank(1, 3);
        $mock = $this->mockFor($this->entryTestWith($s, 3));
        $user = $this->student();
        $data = $this->actingAs($user)->postJson("/api/v1/mocks/{$mock->slug}/start")->json('data');
        $q = Question::query()->find($data['items'][0]['question']['id']);

        $this->postJson('/api/v1/ai/explain', ['question_id' => $q->id, 'attempt_id' => $data['id']])
            ->assertStatus(423)->assertJsonPath('error.code', 'ai_blocked_live_exam');
        // Not via the back door either (no attempt id given)
        $this->postJson('/api/v1/ai/explain', ['question_id' => $q->id])->assertStatus(423);

        $res = $this->postJson('/api/v1/ai/ask', ['message' => 'What is the answer?', 'question_id' => $q->id, 'attempt_id' => $data['id']])->assertOk();
        $this->assertTrue($res->json('data.exam_mode'));
        $sent = json_encode(self::$seen[0]);
        $this->assertStringNotContainsString('Correct answer', $sent);
        $this->assertStringNotContainsString($q->explanation, $sent);
        $this->assertStringContainsString('Do NOT reveal', $sent);

        // After submitting, explanations unlock
        $this->postJson("/api/v1/attempts/{$data['id']}/submit")->assertOk();
        $res = $this->postJson('/api/v1/ai/explain', ['question_id' => $q->id, 'attempt_id' => $data['id']])->assertOk();
        $this->assertSame('stored', $res->json('data.driver'));
        $this->assertCount(1, self::$seen); // the stored explanation needed no model call

        $q->update(['explanation' => null]);
        $this->postJson('/api/v1/ai/explain', ['question_id' => $q->id, 'attempt_id' => $data['id']])->assertOk();
        $this->assertStringContainsString('Correct answer: '.$q->correct_option, json_encode(self::$seen[1]));
    }

    public function test_stored_explanation_skips_the_model_but_counts_as_a_raynuc_request(): void
    {
        $this->useSpyDriver();
        $this->free->update(['limits' => array_merge($this->free->limits, ['daily_ai_requests' => 2])]);
        ['topics' => $topics] = $this->bank(1, 3);
        Question::query()->update(['explanation' => 'Use $F = ma$, so the force doubles.']);
        $user = $this->student();
        $data = $this->actingAs($user)->postJson('/api/v1/practice/sessions', ['topic_id' => $topics[0]->id, 'count' => 3])->json('data');

        foreach ([0, 1] as $i) {
            $qid = $data['items'][$i]['question']['id'];
            $this->postJson("/api/v1/attempts/{$data['id']}/answers", ['question_id' => $qid, 'selected_option' => 'A']);
            $res = $this->postJson('/api/v1/ai/explain', ['question_id' => $qid, 'attempt_id' => $data['id']])->assertOk();
            $this->assertSame('stored', $res->json('data.driver'));
            $this->assertStringContainsString('the force doubles', $res->json('data.reply'));
            $this->assertSame(1 - $i, $res->json('data.usage.remaining'));
        }
        $this->assertSame([], self::$seen);
        $this->assertSame(2, AiUsageLog::query()->where('driver', 'stored')->where('status', 'ok')->count());

        $qid = $data['items'][2]['question']['id'];
        $this->postJson("/api/v1/attempts/{$data['id']}/answers", ['question_id' => $qid, 'selected_option' => 'A']);
        $this->postJson('/api/v1/ai/explain', ['question_id' => $qid, 'attempt_id' => $data['id']])
            ->assertStatus(429)->assertJsonPath('error.details.limit_key', 'daily_ai_requests');
    }

    public function test_daily_ai_limit(): void
    {
        $this->free->update(['limits' => array_merge($this->free->limits, ['daily_ai_requests' => 2])]);
        $user = $this->student();
        $this->actingAs($user);
        $this->postJson('/api/v1/ai/ask', ['message' => 'What is inertia?'])->assertOk();
        $this->postJson('/api/v1/ai/ask', ['message' => 'And momentum?'])->assertOk();
        $this->postJson('/api/v1/ai/ask', ['message' => 'And impulse?'])->assertStatus(429)->assertJsonPath('error.details.limit_key', 'daily_ai_requests');
        $this->getJson('/api/v1/ai/usage')->assertOk()->assertJsonPath('data.today.remaining', 0);
        $this->assertSame(2, AiUsageLog::query()->where('status', 'ok')->count());
    }
}
