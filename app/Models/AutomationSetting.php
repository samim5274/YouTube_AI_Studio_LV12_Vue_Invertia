<?php

declare(strict_types=1);

namespace App\Models;

class AutomationSetting extends TenantModel
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'auto_publish' => 'boolean',
        ];
    }
}
