<?php

declare(strict_types=1);

namespace App\Services\Production;

use App\Models\PipelineStage;
use App\Models\WorkflowLog;

/** A handler's view of its own execution: progress, heartbeat and log. */
final class StageRun
{
    public function __construct(public readonly PipelineStage $record) {}

    public function progress(int $percent): void
    {
        $this->record->update(['progress' => max(0, min(100, $percent)), 'heartbeat_at' => now()]);
    }

    public function heartbeat(): void
    {
        $this->record->update(['heartbeat_at' => now()]);
    }

    public function log(string $message, string $level = 'info'): void
    {
        WorkflowLog::query()->create([
            'video_project_id' => $this->record->video_project_id, 'stage' => $this->record->stage->value,
            'level' => $level, 'message' => $message, 'created_at' => now(),
        ]);
    }
}
