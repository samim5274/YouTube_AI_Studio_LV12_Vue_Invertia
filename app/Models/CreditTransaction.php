<?php

declare(strict_types=1);

namespace App\Models;

class CreditTransaction extends TenantModel
{
    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
            'amount' => 'integer',
            'balance_after' => 'integer',
        ];
    }
}
