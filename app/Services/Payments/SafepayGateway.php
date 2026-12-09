<?php

namespace App\Services\Payments;

use App\Exceptions\ApiException;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/**
 * Safepay hosted checkout. Keys come from .env (SAFEPAY_*). This driver follows
 * Safepay's documented order + checkout-URL flow; verify it against the
 * sandbox with the owner's merchant account before enabling in production.
 */
class SafepayGateway implements PaymentGateway
{
    public function __construct(private array $config) {}

    public function name(): string
    {
        return 'safepay';
    }

    public function isConfigured(): bool
    {
        return ! empty($this->config['api_key']) && ! empty($this->config['secret']) && ! empty($this->config['webhook_secret']);
    }

    private function base(): string
    {
        return ($this->config['environment'] ?? 'sandbox') === 'production'
            ? 'https://api.getsafepay.com'
            : 'https://sandbox.api.getsafepay.com';
    }

    public function createCheckout(Payment $payment): array
    {
        if (! $this->isConfigured()) {
            throw new ApiException('Online checkout is not configured.', 'gateway_unavailable', 503);
        }
        $res = Http::timeout(20)->acceptJson()->post($this->base().'/order/v1/init', [
            'client' => $this->config['api_key'],
            'amount' => $payment->amount,
            'currency' => $payment->currency,
            'environment' => $this->config['environment'] ?? 'sandbox',
        ]);
        if (! $res->successful() || ! $res->json('data.token')) {
            throw new ApiException('Could not start checkout. Please try again or pay manually.', 'gateway_error', 502);
        }
        $token = $res->json('data.token');
        $payment->update(['reference' => $token, 'gateway_payload' => ['init' => $res->json('data')]]);
        $checkoutBase = ($this->config['environment'] ?? 'sandbox') === 'production'
            ? 'https://getsafepay.com/components' : 'https://sandbox.api.getsafepay.com/components';
        $query = http_build_query([
            'env' => $this->config['environment'] ?? 'sandbox',
            'beacon' => $token,
            'source' => 'custom',
            'order_id' => 'RL-'.$payment->id,
            'redirect_url' => rtrim(config('raynuc.frontend_url'), '/').'/billing?payment='.$payment->id,
            'cancel_url' => rtrim(config('raynuc.frontend_url'), '/').'/billing?cancelled=1',
        ]);

        return ['redirect_url' => $checkoutBase.'?'.$query, 'reference' => $token];
    }

    public function verifyCallback(Request $request): array
    {
        $signature = (string) $request->header('X-SFPY-SIGNATURE');
        $expected = hash_hmac('sha512', $request->getContent(), (string) $this->config['webhook_secret']);
        if (! $signature || ! hash_equals($expected, $signature)) {
            throw new ApiException('Invalid signature.', 'invalid_signature', 400);
        }

        return [
            'reference' => (string) $request->input('data.tracker.token', $request->input('tracker')),
            'success' => in_array($request->input('data.state', $request->input('state')), ['PAID', 'TRACKER_ENDED'], true),
            'payload' => $request->all(),
        ];
    }
}
