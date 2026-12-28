<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VideoScriptVersion extends TenantModel
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'scenes' => 'array',
            'claims' => 'array',
        ];
    }

    /** @return BelongsTo<VideoScript, $this> */
    public function script(): BelongsTo
    {
        return $this->belongsTo(VideoScript::class, 'video_script_id');
    }
}
