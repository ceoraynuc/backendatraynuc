<?php

namespace App\Services\Payments;

use App\Exceptions\ApiException;
use App\Models\Payment;
use Illuminate\Http\Request;

/**
 * Placeholder used for JazzCash / Easypaisa / Safepay until the owner adds
 * merchant keys and the provider-specific request signing is implemented and
 * tested against their sandbox. It never pretends a payment succeeded.
 */
class UnconfiguredGateway implements PaymentGateway
{
    public function __construct(private string $gateway) {}

    public function name(): string
    {
        return $this->gateway;
    }

    public function isConfigured(): bool
    {
        return false;
    }

    public function createCheckout(Payment $payment): array
    {
        throw new ApiException('Online checkout is not available yet. Please pay manually and upload your receipt.', 'gateway_unavailable', 503);
    }

    public function verifyCallback(Request $request): array
    {
        throw new ApiException('Gateway not configured.', 'gateway_unavailable', 503);
    }
}
