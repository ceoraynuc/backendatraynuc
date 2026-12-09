<?php

namespace App\Services\Ai;

final class AiResponse
{
    public function __construct(
        public readonly string $content,
        public readonly ?string $model = null,
        public readonly ?int $promptTokens = null,
        public readonly ?int $completionTokens = null,
    ) {}
}
