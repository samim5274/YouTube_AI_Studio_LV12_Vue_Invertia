<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

class ContentQuarantined extends RuntimeException
{
    /** @param list<string> $failedChecks */
    public function __construct(public readonly array $failedChecks)
    {
        parent::__construct('Held back by safety checks: '.implode(', ', $failedChecks).'.');
    }
}
