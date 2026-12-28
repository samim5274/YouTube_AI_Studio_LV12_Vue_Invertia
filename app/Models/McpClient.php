<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class McpClient extends TenantModel
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'revoked_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return HasMany<McpAccessToken, $this> */
    public function tokens(): HasMany
    {
        return $this->hasMany(McpAccessToken::class, 'mcp_client_id');
    }
}
