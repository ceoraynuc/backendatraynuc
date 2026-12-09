<?php

namespace App\Services\Ai\Drivers;

use App\Services\Ai\AiDriver;
use App\Services\Ai\AiResponse;
use App\Services\Ai\AiUnavailableException;
use Illuminate\Support\Facades\Http;
use Throwable;

/** Self-hosted open-weight models through Ollama's /api/chat endpoint. */
class OllamaDriver implements AiDriver
{
    public function __construct(private string $baseUrl, private string $model, private int $timeout = 40) {}

    public function name(): string
    {
        return 'ollama';
    }

    public function chat(array $messages, array $options = []): AiResponse
    {
        try {
            $res = Http::timeout($this->timeout)->acceptJson()->post(rtrim($this->baseUrl, '/').'/api/chat', [
                'model' => $options['model'] ?? $this->model,
                'messages' => $messages,
                'stream' => false,
                'options' => [
                    'temperature' => $options['temperature'] ?? 0.3,
                    'num_predict' => $options['max_tokens'] ?? 600,
                ],
            ]);
        } catch (Throwable $e) {
            throw new AiUnavailableException('Ollama is not reachable: '.$e->getMessage(), 0, $e);
        }
        if (! $res->successful()) {
            throw new AiUnavailableException('Ollama error '.$res->status());
        }

        return new AiResponse(
            trim((string) $res->json('message.content')),
            $res->json('model'),
            $res->json('prompt_eval_count'),
            $res->json('eval_count'),
        );
    }
}
