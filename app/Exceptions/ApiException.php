<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/** Domain error rendered as the API's standard JSON error shape. */
class ApiException extends RuntimeException
{
    public function __construct(string $message, public string $errorCode = 'error', public int $status = 400, public array $details = [])
    {
        parent::__construct($message);
    }

    public static function limit(string $key, array $check): self
    {
        return new self(
            'You have reached today\'s limit on your plan. Upgrade to Pro for more.',
            'plan_limit_reached',
            429,
            ['limit_key' => $key, 'limit' => $check['limit'], 'used' => $check['used']],
        );
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'error' => ['code' => $this->errorCode, 'details' => (object) $this->details],
        ], $this->status);
    }
}
