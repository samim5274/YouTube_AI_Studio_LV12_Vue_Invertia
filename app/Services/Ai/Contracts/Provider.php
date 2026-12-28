<?php

declare(strict_types=1);

namespace App\Services\Ai\Contracts;

interface Provider
{
    /** Checks the credential with a call that generates nothing. Throws ProviderException on failure. */
    public function testConnection(string $apiKey): void;
}
