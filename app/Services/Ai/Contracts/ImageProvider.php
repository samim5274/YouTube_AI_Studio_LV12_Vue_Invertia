<?php

declare(strict_types=1);

namespace App\Services\Ai\Contracts;

use App\Services\Ai\Data\MediaResult;

interface ImageProvider extends Provider
{
    public function image(string $apiKey, string $model, string $prompt, bool $portrait, string $targetPath): MediaResult;
}
