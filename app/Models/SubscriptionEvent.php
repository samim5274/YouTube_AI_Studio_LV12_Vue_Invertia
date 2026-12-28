<?php

declare(strict_types=1);

namespace App\Models;

class SubscriptionEvent extends TenantModel
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'data' => 'array',
        ];
    }
}
