<?php

namespace Tests\Feature;

use App\Models\AttemptAnswer;
use App\Models\Question;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsContent;
use Tests\TestCase;

class PracticeTest extends TestCase
{
    use BuildsContent, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->plans();
    }

    public function test_practice_session_gives_instant_feedback_and_updates_stats(): void
    {
        ['topics' => $topics] = $this->bank(2, 8);
        $user = $this->student();

        $res = $this->actingAs($user)->postJson('/api/v1/practice/sessions', ['topic_id' => $topics[0]->id, 'count' => 5])->assertCreated();
        $this->assertCount(5, $res->json('data.items'));
        $this->assertArrayNotHasKey('correct_option', $res->json('data.items.0.question'), 'answers hidden before answering');

        $attemptId = $res->json('data.id');
        $qid = $res->json('data.items.0.question.id');
        $q = Question::query()->find($qid);

        $fb = $this->postJson("/api/v1/attempts/$attemptId/answers", ['question_id' => $qid, 'selected_option' => $q->correct_option, 'time_spent_seconds' => 30])
            ->assertOk()->json('data.feedback');
        $this->assertTrue($fb['is_correct']);
        $this->assertSame($q->correct_option, $fb['correct_option']);

        $this->postJson("/api/v1/attempts/$attemptId/answers", ['question_id' => $qid, 'selected_option' => 'A'])
            ->assertStatus(422)->assertJsonPath('error.code', 'already_answered');

        $this->assertDatabaseHas('user_topic_stats', ['user_id' => $user->id, 'topic_id' => $topics[0]->id, 'attempted' => 1, 'correct' => 1]);
        $this->assertSame(1, $user->fresh()->current_streak);

        $show = $this->getJson("/api/v1/attempts/$attemptId")->assertOk();
        $this->assertSame($q->correct_option, $show->json('data.items.0.question.correct_option'), 'answered question reveals key');
        $this->assertArrayNotHasKey('correct_option', $show->json('data.items.1.question'));

        $this->postJson("/api/v1/attempts/$attemptId/submit")->assertOk()->assertJsonPath('data.status', 'submitted')
            ->assertJsonPath('data.correct_count', 1)->assertJsonPath('data.skipped_count', 4);
    }

    public function test_other_users_cannot_see_an_attempt(): void
    {
        ['topics' => $topics] = $this->bank(1, 5);
        $owner = $this->student();
        $id = $this->actingAs($owner)->postJson('/api/v1/practice/sessions', ['topic_id' => $topics[0]->id])->json('data.id');
        $this->actingAs($this->student())->getJson("/api/v1/attempts/$id")->assertNotFound()->assertJsonPath('error.code', 'not_found');
    }

    public function test_bookmarks_and_error_reports(): void
    {
        ['topics' => $topics] = $this->bank(1, 3);
        $user = $this->student();
        $q = Question::query()->first();
        $this->actingAs($user)->postJson('/api/v1/bookmarks', ['question_id' => $q->id])->assertCreated();
        $this->getJson('/api/v1/bookmarks')->assertOk()->assertJsonCount(1, 'data');
        $this->deleteJson("/api/v1/bookmarks/{$q->id}")->assertNoContent();
        $this->postJson('/api/v1/error-reports', ['question_id' => $q->id, 'reason' => 'typo', 'message' => 'Spelling in option B'])->assertCreated();
        $this->assertDatabaseHas('error_reports', ['question_id' => $q->id, 'status' => 'open']);
    }

    public function test_daily_practice_limit_on_free_plan(): void
    {
        $this->free->update(['limits' => array_merge($this->free->limits, ['daily_practice_questions' => 2])]);
        ['topics' => $topics] = $this->bank(1, 6);
        $user = $this->student();
        $data = $this->actingAs($user)->postJson('/api/v1/practice/sessions', ['topic_id' => $topics[0]->id, 'count' => 3])->json('data');
        foreach (array_slice($data['items'], 0, 2) as $item) {
            $this->postJson("/api/v1/attempts/{$data['id']}/answers", ['question_id' => $item['question']['id'], 'selected_option' => 'A'])->assertOk();
        }
        $this->postJson("/api/v1/attempts/{$data['id']}/answers", ['question_id' => $data['items'][2]['question']['id'], 'selected_option' => 'A'])
            ->assertStatus(429)->assertJsonPath('error.code', 'plan_limit_reached')->assertJsonPath('error.details.limit_key', 'daily_practice_questions');

        $this->makePro($user);
        $this->postJson("/api/v1/attempts/{$data['id']}/answers", ['question_id' => $data['items'][2]['question']['id'], 'selected_option' => 'A'])->assertOk();
        $this->assertSame(3, AttemptAnswer::query()->whereNotNull('answered_at')->count());
    }

    public function test_public_catalog_shows_real_question_count(): void
    {
        $this->bank(2, 7);
        Question::query()->first()->update(['status' => 'draft']);
        $this->getJson('/api/v1/stats')->assertOk()->assertJsonPath('data.questions', 13);
        $this->getJson('/api/v1/subjects')->assertOk()->assertJsonPath('data.0.questions_count', 13);
    }
}
