<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class VideoAsset extends TenantModel
{
    use SoftDeletes;

    protected $hidden = ['path', 'disk'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'bytes' => 'integer',
        ];
    }

    /** @return HasOne<AssetLicense, $this> */
    public function license(): HasOne
    {
        return $this->hasOne(AssetLicense::class, 'video_asset_id');
    }
}
