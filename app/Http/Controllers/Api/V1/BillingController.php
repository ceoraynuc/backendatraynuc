<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Setting;
use App\Models\User;
use App\Services\Payments\PaymentService;
use App\Services\PlanLimitService;
use App\Support\Present;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class BillingController extends Controller
{
    public function __construct(private PaymentService $payments, private PlanLimitService $limits) {}

    public function plans(): JsonResponse
    {
        return response()->json(['data' => Plan::query()->where('is_active', true)->orderBy('sort_order')->get()->map(fn ($p) => Present::plan($p))]);
    }

    /** Where to send money for manual payments (set by the admin in Settings). */
    public function methods(): JsonResponse
    {
        return response()->json(['data' => [
            'manual' => collect(config('raynuc.payments.manual_methods'))->map(fn ($m) => [
                'method' => $m,
                'account' => Setting::get('payments.'.$m, null), // {title, number, account_name, instructions}
            ])->filter(fn ($m) => ! empty($m['account']))->values(),
            'gateway' => ['available' => $this->payments->gatewayAvailable(), 'name' => config('raynuc.payments.gateway')],
        ]]);
    }

    public function subscription(Request $request): JsonResponse
    {
        $user = $request->user();
        $sub = $user->activeSubscription();

        return response()->json(['data' => [
            'plan' => Present::plan($user->currentPlan() ?? new Plan),
            'subscription' => $sub ? [
                'id' => $sub->id, 'status' => $sub->status,
                'starts_at' => $sub->starts_at->toIso8601String(), 'ends_at' => $sub->ends_at?->toIso8601String(),
                'days_left' => $sub->ends_at ? max(0, (int) ceil(now()->diffInDays($sub->ends_at))) : null,
            ] : null,
            'usage' => $this->limits->summary($user),
        ]]);
    }

    public function quote(Request $request): JsonResponse
    {
        $data = $request->validate(['plan' => ['required', 'string'], 'coupon' => ['nullable', 'string', 'max:40']]);
        $plan = Plan::query()->where('slug', $data['plan'])->where('is_active', true)->firstOrFail();
        $q = $this->payments->quote($plan, $data['coupon'] ?? null);

        return response()->json(['data' => [
            'plan' => $plan->slug, 'price' => $plan->price, 'amount' => $q['amount'], 'currency' => $plan->currency,
            'coupon' => $q['coupon'] ? ['code' => $q['coupon']->code, 'type' => $q['coupon']->type, 'value' => $q['coupon']->value] : null,
        ]]);
    }

    public function payments(Request $request): JsonResponse
    {
        $items = Payment::query()->where('user_id', $request->user()->id)->with('plan')->latest()->get();

        return response()->json(['data' => $items->map(fn ($p) => [
            'id' => $p->id, 'plan' => $p->plan->name, 'amount' => $p->amount, 'currency' => $p->currency,
            'method' => $p->method, 'reference' => $p->reference, 'status' => $p->status,
            'admin_note' => $p->status === 'rejected' ? $p->admin_note : null,
            'created_at' => $p->created_at->toIso8601String(), 'reviewed_at' => $p->reviewed_at?->toIso8601String(),
        ])]);
    }

    /** Manual payment: student paid by JazzCash / Easypaisa / bank and uploads the receipt. */
    public function submitManual(Request $request): JsonResponse
    {
        $data = $request->validate([
            'plan' => ['required', 'string', 'exists:plans,slug'],
            'method' => ['required', Rule::in(config('raynuc.payments.manual_methods'))],
            'reference' => ['required', 'string', 'max:80'],
            'receipt' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:'.config('raynuc.payments.receipt_max_kb')],
            'coupon' => ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
        $plan = Plan::query()->where('slug', $data['plan'])->firstOrFail();
        $payment = $this->payments->submitManual($request->user(), $plan, $data['method'], $data['reference'],
            $request->file('receipt'), $data['coupon'] ?? null, $data['notes'] ?? null);

        return response()->json([
            'data' => ['id' => $payment->id, 'status' => $payment->status, 'amount' => $payment->amount],
            'message' => 'Receipt received. Pro will be activated once our team verifies the payment.',
        ], 201);
    }

    /** Online checkout through the configured gateway (disabled unless keys are set). */
    public function checkout(Request $request): JsonResponse
    {
        $data = $request->validate(['plan' => ['required', 'string', 'exists:plans,slug'], 'coupon' => ['nullable', 'string', 'max:40']]);
        if (! $this->payments->gatewayAvailable()) {
            throw new ApiException('Online checkout is not available yet. Please pay manually and upload your receipt.', 'gateway_unavailable', 503);
        }
        $plan = Plan::query()->where('slug', $data['plan'])->firstOrFail();
        $q = $this->payments->quote($plan, $data['coupon'] ?? null);
        $payment = Payment::query()->create([
            'user_id' => $request->user()->id, 'plan_id' => $plan->id, 'coupon_id' => $q['coupon']?->id,
            'amount' => $q['amount'], 'currency' => $plan->currency, 'method' => 'gateway',
            'gateway' => $this->payments->gateway()->name(), 'status' => 'pending',
        ]);

        return response()->json(['data' => $this->payments->gateway()->createCheckout($payment) + ['payment_id' => $payment->id]], 201);
    }

    public function webhook(Request $request): JsonResponse
    {
        if (! $this->payments->gatewayAvailable()) {
            return response()->json(['message' => 'Gateway disabled.'], 404);
        }
        $result = $this->payments->gateway()->verifyCallback($request);
        $payment = Payment::query()->where('method', 'gateway')->where('reference', $result['reference'])->first();
        if (! $payment) {
            Log::warning('Payment webhook for unknown reference', ['reference' => $result['reference']]);

            return response()->json(['message' => 'Unknown payment.'], 404);
        }
        $payment->update(['gateway_payload' => array_merge($payment->gateway_payload ?? [], ['webhook' => $result['payload']])]);
        if ($result['success'] && $payment->status === 'pending') {
            $system = User::query()->where('role', 'admin')->orderBy('id')->firstOrFail();
            $this->payments->approve($payment, $system, 'Approved automatically by verified gateway webhook.');
        }

        return response()->json(['message' => 'ok']);
    }
}
