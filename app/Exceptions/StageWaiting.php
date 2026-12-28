<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/** Nothing is wrong; the stage should look again later. Does not count as an attempt. */
class StageWaiting extends RuntimeException
{
    public function __construct(string $message, public readonly int $seconds)
    {
        parent::__construct($message);
    }
}
