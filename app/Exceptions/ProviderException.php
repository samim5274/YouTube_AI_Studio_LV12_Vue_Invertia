<?php

declare(strict_types=1);

namespace App\Exceptions;

use Illuminate\Http\Client\Response;
use RuntimeException;

class ProviderException extends RuntimeException
{
    final public function __construct(string $message, public readonly string $errorCode, public readonly bool $retryable = false, public readonly ?int $retryAfter = null)
    {
        parent::__construct($message);
    }

    /** Response bodies can echo prompts or keys, so only the status is reported. */
    public static function fromResponse(string $provider, Response $response): static
    {
        $status = $response->status();
        $code = match (true) {
            $status === 401, $status === 403 => 'invalid_credentials',
            $status === 402 => 'provider_billing',
            $status === 429 => 'rate_limited',
            $status >= 500 => 'provider_unavailable',
            default => 'request_rejected',
        };
        $retryAfter = $response->header('Retry-After');

        return new static("{$provider} returned HTTP {$status}.", $code, $status === 429 || $status >= 500, is_numeric($retryAfter) ? min((int) $retryAfter, 900) : null);
    }
}
