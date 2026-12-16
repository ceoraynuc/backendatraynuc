<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\Question;
use App\Services\QuestionImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsContent;
use Tests\TestCase;

class AdminAccessTest extends TestCase
{
    use BuildsContent, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->plans();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_student_cannot_open_admin(): void
    {
        $this->actingAs($this->student())->get('/admin')->assertForbidden();
    }

    public function test_admin_can_open_every_main_page(): void
    {
        ['subject' => $s] = $this->bank(1, 3);
        $test = $this->entryTestWith($s, 3);
        $test->update(['fields' => [['name' => 'Engineering', 'subjects' => [$s->slug]]], 'rounds' => [['name' => 'Series 1', 'test_date' => '2027-01-10']]]);
        $admin = $this->student(['role' => 'admin']);
        $payment = Payment::query()->create(['user_id' => $this->student()->id, 'plan_id' => $this->pro->id, 'amount' => 399, 'method' => 'jazzcash', 'status' => 'pending']);
        $this->actingAs($admin);
        foreach (['/admin', '/admin/questions', '/admin/questions/create', '/admin/questions/import', '/admin/questions/'.Question::query()->first()->id.'/edit',
            '/admin/subjects', '/admin/topics', '/admin/entry-tests', '/admin/entry-tests/'.$test->slug.'/edit', '/admin/entry-tests/create', '/admin/mocks', '/admin/events', '/admin/library-items', '/admin/flashcard-decks',
            '/admin/plans', '/admin/coupons', '/admin/payments', '/admin/payments/'.$payment->id.'/edit', '/admin/subscriptions', '/admin/users',
            '/admin/error-reports', '/admin/announcements', '/admin/faqs', '/admin/settings', '/admin/ai-usage-logs', '/admin/aggregate-formulas'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_editor_manages_content_but_not_billing(): void
    {
        $this->actingAs($this->student(['role' => 'editor']));
        $this->get('/admin/questions')->assertOk();
        $this->get('/admin/payments')->assertForbidden();
        $this->get('/admin/users')->assertForbidden();
        $this->get('/admin/settings')->assertForbidden();
    }

    public function test_csv_import_validates_and_imports(): void
    {
        ['subject' => $s, 'topics' => [$t]] = $this->bank(1, 0, 'Physics');
        $csv = implode("\n", [
            'subject,topic,difficulty,stem,option_a,option_b,option_c,option_d,correct,explanation,tags',
            "{$s->name},{$t->name},easy,What is 2+2?,3,4,5,6,B,Two plus two is four.,arithmetic",
            "{$s->name},Brand new topic,medium,Unit of force?,Newton,Joule,Watt,Pascal,A,Force is measured in newtons.,units",
            "{$s->name},{$t->name},hard,Bad row with wrong key,1,2,3,4,E,,",
            'Astrology,Stars,easy,Unknown subject row?,a,b,c,d,A,x,',
        ]);
        $path = tempnam(sys_get_temp_dir(), 'csv').'.csv';
        file_put_contents($path, $csv);

        $importer = app(QuestionImporter::class);
        $rows = $importer->validate($importer->read($path));
        $this->assertCount(4, $rows);
        $this->assertSame([], $rows[0]['errors']);
        $this->assertSame([], $rows[1]['errors']);
        $this->assertNotEmpty($rows[1]['warnings']); // new topic
        $this->assertNotEmpty($rows[2]['errors']);
        $this->assertNotEmpty($rows[3]['errors']);

        $this->assertSame(2, $importer->import($rows));
        $this->assertDatabaseHas('topics', ['name' => 'Brand new topic', 'subject_id' => $s->id]);
        $this->assertSame('B', Question::query()->where('stem', 'What is 2+2?')->value('correct_option'));

        // Same file again: duplicates are rejected
        $again = $importer->validate($importer->read($path));
        $this->assertNotEmpty($again[0]['errors']);
    }
}
