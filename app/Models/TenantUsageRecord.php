<?php

declare(strict_types=1);

namespace App\Models;

class TenantUsageRecord extends TenantModel
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
        ];
    }
}
