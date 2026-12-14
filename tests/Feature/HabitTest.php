<?php

namespace Tests\Feature;

use App\Models\Habit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\BuildsContent;
use Tests\TestCase;

/** Habits + check-ins + streaks (contract: raynuclearning docs/planner-api.md). 16 Dec 2026 is a Wednesday. */
class HabitTest extends TestCase
{
    use BuildsContent, RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-16 10:00:00');
        $this->user = $this->student();
    }

    private function habit(array $attrs = [], ?User $as = null): array
    {
        return $this->actingAs($as ?? $this->user)
            ->postJson('/api/v1/habits', $attrs + ['name' => 'Solve MCQs', 'frequency' => 'daily'])
            ->assertCreated()->json('data');
    }

    /** Check in on each date; returns the habit after the last one, as seen on $today. */
    private function checkin(int $id, array $dates, string $today = '2026-12-16', array $extra = []): array
    {
        $data = [];
        foreach ($dates as $date) {
            $data = $this->postJson("/api/v1/habits/$id/checkins", ['date' => $date, 'today' => $today] + $extra)->assertOk()->json('data');
        }

        return $data;
    }

    private function stats(int $id, string $today): array
    {
        return collect($this->getJson("/api/v1/habits?status=all&today=$today")->assertOk()->json('data'))->firstWhere('id', $id)['stats'];
    }

    public function test_crud_and_shape(): void
    {
        $h = $this->habit(['name' => '20 MCQs', 'icon' => 'pen', 'color' => 'green', 'target_count' => 20, 'unit' => 'MCQs', 'time_of_day' => '21:00']);
        $this->assertSame([
            'id', 'name', 'icon', 'color', 'frequency', 'days', 'times_per_week', 'target_count', 'unit', 'time_of_day',
            'status', 'created_at', 'stats', 'recent',
        ], array_keys($h));
        $this->assertSame([
            'current_streak' => 0, 'best_streak' => 0, 'streak_unit' => 'day', 'total_days' => 0, 'today_count' => 0,
            'today_done' => false, 'due_today' => true, 'week_done' => 0,
        ], $h['stats']);
        $this->assertSame('active', $h['status']);
        $this->assertSame([], $h['days']);
        $this->assertNull($h['times_per_week']);
        $this->assertSame(20, $h['target_count']);
        $this->assertSame([], $h['recent']);

        $this->assertSame(1, $this->habit(['name' => 'Sleep by 11'])['target_count']); // default target

        $this->getJson('/api/v1/habits')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.name', '20 MCQs');

        $this->putJson("/api/v1/habits/{$h['id']}", ['frequency' => 'weekly', 'times_per_week' => 3, 'name' => 'Mocks'])
            ->assertOk()->assertJsonPath('data.frequency', 'weekly')->assertJsonPath('data.times_per_week', 3)
            ->assertJsonPath('data.stats.streak_unit', 'week')->assertJsonPath('data.name', 'Mocks');

        $this->checkin($h['id'], ['2026-12-15']);
        $this->deleteJson("/api/v1/habits/{$h['id']}")->assertNoContent();
        $this->assertDatabaseMissing('habits', ['id' => $h['id']]);
        $this->assertDatabaseCount('habit_checkins', 0);
    }

    public function test_checkins_increment_set_and_undo(): void
    {
        $h = $this->habit(['target_count' => 20, 'unit' => 'MCQs']);
        $id = $h['id'];

        $this->postJson("/api/v1/habits/$id/checkins")->assertOk() // default: today, +1
            ->assertJsonPath('data.stats.today_count', 1)->assertJsonPath('data.stats.today_done', false);
        $this->postJson("/api/v1/habits/$id/checkins", ['count' => 9])->assertJsonPath('data.stats.today_count', 10);
        $this->postJson("/api/v1/habits/$id/checkins", ['count' => 10])
            ->assertJsonPath('data.stats.today_count', 20)->assertJsonPath('data.stats.today_done', true)
            ->assertJsonPath('data.stats.current_streak', 1)->assertJsonPath('data.stats.total_days', 1);
        $this->postJson("/api/v1/habits/$id/checkins", ['count' => 5, 'set' => true])
            ->assertJsonPath('data.stats.today_count', 5)->assertJsonPath('data.stats.today_done', false);
        $this->postJson("/api/v1/habits/$id/checkins", ['set' => true])->assertStatus(422)->assertJsonValidationErrors('count', 'error.details.fields');

        $res = $this->postJson("/api/v1/habits/$id/checkins", ['date' => '2026-12-10', 'count' => 25, 'set' => true])->assertOk();
        $res->assertJsonPath('data.recent', [['date' => '2026-12-10', 'count' => 25], ['date' => '2026-12-16', 'count' => 5]]);

        $this->deleteJson("/api/v1/habits/$id/checkins/2026-12-16")->assertOk()
            ->assertJsonPath('data.stats.today_count', 0)->assertJsonPath('data.recent', [['date' => '2026-12-10', 'count' => 25]]);
        $this->postJson("/api/v1/habits/$id/checkins", ['date' => '2026-12-10', 'count' => 0, 'set' => true])->assertJsonPath('data.recent', []);
        $this->assertDatabaseCount('habit_checkins', 0);

        $this->deleteJson("/api/v1/habits/$id/checkins/16-12-2026")->assertStatus(422);
    }

    public function test_daily_streak_and_today_not_done_yet(): void
    {
        $id = $this->habit()['id'];
        $h = $this->checkin($id, ['2026-12-05', '2026-12-06', '2026-12-07', '2026-12-08', '2026-12-13', '2026-12-14', '2026-12-15']);

        $this->assertSame(3, $h['stats']['current_streak']); // today (16th) not done yet: still runs to yesterday
        $this->assertSame(4, $h['stats']['best_streak']);
        $this->assertSame(7, $h['stats']['total_days']);
        $this->assertFalse($h['stats']['today_done']);

        $h = $this->checkin($id, ['2026-12-16']);
        $this->assertSame(4, $h['stats']['current_streak']);
        $this->assertTrue($h['stats']['today_done']);
        $this->assertSame(3, $h['stats']['week_done']); // Mon 14, Tue 15, Wed 16

        // a day passes without a check-in: broken
        $this->assertSame(0, $this->stats($id, '2026-12-18')['current_streak']);
        $this->assertSame(4, $this->stats($id, '2026-12-18')['best_streak']);
    }

    public function test_daily_streak_needs_target_count(): void
    {
        $id = $this->habit(['target_count' => 2])['id'];
        $this->checkin($id, ['2026-12-14', '2026-12-15', '2026-12-15']);
        $s = $this->stats($id, '2026-12-16');
        $this->assertSame(1, $s['current_streak']); // only the 15th reached 2
        $this->assertSame(1, $s['total_days']);
    }

    public function test_days_streak_skips_unscheduled_days(): void
    {
        // Mon, Wed, Fri
        $h = $this->habit(['frequency' => 'days', 'days' => [5, 1, 3]]);
        $this->assertSame([1, 3, 5], $h['days']);
        $id = $h['id'];

        $h = $this->checkin($id, ['2026-12-04', '2026-12-09', '2026-12-11', '2026-12-14']); // Fri 4, Wed 9, Fri 11, Mon 14 (Mon 7 missed)
        $this->assertSame(3, $h['stats']['current_streak']); // Wed 16 not done yet; weekend skipped
        $this->assertSame(3, $h['stats']['best_streak']);
        $this->assertTrue($h['stats']['due_today']);

        $this->assertFalse($this->stats($id, '2026-12-15')['due_today']); // Tuesday
        $this->assertSame(3, $this->stats($id, '2026-12-15')['current_streak']);
        $this->assertSame(0, $this->stats($id, '2026-12-17')['current_streak']); // Wed 16 was missed

        $h = $this->checkin($id, ['2026-12-16']);
        $this->assertSame(4, $h['stats']['current_streak']);
        $this->assertSame(4, $h['stats']['best_streak']);
    }

    public function test_weekly_streak_counts_current_week_only_once_met(): void
    {
        $id = $this->habit(['frequency' => 'weekly', 'times_per_week' => 2, 'days' => [1]])['id'];
        $h = $this->checkin($id, [
            '2026-11-23',                                // week of 23 Nov: 1 day (not met)
            '2026-11-30', '2026-12-06',                  // week of 30 Nov: met
            '2026-12-07', '2026-12-08', '2026-12-13',    // week of 7 Dec: met
            '2026-12-14',                                // this week: 1 of 2
        ]);
        $this->assertSame([], $h['days']);
        $this->assertSame('week', $h['stats']['streak_unit']);
        $this->assertSame(2, $h['stats']['current_streak']);
        $this->assertSame(1, $h['stats']['week_done']);
        $this->assertTrue($h['stats']['due_today']);

        $h = $this->checkin($id, ['2026-12-15']);
        $this->assertSame(3, $h['stats']['current_streak']);
        $this->assertSame(3, $h['stats']['best_streak']);
        $this->assertSame(2, $h['stats']['week_done']);
        $this->assertFalse($h['stats']['due_today']); // target met for the week, nothing done today

        // next week, nothing yet: streak still stands until that week is over
        $this->assertSame(3, $this->stats($id, '2026-12-23')['current_streak']);
        $this->assertSame(0, $this->stats($id, '2026-12-23')['week_done']);
        $this->assertSame(0, $this->stats($id, '2026-12-28')['current_streak']);
    }

    public function test_paused_and_archived_are_not_due_and_filtered(): void
    {
        $a = $this->habit(['name' => 'A']);
        $b = $this->habit(['name' => 'B']);
        $c = $this->habit(['name' => 'C']);
        $this->checkin($b['id'], ['2026-12-15']);

        $this->putJson("/api/v1/habits/{$b['id']}", ['status' => 'paused'])->assertOk()
            ->assertJsonPath('data.stats.due_today', false)->assertJsonPath('data.stats.total_days', 1);
        $this->putJson("/api/v1/habits/{$c['id']}", ['status' => 'archived'])->assertOk()->assertJsonPath('data.stats.due_today', false);

        $names = fn (string $q) => collect($this->getJson('/api/v1/habits'.$q)->assertOk()->json('data'))->pluck('name')->all();
        $this->assertSame(['A'], $names(''));
        $this->assertSame(['B'], $names('?status=paused'));
        $this->assertSame(['C'], $names('?status=archived'));
        $this->assertSame(['A', 'B', 'C'], $names('?status=all'));
        $this->getJson('/api/v1/habits?status=deleted')->assertStatus(422);
        $this->assertTrue(collect($this->getJson('/api/v1/habits')->json('data'))->firstWhere('id', $a['id'])['stats']['due_today']);
    }

    public function test_recent_is_last_120_days(): void
    {
        $id = $this->habit()['id'];
        $h = $this->checkin($id, ['2026-08-18', '2026-08-19', '2026-12-01']); // 18 Aug is 120 days before 16 Dec
        $this->assertSame([['date' => '2026-08-19', 'count' => 1], ['date' => '2026-12-01', 'count' => 1]], $h['recent']);
        $this->assertSame(3, $h['stats']['total_days']);
    }

    public function test_client_today_ahead_of_server(): void
    {
        $id = $this->habit()['id'];
        // Server says 16 Dec; a student ahead of UTC already on the 17th checks in without sending `today`.
        $this->postJson("/api/v1/habits/$id/checkins", ['date' => '2026-12-17'])->assertOk()
            ->assertJsonPath('data.stats.today_count', 1)->assertJsonPath('data.stats.current_streak', 1);
    }

    public function test_validation_errors(): void
    {
        $post = fn (array $body) => $this->actingAs($this->user)->postJson('/api/v1/habits', $body);
        $post([])->assertStatus(422)->assertJsonPath('error.code', 'validation_failed')->assertJsonValidationErrors(['name', 'frequency'], 'error.details.fields');
        $post(['name' => 'X', 'frequency' => 'days'])->assertStatus(422)->assertJsonValidationErrors('days', 'error.details.fields');
        $post(['name' => 'X', 'frequency' => 'days', 'days' => [8]])->assertStatus(422)->assertJsonValidationErrors('days.0', 'error.details.fields');
        $post(['name' => 'X', 'frequency' => 'weekly'])->assertStatus(422)->assertJsonValidationErrors('times_per_week', 'error.details.fields');
        $post(['name' => 'X', 'frequency' => 'weekly', 'times_per_week' => 8])->assertStatus(422)->assertJsonValidationErrors('times_per_week', 'error.details.fields');
        $post(['name' => 'X', 'frequency' => 'hourly'])->assertStatus(422)->assertJsonValidationErrors('frequency', 'error.details.fields');
        $post(['name' => str_repeat('x', 81), 'frequency' => 'daily'])->assertStatus(422)->assertJsonValidationErrors('name', 'error.details.fields');
        $post(['name' => 'X', 'frequency' => 'daily', 'target_count' => 0])->assertStatus(422)->assertJsonValidationErrors('target_count', 'error.details.fields');
        $post(['name' => 'X', 'frequency' => 'daily', 'time_of_day' => '25:00'])->assertStatus(422)->assertJsonValidationErrors('time_of_day', 'error.details.fields');

        $id = $this->habit()['id'];
        $this->putJson("/api/v1/habits/$id", ['status' => 'deleted'])->assertStatus(422)->assertJsonValidationErrors('status', 'error.details.fields');
        $this->putJson("/api/v1/habits/$id", ['frequency' => 'days'])->assertStatus(422)->assertJsonValidationErrors('days', 'error.details.fields');
    }

    public function test_students_only_see_and_change_their_own_habits(): void
    {
        $other = $this->student();
        $theirs = $this->habit(['name' => 'secret'], $other);
        $this->habit(['name' => 'mine']);

        $this->actingAs($this->user);
        $this->assertSame(['mine'], collect($this->getJson('/api/v1/habits?status=all')->json('data'))->pluck('name')->all());
        $this->putJson("/api/v1/habits/{$theirs['id']}", ['name' => 'hacked'])->assertNotFound()->assertJsonPath('error.code', 'not_found');
        $this->deleteJson("/api/v1/habits/{$theirs['id']}")->assertNotFound();
        $this->postJson("/api/v1/habits/{$theirs['id']}/checkins")->assertNotFound();
        $this->deleteJson("/api/v1/habits/{$theirs['id']}/checkins/2026-12-16")->assertNotFound();
        $this->assertSame('secret', Habit::query()->find($theirs['id'])->name);
        $this->assertDatabaseCount('habit_checkins', 0);
    }
}
