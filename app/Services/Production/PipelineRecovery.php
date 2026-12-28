<?php

declare(strict_types=1);

namespace App\Services\Production;

use App\Enums\ProjectStatus;
use App\Jobs\RunPipelineStage;
use App\Models\PipelineStage;
use App\Models\VideoProject;
use App\Services\Billing\EntitlementService;

/** Restarts work lost to a crashed worker or a flushed queue, and work paused for billing. */
final class PipelineRecovery
{
    public function __construct(private readonly EntitlementService $entitlements, private readonly PipelineOrchestrator $orchestrator) {}

    public function run(): int
    {
        $recovered = 0;
        $stages = PipelineStage::query()->whereIn('status', ['running', 'queued'])
            ->whereHas('project', fn ($q) => $q->where('status', ProjectStatus::Processing))->get();
        foreach ($stages as $record) {
            $limit = $record->status === 'running' ? $record->stage->timeout() + (int) config('automation.stale_margin_seconds') : 3 * 3600;
            if (($record->heartbeat_at ?? $record->updated_at)->copy()->addSeconds($limit)->isFuture() || $record->updated_at->copy()->addSeconds($limit)->isFuture()) {
                continue;
            }
            // Same run number: if the first job is still alive, the stage lock lets only one proceed.
            $record->touch();
            RunPipelineStage::dispatch($record->tenant_id, $record->id, $record->run, $record->stage);
            $recovered++;
        }
        if ($this->entitlements->isUsable()) {
            foreach (VideoProject::query()->where('status', ProjectStatus::Paused)->get() as $project) {
                $this->orchestrator->resumePaused($project);
                $recovered++;
            }
        }

        return $recovered;
    }
}
