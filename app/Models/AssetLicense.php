<?php

declare(strict_types=1);

namespace App\Models;

class AssetLicense extends TenantModel
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'commercial_use' => 'boolean',
        ];
    }
}
