<?php

declare(strict_types=1);

namespace App\Models;

class AiUsageLog extends TenantModel
{
    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'success' => 'boolean',
            'created_at' => 'datetime',
        ];
    }
}
