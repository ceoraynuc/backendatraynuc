<?php

return [

    /*
    | Run pending migrations on the first request after a deploy, for hosts
    | with no migrate step (Wasmer Edge). See App\Http\Middleware\RunPendingMigrations.
    */
    'auto_migrate' => (bool) env('AUTO_MIGRATE', true),

    /*
    | Frontend origins allowed by CORS and used in emailed links.
    */
    'frontend_url' => env('FRONTEND_URL', 'http://localhost:3000'),

    'cors_origins' => array_filter(array_map('trim', explode(',', env(
        'CORS_ALLOWED_ORIGINS',
        'https://raynuclearning.vercel.app,http://localhost:3000,http://127.0.0.1:3000'
    )))),

    /*
    | Raynuc AI study partner. Drivers: fake | ollama | openai_compatible.
    | Admins can override driver/model in Settings (stored in the DB).
    */
    'ai' => [
        'driver' => env('AI_DRIVER', 'fake'),
        'timeout' => (int) env('AI_TIMEOUT', 40),
        'max_tokens' => (int) env('AI_MAX_TOKENS', 600),
        'temperature' => (float) env('AI_TEMPERATURE', 0.3),

        'ollama' => [
            'base_url' => env('OLLAMA_BASE_URL', 'http://localhost:11434'),
            'model' => env('OLLAMA_MODEL', 'qwen2.5:7b-instruct'),
        ],

        // Any OpenAI-compatible /chat/completions endpoint serving open models
        // (e.g. Groq: https://api.groq.com/openai/v1, OpenRouter: https://openrouter.ai/api/v1)
        'openai_compatible' => [
            'base_url' => env('AI_BASE_URL', 'https://api.groq.com/openai/v1'),
            'api_key' => env('AI_API_KEY'),
            'model' => env('AI_MODEL', 'llama-3.1-8b-instant'),
        ],
    ],

    /*
    | Payments. Manual receipts are always on. Gateway checkout only when enabled
    | AND the merchant keys are present; otherwise the API reports it as unavailable.
    */
    'payments' => [
        'manual_methods' => ['jazzcash', 'easypaisa', 'bank_transfer'],
        'gateway_enabled' => (bool) env('PAYMENT_GATEWAY_ENABLED', false),
        'gateway' => env('PAYMENT_GATEWAY', 'safepay'),
        'safepay' => [
            'environment' => env('SAFEPAY_ENV', 'sandbox'),
            'api_key' => env('SAFEPAY_API_KEY'),
            'secret' => env('SAFEPAY_SECRET_KEY'),
            'webhook_secret' => env('SAFEPAY_WEBHOOK_SECRET'),
        ],
        'jazzcash' => [
            'merchant_id' => env('JAZZCASH_MERCHANT_ID'),
            'password' => env('JAZZCASH_PASSWORD'),
            'integrity_salt' => env('JAZZCASH_INTEGRITY_SALT'),
        ],
        'easypaisa' => [
            'store_id' => env('EASYPAISA_STORE_ID'),
            'hash_key' => env('EASYPAISA_HASH_KEY'),
        ],
        'receipt_max_kb' => 5120,
    ],

    'practice' => [
        'default_count' => 10,
        'max_count' => 50,
        'adaptive_default_count' => 20,
    ],
];
