<?php

namespace Tests\Feature;

use App\Models\PlannerBlock;
use App\Models\Subject;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\BuildsContent;
use Tests\TestCase;

/** Day planner (contract: raynuclearning docs/planner-api.md). 14 Dec 2026 is a Monday. */
class PlannerTest extends TestCase
{
    use BuildsContent, RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-14 10:00:00');
        $this->user = $this->student();
    }

    private function make(array $attrs = [], ?User $as = null): array
    {
        return $this->actingAs($as ?? $this->user)->postJson('/api/v1/planner/blocks', $attrs + [
            'title' => 'Physics: kinematics', 'type' => 'study', 'start_date' => '2026-12-14',
            'start_time' => '16:00', 'end_time' => '17:00',
        ])->assertCreated()->json('data');
    }

    private function dates(string $from, string $to): array
    {
        return collect($this->actingAs($this->user)->getJson("/api/v1/planner/blocks?from=$from&to=$to")->assertOk()->json('data'))
            ->pluck('date')->all();
    }

    public function test_crud_and_block_shape(): void
    {
        $subject = Subject::factory()->create(['name' => 'Physics']);
        $topic = Topic::factory()->create(['subject_id' => $subject->id, 'name' => 'Kinematics']);

        $block = $this->make([
            'subject_id' => $subject->id, 'topic_id' => $topic->id, 'description' => 'Ch 3 exercises',
            'color' => 'blue', 'reminder_minutes' => 10,
        ]);
        $this->assertSame([
            'id', 'title', 'type', 'start_date', 'start_time', 'end_time', 'subject', 'topic', 'description', 'color',
            'repeat', 'repeat_days', 'repeat_until', 'reminder_minutes', 'created_at',
        ], array_keys($block));
        $this->assertSame(['id' => $subject->id, 'name' => 'Physics'], $block['subject']);
        $this->assertSame(['id' => $topic->id, 'name' => 'Kinematics'], $block['topic']);
        $this->assertSame('none', $block['repeat']);
        $this->assertSame([], $block['repeat_days']);
        $this->assertSame('2026-12-14', $block['start_date']);
        $this->assertSame('16:00', $block['start_time']);

        $this->getJson('/api/v1/planner/blocks?from=2026-12-14&to=2026-12-14')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $block['id'])
            ->assertJsonPath('data.0.date', '2026-12-14')
            ->assertJsonPath('data.0.status', 'planned')
            ->assertJsonPath('data.0.minutes', 60)
            ->assertJsonPath('data.0.topic.name', 'Kinematics');

        $this->putJson("/api/v1/planner/blocks/{$block['id']}", ['title' => 'Revise', 'end_time' => '17:30', 'topic_id' => null])
            ->assertOk()->assertJsonPath('data.title', 'Revise')->assertJsonPath('data.end_time', '17:30')
            ->assertJsonPath('data.topic', null)->assertJsonPath('data.subject.id', $subject->id);

        $this->deleteJson("/api/v1/planner/blocks/{$block['id']}")->assertNoContent();
        $this->assertDatabaseCount('planner_blocks', 0);
    }

    public function test_sorted_by_date_then_start_time(): void
    {
        $this->make(['title' => 'B', 'start_date' => '2026-12-15', 'start_time' => '08:00', 'end_time' => '09:00']);
        $this->make(['title' => 'C', 'start_time' => '18:00', 'end_time' => '19:00']);
        $this->make(['title' => 'A', 'start_time' => '07:00', 'end_time' => '07:30']);

        $titles = collect($this->getJson('/api/v1/planner/blocks?from=2026-12-14&to=2026-12-20')->json('data'))->pluck('title')->all();
        $this->assertSame(['A', 'C', 'B'], $titles);
    }

    public function test_recurrence_expansion(): void
    {
        $this->make(['title' => 'once', 'start_date' => '2026-12-15']);
        $this->assertSame(['2026-12-15'], $this->dates('2026-12-14', '2026-12-20'));
        PlannerBlock::query()->delete();

        $this->make(['repeat' => 'daily', 'start_date' => '2026-12-16']);
        $this->assertSame(['2026-12-16', '2026-12-17', '2026-12-18', '2026-12-19', '2026-12-20'], $this->dates('2026-12-14', '2026-12-20'));
        PlannerBlock::query()->delete();

        $this->make(['repeat' => 'weekdays']);
        $this->assertSame(['2026-12-14', '2026-12-15', '2026-12-16', '2026-12-17', '2026-12-18', '2026-12-21'], $this->dates('2026-12-13', '2026-12-21'));
        PlannerBlock::query()->delete();

        // custom: Sunday (0) and Wednesday (3); repeat_days ignored for non-custom
        $b = $this->make(['repeat' => 'custom', 'repeat_days' => [3, 0, 3]]);
        $this->assertSame([0, 3], $b['repeat_days']);
        $this->assertSame(['2026-12-16', '2026-12-20', '2026-12-23', '2026-12-27'], $this->dates('2026-12-01', '2026-12-27'));
        PlannerBlock::query()->delete();

        $b = $this->make(['repeat' => 'daily', 'repeat_days' => [1, 2], 'repeat_until' => '2026-12-16']);
        $this->assertSame([], $b['repeat_days']);
        $this->assertSame('2026-12-16', $b['repeat_until']);
        $this->assertSame(['2026-12-14', '2026-12-15', '2026-12-16'], $this->dates('2026-12-14', '2026-12-20'));
    }

    public function test_delete_with_date_skips_one_occurrence(): void
    {
        $b = $this->make(['repeat' => 'daily']);
        $this->actingAs($this->user)->postJson("/api/v1/planner/blocks/{$b['id']}/status", ['date' => '2026-12-15', 'status' => 'done'])->assertOk();

        $this->deleteJson("/api/v1/planner/blocks/{$b['id']}?date=2026-12-15")->assertNoContent();
        $this->assertSame(['2026-12-14', '2026-12-16', '2026-12-17'], $this->dates('2026-12-14', '2026-12-17'));
        $this->assertDatabaseCount('planner_blocks', 1);
        $this->assertDatabaseCount('planner_block_statuses', 0);

        $this->postJson("/api/v1/planner/blocks/{$b['id']}/status", ['date' => '2026-12-15', 'status' => 'done'])
            ->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');

        // ?date on a one-off block deletes it
        $once = $this->make(['start_date' => '2026-12-20']);
        $this->deleteJson("/api/v1/planner/blocks/{$once['id']}?date=2026-12-20")->assertNoContent();
        $this->assertDatabaseMissing('planner_blocks', ['id' => $once['id']]);
    }

    public function test_status_done_skipped_and_back_to_planned(): void
    {
        $b = $this->make(['repeat' => 'daily']);
        $this->postJson("/api/v1/planner/blocks/{$b['id']}/status", ['date' => '2026-12-15', 'status' => 'done'])
            ->assertOk()->assertExactJson(['data' => ['block_id' => $b['id'], 'date' => '2026-12-15', 'status' => 'done']]);
        $this->postJson("/api/v1/planner/blocks/{$b['id']}/status", ['date' => '2026-12-16', 'status' => 'skipped'])->assertOk();

        $statuses = collect($this->getJson('/api/v1/planner/blocks?from=2026-12-14&to=2026-12-16')->json('data'))->pluck('status', 'date')->all();
        $this->assertSame(['2026-12-14' => 'planned', '2026-12-15' => 'done', '2026-12-16' => 'skipped'], $statuses);

        $this->postJson("/api/v1/planner/blocks/{$b['id']}/status", ['date' => '2026-12-15', 'status' => 'planned'])->assertOk();
        $this->getJson('/api/v1/planner/blocks?from=2026-12-15&to=2026-12-15')->assertJsonPath('data.0.status', 'planned');

        $this->postJson("/api/v1/planner/blocks/{$b['id']}/status", ['date' => '2026-12-13', 'status' => 'done'])->assertStatus(422); // before start
        $this->postJson("/api/v1/planner/blocks/{$b['id']}/status", ['date' => '2026-12-15', 'status' => 'finished'])
            ->assertStatus(422)->assertJsonValidationErrors('status', 'error.details.fields');
    }

    public function test_copy_day_copies_only_one_off_blocks(): void
    {
        $this->make(['title' => 'one']);
        $this->make(['title' => 'two', 'start_time' => '18:00', 'end_time' => '18:30']);
        $this->make(['title' => 'daily', 'repeat' => 'daily']);
        $this->make(['title' => 'other day', 'start_date' => '2026-12-15']);

        $this->postJson('/api/v1/planner/copy', ['from_date' => '2026-12-14', 'to_date' => '2026-12-17'])
            ->assertOk()->assertExactJson(['data' => ['copied' => 2]]);
        $titles = collect($this->getJson('/api/v1/planner/blocks?from=2026-12-17&to=2026-12-17')->json('data'))->pluck('title')->all();
        $this->assertSame(['daily', 'one', 'two'], $titles);

        $this->postJson('/api/v1/planner/copy', ['from_date' => '2026-12-14', 'to_date' => '2026-12-14'])->assertStatus(422);
    }

    public function test_stats_exclude_breaks_from_minutes(): void
    {
        $study = $this->make(['start_time' => '16:00', 'end_time' => '17:30']);           // 90
        $brk = $this->make(['type' => 'break', 'start_time' => '17:30', 'end_time' => '18:00']); // 30, not study
        $this->make(['type' => 'practice', 'start_date' => '2026-12-15', 'start_time' => '09:00', 'end_time' => '09:45']); // 45
        $this->postJson("/api/v1/planner/blocks/{$study['id']}/status", ['date' => '2026-12-14', 'status' => 'done'])->assertOk();
        $this->postJson("/api/v1/planner/blocks/{$brk['id']}/status", ['date' => '2026-12-14', 'status' => 'done'])->assertOk();

        $res = $this->getJson('/api/v1/planner/stats?from=2026-12-14&to=2026-12-16')->assertOk();
        $res->assertJsonPath('data.planned_minutes', 135)
            ->assertJsonPath('data.done_minutes', 90)
            ->assertJsonPath('data.blocks', 3)
            ->assertJsonPath('data.done_blocks', 2)
            ->assertJsonCount(3, 'data.days')
            ->assertJsonPath('data.days.0', ['date' => '2026-12-14', 'planned_minutes' => 90, 'done_minutes' => 90, 'blocks' => 2, 'done_blocks' => 2])
            ->assertJsonPath('data.days.1', ['date' => '2026-12-15', 'planned_minutes' => 45, 'done_minutes' => 0, 'blocks' => 1, 'done_blocks' => 0])
            ->assertJsonPath('data.days.2.blocks', 0);
    }

    public function test_range_defaults_and_limits(): void
    {
        $this->make(['repeat' => 'daily', 'start_date' => '2026-12-01']);
        $this->assertCount(7, $this->actingAs($this->user)->getJson('/api/v1/planner/blocks')->assertOk()->json('data')); // current Mon–Sun
        $this->getJson('/api/v1/planner/blocks')->assertJsonPath('data.0.date', '2026-12-14');

        $this->getJson('/api/v1/planner/blocks?from=2026-12-01&to=2027-01-31')->assertOk(); // 61 days apart
        $this->getJson('/api/v1/planner/blocks?from=2026-12-01&to=2027-02-15')
            ->assertStatus(422)->assertJsonPath('error.code', 'validation_failed')->assertJsonValidationErrors('to', 'error.details.fields');
        $this->getJson('/api/v1/planner/stats?from=2026-12-10&to=2026-12-01')->assertStatus(422);
        $this->getJson('/api/v1/planner/blocks?from=14-12-2026')->assertStatus(422);
    }

    public function test_validation_errors(): void
    {
        $physics = Subject::factory()->create();
        $chem = Subject::factory()->create();
        $topic = Topic::factory()->create(['subject_id' => $chem->id]);
        $base = ['title' => 'X', 'type' => 'study', 'start_date' => '2026-12-14', 'start_time' => '16:00', 'end_time' => '17:00'];
        $post = fn (array $body) => $this->actingAs($this->user)->postJson('/api/v1/planner/blocks', $body);

        $post([])->assertStatus(422)->assertJsonValidationErrors(['title', 'type', 'start_date', 'start_time', 'end_time'], 'error.details.fields');
        $post(['end_time' => '15:00'] + $base)->assertStatus(422)->assertJsonValidationErrors('end_time', 'error.details.fields');
        $post(['end_time' => '16:00'] + $base)->assertStatus(422)->assertJsonValidationErrors('end_time', 'error.details.fields');
        $post(['subject_id' => $physics->id, 'topic_id' => $topic->id] + $base)->assertStatus(422)->assertJsonValidationErrors('topic_id', 'error.details.fields');
        $post(['repeat' => 'custom'] + $base)->assertStatus(422)->assertJsonValidationErrors('repeat_days', 'error.details.fields');
        $post(['repeat' => 'custom', 'repeat_days' => [7]] + $base)->assertStatus(422)->assertJsonValidationErrors('repeat_days.0', 'error.details.fields');
        $post(['repeat' => 'daily', 'repeat_until' => '2026-12-01'] + $base)->assertStatus(422)->assertJsonValidationErrors('repeat_until', 'error.details.fields');
        $post(['type' => 'nap'] + $base)->assertStatus(422)->assertJsonValidationErrors('type', 'error.details.fields');
        $post(['color' => 'magenta'] + $base)->assertStatus(422)->assertJsonValidationErrors('color', 'error.details.fields');
        $post(['reminder_minutes' => 300] + $base)->assertStatus(422)->assertJsonValidationErrors('reminder_minutes', 'error.details.fields');
        $post(['title' => str_repeat('a', 121)] + $base)->assertStatus(422)->assertJsonValidationErrors('title', 'error.details.fields');
        $post(['start_time' => '4pm'] + $base)->assertStatus(422)->assertJsonValidationErrors('start_time', 'error.details.fields');

        // topic alone: subject is filled in from the topic
        $post(['topic_id' => $topic->id] + $base)->assertCreated()->assertJsonPath('data.subject.id', $chem->id);

        // update is checked against the stored values
        $id = $post($base)->json('data.id');
        $this->putJson("/api/v1/planner/blocks/$id", ['start_time' => '18:00'])->assertStatus(422)->assertJsonValidationErrors('end_time', 'error.details.fields');
    }

    public function test_students_only_see_and_change_their_own_blocks(): void
    {
        $other = $this->student();
        $theirs = $this->make(['title' => 'secret'], $other);
        $mine = $this->make(['title' => 'mine']);

        $this->actingAs($this->user);
        $this->assertSame([$mine['id']], collect($this->getJson('/api/v1/planner/blocks?from=2026-12-14&to=2026-12-14')->json('data'))->pluck('id')->all());
        $this->putJson("/api/v1/planner/blocks/{$theirs['id']}", ['title' => 'hacked'])->assertNotFound()->assertJsonPath('error.code', 'not_found');
        $this->deleteJson("/api/v1/planner/blocks/{$theirs['id']}")->assertNotFound();
        $this->postJson("/api/v1/planner/blocks/{$theirs['id']}/status", ['date' => '2026-12-14', 'status' => 'done'])->assertNotFound();
        $this->getJson('/api/v1/planner/stats?from=2026-12-14&to=2026-12-14')->assertJsonPath('data.blocks', 1);
        $this->assertDatabaseHas('planner_blocks', ['id' => $theirs['id'], 'title' => 'secret']);
    }

    public function test_guests_get_401(): void
    {
        $this->getJson('/api/v1/planner/blocks')->assertStatus(401)->assertJsonPath('error.code', 'unauthenticated');
        $this->getJson('/api/v1/habits')->assertStatus(401);
    }
}
