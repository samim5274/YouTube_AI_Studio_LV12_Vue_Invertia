<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChannelNiche extends TenantModel
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'last_used_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Niche, $this> */
    public function niche(): BelongsTo
    {
        return $this->belongsTo(Niche::class, 'niche_id');
    }
}
