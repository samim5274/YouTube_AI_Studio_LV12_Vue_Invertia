<?php

declare(strict_types=1);

namespace App\Services\Ai\Contracts;

use App\Services\Ai\Data\MediaResult;

interface SpeechProvider extends Provider
{
    /** @param array<string, mixed> $settings */
    public function synthesize(string $apiKey, string $model, string $text, string $voiceId, string $language, array $settings, string $targetPath): MediaResult;
}
