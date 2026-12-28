<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ContentTopic extends TenantModel
{
    use SoftDeletes;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'score_breakdown' => 'array',
            'scheduled_for' => 'date:Y-m-d',
        ];
    }

    /** @return BelongsTo<YoutubeChannel, $this> */
    public function channel(): BelongsTo
    {
        return $this->belongsTo(YoutubeChannel::class, 'youtube_channel_id');
    }

    /** @return BelongsTo<Niche, $this> */
    public function niche(): BelongsTo
    {
        return $this->belongsTo(Niche::class, 'niche_id');
    }

    /** @return HasMany<TopicResearch, $this> */
    public function researches(): HasMany
    {
        return $this->hasMany(TopicResearch::class, 'content_topic_id');
    }
}
