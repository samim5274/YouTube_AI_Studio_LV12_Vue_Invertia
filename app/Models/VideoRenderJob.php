<?php

declare(strict_types=1);

namespace App\Models;

class VideoRenderJob extends TenantModel
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'finished_at' => 'datetime',
        ];
    }
}
