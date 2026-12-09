<?php

namespace App\Services\Ai\Drivers;

use App\Services\Ai\AiDriver;
use App\Services\Ai\AiResponse;
use App\Services\Ai\AiUnavailableException;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Any OpenAI-compatible /chat/completions endpoint that serves open models
 * (Groq, OpenRouter free models, Together, a vLLM / LM Studio server...).
 */
class OpenAiCompatibleDriver implements AiDriver
{
    public function __construct(private string $baseUrl, private ?string $apiKey, private string $model, private int $timeout = 40) {}

    public function name(): string
    {
        return 'openai_compatible';
    }

    public function chat(array $messages, array $options = []): AiResponse
    {
        if (! $this->apiKey && ! str_contains($this->baseUrl, 'localhost') && ! str_contains($this->baseUrl, '127.0.0.1')) {
            throw new AiUnavailableException('AI_API_KEY is not set.');
        }
        try {
            $req = Http::timeout($this->timeout)->acceptJson();
            if ($this->apiKey) {
                $req = $req->withToken($this->apiKey);
            }
            $res = $req->post(rtrim($this->baseUrl, '/').'/chat/completions', [
                'model' => $options['model'] ?? $this->model,
                'messages' => $messages,
                'temperature' => $options['temperature'] ?? 0.3,
                'max_tokens' => $options['max_tokens'] ?? 600,
            ]);
        } catch (Throwable $e) {
            throw new AiUnavailableException('AI endpoint not reachable: '.$e->getMessage(), 0, $e);
        }
        if (! $res->successful()) {
            throw new AiUnavailableException('AI endpoint error '.$res->status());
        }

        return new AiResponse(
            trim((string) $res->json('choices.0.message.content')),
            $res->json('model'),
            $res->json('usage.prompt_tokens'),
            $res->json('usage.completion_tokens'),
        );
    }
}
