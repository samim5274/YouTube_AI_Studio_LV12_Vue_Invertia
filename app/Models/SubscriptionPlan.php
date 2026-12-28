<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\SoftDeletes;

class SubscriptionPlan extends PlatformModel
{
    use SoftDeletes;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'allowed_providers' => 'array',
            'features' => 'array',
            'analytics_access' => 'boolean',
            'mcp_access' => 'boolean',
            'is_active' => 'boolean',
        ];
    }
}
