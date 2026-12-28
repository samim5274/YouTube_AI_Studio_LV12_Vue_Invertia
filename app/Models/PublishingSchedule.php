<?php

declare(strict_types=1);

namespace App\Models;

class PublishingSchedule extends TenantModel
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }
}
