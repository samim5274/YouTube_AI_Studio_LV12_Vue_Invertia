<?php

declare(strict_types=1);

namespace App\Services\Ai\Data;

use App\Models\AiModel;
use SensitiveParameter;

final readonly class ProviderCandidate
{
    public function __construct(
        public string $provider,
        public AiModel $model,
        public string $mode,
        #[SensitiveParameter] public string $apiKey,
    ) {}

    public function isPlatformManaged(): bool
    {
        return $this->mode === 'platform';
    }

    /** @return array<string, string> Keeps the key out of dumps and exception context. */
    public function __debugInfo(): array
    {
        return ['provider' => $this->provider, 'model' => $this->model->code, 'mode' => $this->mode];
    }
}
