<?php

namespace App\Services\Ai;

interface AiDriver
{
    /**
     * @param  array<int, array{role: string, content: string}>  $messages
     */
    public function chat(array $messages, array $options = []): AiResponse;

    public function name(): string;
}
