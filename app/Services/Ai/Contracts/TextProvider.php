<?php

declare(strict_types=1);

namespace App\Services\Ai\Contracts;

use App\Services\Ai\Data\TextRequest;
use App\Services\Ai\Data\TextResult;

interface TextProvider extends Provider
{
    public function generate(string $apiKey, string $model, TextRequest $request): TextResult;
}
