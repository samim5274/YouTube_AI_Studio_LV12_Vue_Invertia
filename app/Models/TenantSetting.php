<?php

declare(strict_types=1);

namespace App\Models;

class TenantSetting extends TenantModel
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'value' => 'json',
        ];
    }
}
