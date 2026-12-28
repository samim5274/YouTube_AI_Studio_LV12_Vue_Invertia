<?php

declare(strict_types=1);

namespace App\Services\Ai\Data;

final readonly class TextRequest
{
    /** @param array<string, mixed> $schema JSON Schema the answer must match */
    public function __construct(
        public string $instructions,
        public string $input,
        public string $schemaName,
        public array $schema,
        public bool $webSearch = false,
        public int $maxOutputTokens = 16000,
    ) {}
}
