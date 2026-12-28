<?php

declare(strict_types=1);

namespace App\Models;

class SupportAccessGrant extends TenantModel
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }
}
