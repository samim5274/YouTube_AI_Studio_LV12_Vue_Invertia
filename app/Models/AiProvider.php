<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class AiProvider extends PlatformModel
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'commercial_use_confirmed_at' => 'datetime',
            'is_active' => 'boolean',
            'last_checked_at' => 'datetime',
        ];
    }

    /** @return HasMany<AiModel, $this> */
    public function models(): HasMany
    {
        return $this->hasMany(AiModel::class, 'provider_id');
    }
}
