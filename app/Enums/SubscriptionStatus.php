<?php

declare(strict_types=1);

namespace App\Enums;

enum SubscriptionStatus: string
{
    case Trialing = 'trialing';
    case Active = 'active';
    case PastDue = 'past_due';
    case Expired = 'expired';

    /** Past-due keeps access until the grace period ends, when it becomes expired. */
    public function allowsUsage(): bool
    {
        return $this !== self::Expired;
    }
}
