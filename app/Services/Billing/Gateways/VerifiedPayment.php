<?php

declare(strict_types=1);

namespace App\Services\Billing\Gateways;

final readonly class VerifiedPayment
{
    /** @param array<string, mixed> $payload */
    public function __construct(
        public string $eventId,
        public string $reference,
        public bool $paid,
        public string $gatewayReference,
        public int $amountMinor,
        public string $currency,
        public bool $needsReview = false,
        public ?string $failureReason = null,
        public array $payload = [],
    ) {}
}
