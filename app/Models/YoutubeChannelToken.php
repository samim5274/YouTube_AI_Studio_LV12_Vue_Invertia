<?php

declare(strict_types=1);

namespace App\Models;

class YoutubeChannelToken extends TenantModel
{
    protected $hidden = ['access_token', 'refresh_token'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted',
            'refresh_token' => 'encrypted',
            'scopes' => 'array',
            'expires_at' => 'datetime',
        ];
    }
}
