<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TenantAiSetting extends TenantModel
{
    protected $hidden = ['credentials'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'commercial_use_confirmed_at' => 'datetime',
            'credentials' => 'encrypted',
            'models' => 'array',
            'is_enabled' => 'boolean',
            'last_tested_at' => 'datetime',
            'rotated_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<AiProvider, $this> */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(AiProvider::class, 'provider_id');
    }
}
