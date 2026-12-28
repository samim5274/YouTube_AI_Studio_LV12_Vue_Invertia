<?php

declare(strict_types=1);

namespace App\Services\Ai\Contracts;

use App\Services\Ai\Data\MediaResult;
use Closure;

interface VideoProvider extends Provider
{
    /** @param Closure(): void $heartbeat called while waiting on the provider */
    public function video(string $apiKey, string $model, string $prompt, int $seconds, bool $portrait, string $targetPath, Closure $heartbeat): MediaResult;
}
