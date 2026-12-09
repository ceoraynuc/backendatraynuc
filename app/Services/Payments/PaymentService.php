<?php

namespace App\Services\Payments;

use App\Exceptions\ApiException;
use App\Models\Coupon;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class PaymentService
{
    public function gateway(): PaymentGateway
    {
        $name = (string) config('raynuc.payments.gateway', 'safepay');

        return match ($name) {
            'safepay' => new SafepayGateway((array) config('raynuc.payments.safepay')),
            default => new UnconfiguredGateway($name),
        };
    }

    public function gatewayAvailable(): bool
    {
        return (bool) config('raynuc.payments.gateway_enabled') && $this->gateway()->isConfigured();
    }

    /** @return array{plan: Plan, coupon: ?Coupon, amount: int} */
    public function quote(Plan $plan, ?string $couponCode): array
    {
        $coupon = null;
        $amount = $plan->price;
        if ($couponCode) {
            $coupon = Coupon::query()->whereRaw('upper(code) = ?', [strtoupper(trim($couponCode))])->first();
            if (! $coupon || ! $coupon->isUsableFor($plan)) {
                throw new ApiException('This coupon is not valid.', 'invalid_coupon', 422);
            }
            $amount = $coupon->apply($plan->price);
        }

        return ['plan' => $plan, 'coupon' => $coupon, 'amount' => $amount];
    }

    public function submitManual(User $user, Plan $plan, string $method, ?string $reference, UploadedFile $receipt, ?string $coupon, ?string $notes): Payment
    {
        if ($plan->is_default || ! $plan->is_active) {
            throw new ApiException('This plan cannot be purchased.', 'invalid_plan', 422);
        }
        if ($user->payments()->where('status', 'pending')->exists()) {
            throw new ApiException('You already have a payment waiting for review.', 'payment_pending', 422);
        }
        $quote = $this->quote($plan, $coupon);
        $path = $receipt->store('receipts/'.$user->id, 'local'); // private disk, admins view it in Filament

        return Payment::query()->create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'coupon_id' => $quote['coupon']?->id,
            'amount' => $quote['amount'],
            'currency' => $plan->currency,
            'method' => $method,
            'reference' => $reference,
            'receipt_path' => $path,
            'status' => 'pending',
            'notes' => $notes,
        ]);
    }

    /** Approve: activates (or extends) the plan from the later of now / current expiry. */
    public function approve(Payment $payment, User $admin, ?string $note = null): Subscription
    {
        if ($payment->status !== 'pending') {
            throw new ApiException('Only pending payments can be approved.', 'invalid_state', 422);
        }

        return DB::transaction(function () use ($payment, $admin, $note) {
            $payment->update(['status' => 'approved', 'reviewed_by' => $admin->id, 'reviewed_at' => now(), 'admin_note' => $note]);
            if ($payment->coupon_id) {
                Coupon::query()->whereKey($payment->coupon_id)->increment('used_count');
            }
            $current = Subscription::query()->where('user_id', $payment->user_id)->where('plan_id', $payment->plan_id)
                ->where('status', 'active')->where('ends_at', '>', now())->latest('ends_at')->first();
            $start = $current ? $current->ends_at->copy() : now();
            $plan = $payment->plan;

            return Subscription::query()->create([
                'user_id' => $payment->user_id,
                'plan_id' => $plan->id,
                'payment_id' => $payment->id,
                'status' => 'active',
                'starts_at' => $start,
                'ends_at' => $start->copy()->addDays($plan->duration_days),
            ]);
        });
    }

    public function reject(Payment $payment, User $admin, ?string $note = null): Payment
    {
        if ($payment->status !== 'pending') {
            throw new ApiException('Only pending payments can be rejected.', 'invalid_state', 422);
        }
        $payment->update(['status' => 'rejected', 'reviewed_by' => $admin->id, 'reviewed_at' => now(), 'admin_note' => $note]);

        return $payment;
    }
}
