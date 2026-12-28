<?php

declare(strict_types=1);

namespace App\Models;

class VideoMetadata extends TenantModel
{
    protected $table = 'video_metadata';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'tags' => 'array',
            'contains_synthetic_media' => 'boolean',
        ];
    }
}
