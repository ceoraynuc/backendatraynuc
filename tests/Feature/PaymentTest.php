<?php

namespace Tests\Feature;

use App\Models\Coupon;
use App\Models\Payment;
use App\Services\Payments\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsContent;
use Tests\TestCase;

class PaymentTest extends TestCase
{
    use BuildsContent, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->plans();
        Storage::fake('local');
    }

    private function submit(array $extra = [])
    {
        return $this->postJson('/api/v1/billing/payments', array_merge([
            'plan' => 'pro', 'method' => 'easypaisa', 'reference' => 'TX123456',
            'receipt' => UploadedFile::fake()->image('receipt.jpg'),
        ], $extra));
    }

    public function test_manual_payment_then_admin_approval_activates_pro(): void
    {
        $user = $this->student();
        $this->actingAs($user);
        $this->assertFalse($user->isPro());

        $res = $this->submit()->assertCreated()->assertJsonPath('data.status', 'pending')->assertJsonPath('data.amount', 399);
        $payment = Payment::query()->find($res->json('data.id'));
        Storage::disk('local')->assertExists($payment->receipt_path);
        $this->assertFalse($user->fresh()->isPro(), 'no Pro before approval');

        $this->submit()->assertStatus(422)->assertJsonPath('error.code', 'payment_pending');

        $sub = app(PaymentService::class)->approve($payment, $this->student(['role' => 'admin']));
        $this->assertTrue($user->fresh()->isPro());
        $this->assertEqualsWithDelta(30, now()->diffInDays($sub->ends_at), 0.01);
        $this->getJson('/api/v1/billing/subscription')->assertOk()->assertJsonPath('data.plan.slug', 'pro');
        $this->getJson('/api/v1/billing/payments')->assertOk()->assertJsonPath('data.0.status', 'approved');
    }

    public function test_renewal_extends_from_current_expiry(): void
    {
        $user = $this->student();
        $admin = $this->student(['role' => 'admin']);
        $svc = app(PaymentService::class);
        $p1 = Payment::query()->create(['user_id' => $user->id, 'plan_id' => $this->pro->id, 'amount' => 399, 'method' => 'jazzcash', 'status' => 'pending']);
        $first = $svc->approve($p1, $admin);
        $p2 = Payment::query()->create(['user_id' => $user->id, 'plan_id' => $this->pro->id, 'amount' => 399, 'method' => 'jazzcash', 'status' => 'pending']);
        $second = $svc->approve($p2, $admin);
        $this->assertTrue($second->starts_at->equalTo($first->ends_at));
    }

    public function test_rejection_and_coupon(): void
    {
        Coupon::query()->create(['code' => 'WELCOME25', 'type' => 'percent', 'value' => 25]);
        $user = $this->student();
        $this->actingAs($user)->postJson('/api/v1/billing/quote', ['plan' => 'pro', 'coupon' => 'welcome25'])->assertOk()->assertJsonPath('data.amount', 300);
        $this->postJson('/api/v1/billing/quote', ['plan' => 'pro', 'coupon' => 'NOPE'])->assertStatus(422)->assertJsonPath('error.code', 'invalid_coupon');

        $id = $this->submit(['coupon' => 'WELCOME25'])->assertCreated()->assertJsonPath('data.amount', 300)->json('data.id');
        $payment = Payment::query()->find($id);
        app(PaymentService::class)->reject($payment, $this->student(['role' => 'admin']), 'Transaction not found');
        $this->assertFalse($user->fresh()->isPro());
        $this->getJson('/api/v1/billing/payments')->assertJsonPath('data.0.admin_note', 'Transaction not found');
    }

    public function test_unverified_email_cannot_submit_payment(): void
    {
        $this->actingAs($this->student(['email_verified_at' => null]));
        $this->submit()->assertForbidden()->assertJsonPath('error.code', 'email_not_verified');
    }

    public function test_gateway_checkout_is_unavailable_without_keys(): void
    {
        $this->actingAs($this->student());
        $this->postJson('/api/v1/billing/checkout', ['plan' => 'pro'])->assertStatus(503)->assertJsonPath('error.code', 'gateway_unavailable');
        $this->getJson('/api/v1/payment-methods')->assertOk()->assertJsonPath('data.gateway.available', false);
    }
}
