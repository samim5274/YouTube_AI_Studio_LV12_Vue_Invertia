<?php

declare(strict_types=1);

namespace App\Services\Youtube;

/** What YouTube says about an upload session: finished, partly received, or gone. */
final readonly class UploadState
{
    public function __construct(public ?string $videoId = null, public int $offset = 0, public bool $gone = false) {}
}
