<?php

namespace App\Services\Payments;

use App\Models\Payment;
use Illuminate\Http\Request;

/**
 * Online checkout driver (Safepay / JazzCash / Easypaisa). Only used when
 * PAYMENT_GATEWAY_ENABLED=true and merchant keys are configured.
 */
interface PaymentGateway
{
    public function name(): string;

    public function isConfigured(): bool;

    /** Create a checkout for a pending payment; returns ['redirect_url' => ..., 'reference' => ...]. */
    public function createCheckout(Payment $payment): array;

    /** Verify a webhook / return request. Returns the payment reference and whether it succeeded. */
    public function verifyCallback(Request $request): array;
}
