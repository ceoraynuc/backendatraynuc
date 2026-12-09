<?php

namespace App\Services\Ai\Drivers;

use App\Services\Ai\AiDriver;
use App\Services\Ai\AiResponse;

/**
 * Deterministic driver for tests and local demos. It does not call any model;
 * it echoes a structured response built from the prompt so the UI can be developed offline.
 */
class FakeDriver implements AiDriver
{
    public function name(): string
    {
        return 'fake';
    }

    public function chat(array $messages, array $options = []): AiResponse
    {
        $last = (string) (end($messages)['content'] ?? '');
        $firstLine = strtok($last, "\n") ?: 'your question';

        $text = "[Demo reply — fake AI driver, no model connected]\n"
            ."1. Read what is asked: ".mb_strimwidth($firstLine, 0, 120, '…')."\n"
            ."2. Recall the rule or formula the topic uses.\n"
            ."3. Apply it step by step and check each option.\n"
            ."Connect Ollama or an OpenAI-compatible endpoint in .env (AI_DRIVER) for real explanations.";

        return new AiResponse($text, 'fake-1', mb_strlen($last) / 4 | 0, mb_strlen($text) / 4 | 0);
    }
}
