<?php

declare(strict_types=1);

namespace App\Models;

class AiPromptTemplate extends TenantModel
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }
}
