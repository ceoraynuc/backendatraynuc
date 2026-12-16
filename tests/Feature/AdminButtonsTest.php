<?php

namespace Tests\Feature;

use App\Filament\Pages\Settings;
use App\Filament\Resources\AnnouncementResource\Pages\ManageAnnouncements;
use App\Filament\Resources\CouponResource\Pages\ManageCoupons;
use App\Filament\Resources\ErrorReportResource\Pages\ListErrorReports;
use App\Filament\Resources\FaqResource\Pages\ManageFaqs;
use App\Filament\Resources\MockResource\Pages\EditMock;
use App\Filament\Resources\PaymentResource\Pages\ListPayments;
use App\Filament\Resources\QuestionResource\Pages\ListQuestions;
use App\Filament\Resources\SubjectResource\Pages\ManageSubjects;
use App\Filament\Resources\TopicResource\Pages\ManageTopics;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Models\Announcement;
use App\Models\Coupon;
use App\Models\ErrorReport;
use App\Models\Faq;
use App\Models\Payment;
use App\Models\Question;
use App\Models\Subject;
use App\Models\Subscription;
use App\Models\Topic;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\BuildsContent;
use Tests\TestCase;

/**
 * Presses the admin panel's buttons the way an admin would: every Save button on an
 * edit page, the create pop-ups, and the custom actions (approve, reject, build, grant, resolve).
 */
class AdminButtonsTest extends TestCase
{
    use BuildsContent, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->plans();
        $this->admin = $this->student(['role' => 'admin']);
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_every_edit_page_saves_without_errors(): void
    {
        $this->seed();
        $checked = 0;

        foreach (Filament::getPanel('admin')->getResources() as $resource) {
            $pages = $resource::getPages();
            if (! isset($pages['edit'])) {
                continue;
            }
            /** @var Model|null $record */
            $record = $resource::getModel()::query()->first();
            if (! $record) {
                continue;
            }
            $page = $pages['edit']->getPage();
            $this->assertTrue(is_subclass_of($page, EditRecord::class), $page);

            Livewire::test($page, ['record' => $record->getRouteKey()])
                ->call('save')
                ->assertHasNoFormErrors();
            $checked++;
        }

        $this->assertGreaterThanOrEqual(5, $checked, 'Expected the seeder to give most edit pages a record to save.');
    }

    public function test_subject_and_topic_create_popups(): void
    {
        Livewire::test(ManageSubjects::class)
            ->callAction('create', data: ['name' => 'Biology', 'slug' => 'biology-test', 'sort_order' => 1])
            ->assertHasNoActionErrors();
        $subject = Subject::query()->where('slug', 'biology-test')->firstOrFail();

        Livewire::test(ManageTopics::class)
            ->callAction('create', data: ['subject_id' => $subject->id, 'name' => 'Cells', 'slug' => 'cells-test', 'sort_order' => 0])
            ->assertHasNoActionErrors();
        $this->assertTrue(Topic::query()->where('slug', 'cells-test')->exists());
    }

    public function test_faq_coupon_and_announcement_create_popups(): void
    {
        Livewire::test(ManageFaqs::class)
            ->callAction('create', data: ['question' => 'How do I pay?', 'category' => 'billing', 'answer' => 'With JazzCash.', 'sort_order' => 0, 'is_published' => true])
            ->assertHasNoActionErrors();
        $this->assertTrue(Faq::query()->where('question', 'How do I pay?')->exists());

        Livewire::test(ManageCoupons::class)
            ->callAction('create', data: ['code' => 'launch10', 'type' => 'percent', 'value' => 10, 'is_active' => true])
            ->assertHasNoActionErrors();
        $this->assertTrue(Coupon::query()->where('code', 'LAUNCH10')->exists());

        Livewire::test(ManageAnnouncements::class)
            ->callAction('create', data: ['title' => 'Mock week', 'level' => 'info', 'body' => 'New mocks are live.', 'is_published' => true])
            ->assertHasNoActionErrors();
        $this->assertTrue(Announcement::query()->where('title', 'Mock week')->exists());
    }

    public function test_settings_page_saves(): void
    {
        Livewire::test(Settings::class)
            ->call('save')
            ->assertHasNoFormErrors();
    }

    public function test_payment_approve_and_reject_buttons(): void
    {
        $student = $this->student();
        $approve = Payment::query()->create(['user_id' => $student->id, 'plan_id' => $this->pro->id, 'amount' => 399, 'method' => 'jazzcash', 'status' => 'pending']);
        $reject = Payment::query()->create(['user_id' => $this->student()->id, 'plan_id' => $this->pro->id, 'amount' => 399, 'method' => 'easypaisa', 'status' => 'pending']);

        Livewire::test(ListPayments::class)
            ->callTableAction('approve', $approve, data: ['note' => 'Checked'])
            ->assertHasNoTableActionErrors()
            ->callTableAction('reject', $reject, data: ['note' => 'Transaction ID not found'])
            ->assertHasNoTableActionErrors();

        $this->assertSame('approved', $approve->fresh()->status);
        $this->assertSame('rejected', $reject->fresh()->status);
        $this->assertTrue(Subscription::query()->where('user_id', $student->id)->where('status', 'active')->exists());
    }

    public function test_user_grant_plan_button(): void
    {
        $student = $this->student();

        Livewire::test(ListUsers::class)
            ->callTableAction('grant', $student, data: ['plan_id' => $this->pro->id, 'days' => 30])
            ->assertHasNoTableActionErrors();

        $this->assertTrue(Subscription::query()->where('user_id', $student->id)->where('plan_id', $this->pro->id)->exists());
    }

    public function test_mock_auto_build_button(): void
    {
        ['subject' => $subject] = $this->bank(2, 10);
        $mock = $this->mockFor($this->entryTestWith($subject, 10));
        $mock->questions()->detach();

        Livewire::test(EditMock::class, ['record' => $mock->getRouteKey()])
            ->callAction('build')
            ->assertHasNoActionErrors();

        $this->assertSame(10, $mock->questions()->count());
    }

    public function test_error_report_resolve_and_question_bulk_publish(): void
    {
        $this->bank(1, 3);
        $question = Question::query()->firstOrFail();
        $report = ErrorReport::query()->create(['user_id' => $this->student()->id, 'question_id' => $question->id, 'reason' => 'wrong_key', 'status' => 'open']);

        Livewire::test(ListErrorReports::class)
            ->callTableAction('resolve', $report)
            ->assertHasNoTableActionErrors();
        $this->assertSame('resolved', $report->fresh()->status);

        $question->update(['status' => 'draft']);
        Livewire::test(ListQuestions::class)
            ->callTableBulkAction('publish', [$question])
            ->assertHasNoTableBulkActionErrors();
        $this->assertSame('published', $question->fresh()->status);
    }
}
