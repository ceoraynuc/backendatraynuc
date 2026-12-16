<?php

namespace Tests\Feature;

use App\Models\EntryTest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsContent;
use Tests\TestCase;

class PrepProfileTest extends TestCase
{
    use BuildsContent, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->plans();
    }

    public function test_student_saves_prep_choices_on_their_profile(): void
    {
        $user = $this->student();
        $prep = ['active' => 0, 'targets' => [[
            'test' => 'nust-net', 'field' => 'Engineering', 'subjects' => ['physics', 'mathematics'],
            'round' => 'Series 2', 'test_date' => '2027-03-14', 'extra' => 'dropped',
        ]]];

        $res = $this->actingAs($user)->putJson('/api/v1/auth/me', ['prep' => $prep, 'onboarded' => true])->assertOk();
        $res->assertJsonPath('user.prep.targets.0.round', 'Series 2')
            ->assertJsonPath('user.prep.targets.0.subjects.1', 'mathematics')
            ->assertJsonMissingPath('user.prep.targets.0.extra');
        $this->getJson('/api/v1/auth/me')->assertJsonPath('user.prep.targets.0.test', 'nust-net');
    }

    public function test_prep_is_validated(): void
    {
        $user = $this->student();
        $this->actingAs($user)->putJson('/api/v1/auth/me', ['prep' => ['targets' => [['test' => '', 'test_date' => 'soon']]]])
            ->assertStatus(422);
    }

    public function test_entry_tests_include_admin_fields_rounds_and_logo(): void
    {
        ['subject' => $s] = $this->bank(1, 2);
        $t = $this->entryTestWith($s, 2);
        $t->update([
            'logo_path' => 'university-logos/nust.png',
            'fields' => [['name' => 'Engineering', 'subjects' => [$s->slug]]],
            'rounds' => [['name' => 'Series 1', 'test_date' => '2027-01-10']],
        ]);

        $row = collect($this->getJson('/api/v1/entry-tests')->assertOk()->json('data'))->firstWhere('id', $t->id);
        $this->assertSame('Engineering', $row['fields'][0]['name']);
        $this->assertSame('2027-01-10', $row['rounds'][0]['test_date']);
        $this->assertStringContainsString('university-logos/nust.png', $row['logo_url']);
        $this->assertInstanceOf(EntryTest::class, $t->fresh());
    }
}
