<?php

declare(strict_types=1);

namespace App\Services\Ai\Data;

final readonly class TextResult
{
    /**
     * @param  array<string, mixed>  $data
     * @param  list<array{url: string, title: string}>  $sources  URLs the provider reports having actually opened or cited
     */
    public function __construct(
        public array $data,
        public int $inputUnits,
        public int $outputUnits,
        public array $sources = [],
    ) {}
}
