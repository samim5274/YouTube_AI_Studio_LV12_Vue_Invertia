<?php

declare(strict_types=1);

namespace App\Models;

class UsageLedgerEntry extends TenantModel
{
    protected $table = 'usage_ledger';

    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }
}
