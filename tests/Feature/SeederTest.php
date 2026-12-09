<?php

namespace Tests\Feature;

use App\Models\AggregateFormula;
use App\Models\EntryTest;
use App\Models\Event;
use App\Models\Plan;
use App\Models\Question;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_seeder_builds_a_usable_platform(): void
    {
        $this->seed();

        $this->assertGreaterThanOrEqual(600, Question::query()->count());
        $this->assertSame(Question::query()->count(), Question::query()->where('is_sample', true)->count(), 'seed questions are flagged as sample');
        $this->assertSame(0, Question::query()->whereRaw('json_array_length(options) < 2')->count());
        $this->assertSame(399, Plan::query()->where('slug', 'pro')->value('price'));
        $this->assertTrue(Plan::query()->where('slug', 'free')->value('is_default'));
        $this->assertGreaterThanOrEqual(10, EntryTest::query()->count());
        $this->assertTrue(User::query()->where('role', 'admin')->exists());
        $this->assertTrue(Event::query()->where('slug', 'sample-mockathon')->exists());

        // Every seeded answer key points at an existing option
        foreach (Question::query()->get() as $q) {
            $this->assertContains($q->correct_option, $q->optionKeys(), "Question {$q->id}");
        }

        $this->getJson('/api/v1/stats')->assertOk()->assertJsonPath('data.questions', Question::query()->published()->count());
        $this->getJson('/api/v1/entry-tests/nust-net')->assertOk()->assertJsonPath('data.short_name', 'NUST NET');
        $this->postJson('/api/v1/aggregate/calculate', [
            'formula' => AggregateFormula::query()->whereHas('entryTest', fn ($q) => $q->where('slug', 'nust-net'))->value('slug'),
            'values' => ['net' => ['obtained' => 150, 'total' => 200], 'hssc' => ['obtained' => 990, 'total' => 1100], 'ssc' => ['obtained' => 1045, 'total' => 1100]],
        ])->assertOk()->assertJsonPath('data.aggregate', 79.25);
    }
}
