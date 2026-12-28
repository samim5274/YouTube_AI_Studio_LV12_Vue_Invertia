<?php

declare(strict_types=1);

namespace App\Services\Ai\Data;

final readonly class MediaResult
{
    public function __construct(
        public string $extension,
        public string $mime,
        public int $inputUnits = 0,
        public int $outputUnits = 0,
        public ?string $externalId = null,
    ) {}
}
