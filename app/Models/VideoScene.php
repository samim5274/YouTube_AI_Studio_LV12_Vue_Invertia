<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VideoScene extends TenantModel
{
    /** @return BelongsTo<VideoAsset, $this> */
    public function voiceAsset(): BelongsTo
    {
        return $this->belongsTo(VideoAsset::class, 'voice_asset_id');
    }

    /** @return BelongsTo<VideoAsset, $this> */
    public function visualAsset(): BelongsTo
    {
        return $this->belongsTo(VideoAsset::class, 'visual_asset_id');
    }
}
