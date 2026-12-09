<?php

namespace App\Services\Ai;

use App\Models\Setting;
use App\Services\Ai\Drivers\FakeDriver;
use App\Services\Ai\Drivers\OllamaDriver;
use App\Services\Ai\Drivers\OpenAiCompatibleDriver;
use InvalidArgumentException;

/** Resolves the configured AI driver. Admin settings (DB) override .env. */
class AiManager
{
    public const DRIVERS = ['fake' => 'Fake (demo / tests)', 'ollama' => 'Ollama (self-hosted)', 'openai_compatible' => 'OpenAI-compatible endpoint'];

    public function driverName(): string
    {
        return (string) Setting::get('ai.driver', config('raynuc.ai.driver', 'fake'));
    }

    public function driver(?string $name = null): AiDriver
    {
        $name ??= $this->driverName();
        $timeout = (int) config('raynuc.ai.timeout', 40);

        return match ($name) {
            'fake' => new FakeDriver,
            'ollama' => new OllamaDriver(
                (string) config('raynuc.ai.ollama.base_url'),
                (string) Setting::get('ai.model', config('raynuc.ai.ollama.model')),
                $timeout,
            ),
            'openai_compatible' => new OpenAiCompatibleDriver(
                (string) config('raynuc.ai.openai_compatible.base_url'),
                config('raynuc.ai.openai_compatible.api_key'),
                (string) Setting::get('ai.model', config('raynuc.ai.openai_compatible.model')),
                $timeout,
            ),
            default => throw new InvalidArgumentException("Unknown AI driver [$name]"),
        };
    }

    public function enabled(): bool
    {
        return (bool) Setting::get('ai.enabled', true);
    }
}
