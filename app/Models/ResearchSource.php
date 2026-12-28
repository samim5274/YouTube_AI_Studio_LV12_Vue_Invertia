<?php

declare(strict_types=1);

namespace App\Models;

class ResearchSource extends TenantModel
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'is_valid' => 'boolean',
            'accessed_at' => 'datetime',
        ];
    }
}
