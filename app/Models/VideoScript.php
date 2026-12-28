<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class VideoScript extends TenantModel
{
    /** @return HasMany<VideoScriptVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(VideoScriptVersion::class, 'video_script_id');
    }
}
