<?php

declare(strict_types=1);

namespace App\Models;

class PaymentRefund extends TenantModel
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'amount_minor' => 'integer',
        ];
    }
}
