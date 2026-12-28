<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class YoutubeChannel extends TenantModel
{
    use SoftDeletes;

    /** @return HasOne<YoutubeChannelToken, $this> */
    public function token(): HasOne
    {
        return $this->hasOne(YoutubeChannelToken::class, 'youtube_channel_id');
    }

    /** @return HasOne<YoutubeChannelSetting, $this> */
    public function settings(): HasOne
    {
        return $this->hasOne(YoutubeChannelSetting::class, 'youtube_channel_id');
    }

    /** @return HasMany<PublishingSchedule, $this> */
    public function schedules(): HasMany
    {
        return $this->hasMany(PublishingSchedule::class, 'youtube_channel_id');
    }

    /** @return HasMany<ChannelNiche, $this> */
    public function channelNiches(): HasMany
    {
        return $this->hasMany(ChannelNiche::class, 'youtube_channel_id');
    }

    /** @return HasMany<VideoProject, $this> */
    public function projects(): HasMany
    {
        return $this->hasMany(VideoProject::class, 'youtube_channel_id');
    }
}
