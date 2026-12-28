<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ProjectStatus;
use App\Enums\Stage;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class VideoProject extends TenantModel
{
    use SoftDeletes;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => ProjectStatus::class,
            'current_stage' => Stage::class,
            'stop_after' => Stage::class,
            'auto_publish' => 'boolean',
            'target_duration_seconds' => 'integer',
            'scheduled_publish_at' => 'datetime',
        ];
    }

    public function isShort(): bool
    {
        return $this->format === 'short';
    }

    /** @return BelongsTo<YoutubeChannel, $this> */
    public function channel(): BelongsTo
    {
        return $this->belongsTo(YoutubeChannel::class, 'youtube_channel_id');
    }

    /** @return BelongsTo<Niche, $this> */
    public function niche(): BelongsTo
    {
        return $this->belongsTo(Niche::class);
    }

    /** @return BelongsTo<ContentTopic, $this> */
    public function topic(): BelongsTo
    {
        return $this->belongsTo(ContentTopic::class, 'content_topic_id');
    }

    /** @return HasMany<PipelineStage, $this> */
    public function stages(): HasMany
    {
        return $this->hasMany(PipelineStage::class);
    }

    /** @return HasMany<WorkflowLog, $this> */
    public function logs(): HasMany
    {
        return $this->hasMany(WorkflowLog::class);
    }

    /** @return HasOne<VideoScript, $this> */
    public function script(): HasOne
    {
        return $this->hasOne(VideoScript::class);
    }

    /** @return HasMany<VideoAsset, $this> */
    public function assets(): HasMany
    {
        return $this->hasMany(VideoAsset::class);
    }

    /** @return HasOne<VideoMetadata, $this> */
    public function metadata(): HasOne
    {
        return $this->hasOne(VideoMetadata::class);
    }

    /** @return HasOne<VideoPublication, $this> */
    public function publication(): HasOne
    {
        return $this->hasOne(VideoPublication::class);
    }

    /** @return HasMany<QualityCheck, $this> */
    public function qualityChecks(): HasMany
    {
        return $this->hasMany(QualityCheck::class);
    }

    /** @return HasMany<CopyrightCheck, $this> */
    public function copyrightChecks(): HasMany
    {
        return $this->hasMany(CopyrightCheck::class);
    }

    /** @return HasMany<ContentReview, $this> */
    public function reviews(): HasMany
    {
        return $this->hasMany(ContentReview::class);
    }

    public function currentScript(): ?VideoScriptVersion
    {
        $script = $this->script()->first();

        return $script?->versions()->where('version', $script->current_version)->first();
    }

    /** Newest asset of a kind; a rerun supersedes earlier output. */
    public function latestAsset(string $kind): ?VideoAsset
    {
        return $this->assets()->where('kind', $kind)->latest('created_at')->latest('id')->first();
    }
}
