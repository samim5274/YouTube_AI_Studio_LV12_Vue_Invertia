<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Stage;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PipelineStage extends TenantModel
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'stage' => Stage::class,
            'heartbeat_at' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<VideoProject, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(VideoProject::class, 'video_project_id');
    }
}
