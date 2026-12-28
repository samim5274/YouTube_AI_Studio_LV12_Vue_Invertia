<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VideoPublication extends TenantModel
{
    protected $hidden = ['upload_session'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'upload_session' => 'encrypted',
            'bytes_sent' => 'boolean',
            'thumbnail_set' => 'boolean',
            'publish_at' => 'datetime',
            'published_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<VideoProject, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(VideoProject::class, 'video_project_id');
    }

    /** @return BelongsTo<YoutubeChannel, $this> */
    public function channel(): BelongsTo
    {
        return $this->belongsTo(YoutubeChannel::class, 'youtube_channel_id');
    }
}
