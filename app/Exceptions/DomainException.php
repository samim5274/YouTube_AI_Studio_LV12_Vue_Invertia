<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/** A rule the user can understand and act on. The message is safe to display. */
class DomainException extends RuntimeException
{
    public function __construct(string $message, public readonly string $errorCode = 'rule_violation')
    {
        parent::__construct($message);
    }
}
