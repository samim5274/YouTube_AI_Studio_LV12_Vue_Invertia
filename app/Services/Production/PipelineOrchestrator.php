<?php

declare(strict_types=1);

namespace App\Services\Production;

use App\Enums\ProjectStatus;
use App\Enums\Stage;
use App\Exceptions\DomainException;
use App\Jobs\RunPipelineStage;
use App\Models\PipelineStage;
use App\Models\VideoProject;
use App\Services\Billing\EntitlementService;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/** Owns every project state change. Handlers do the work; this decides what happens next. */
final class PipelineOrchestrator
{
    public function __construct(private readonly EntitlementService $entitlements) {}

    /** Queues a stage and, unless $until is given, everything after it. */
    public function start(VideoProject $project, Stage $from, ?Stage $until = null): PipelineStage
    {
        $this->entitlements->assertUsable();

        return DB::transaction(function () use ($project, $from, $until): PipelineStage {
            $locked = VideoProject::query()->whereKey($project->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === ProjectStatus::Processing) {
                throw new DomainException('This video is already being produced.', 'already_processing');
            }
            $uploaded = $locked->publication()->whereNotNull('youtube_video_id')->exists();
            if ($uploaded && Stage::Publish->isAfter($from)) {
                throw new DomainException('This video is already on YouTube and cannot be rebuilt.', 'already_uploaded');
            }
            $this->assertPrerequisites($locked, $from);
            $locked->update(['stop_after' => $until, 'failure_code' => null, 'failure_message' => null]);

            return $this->queue($locked, $from);
        });
    }

    public function retry(VideoProject $project): PipelineStage
    {
        if (! in_array($project->status, [ProjectStatus::Failed, ProjectStatus::Quarantined], true)) {
            throw new DomainException('Only failed or held videos can be retried.', 'not_retryable');
        }

        return $this->start($project, $project->current_stage ?? Stage::Research, $project->stop_after);
    }

    /** Publishes a finished video. The safety checks always run again first. */
    public function publish(VideoProject $project, ?CarbonInterface $at = null): PipelineStage
    {
        if ($project->status !== ProjectStatus::Ready) {
            throw new DomainException('Only videos that passed their checks can be published.', 'not_ready');
        }

        return DB::transaction(function () use ($project, $at): PipelineStage {
            $project->update(['scheduled_publish_at' => $at?->copy()->utc(), 'auto_publish' => true]);

            return $this->start($project, Stage::Quality);
        });
    }

    public function cancel(VideoProject $project): void
    {
        DB::transaction(function () use ($project): void {
            $locked = VideoProject::query()->whereKey($project->id)->lockForUpdate()->firstOrFail();
            if ($locked->current_stage === Stage::Publish || $locked->current_stage === Stage::Confirm) {
                throw new DomainException('Publishing has started, so this video can no longer be cancelled here.', 'publishing_started');
            }
            if (! in_array($locked->status, [ProjectStatus::Processing, ProjectStatus::Paused], true)) {
                throw new DomainException('This video is not in production.', 'not_processing');
            }
            $locked->update(['status' => ProjectStatus::Failed, 'failure_code' => 'cancelled', 'failure_message' => 'Cancelled.']);
        });
    }

    public function resumePaused(VideoProject $project): void
    {
        DB::transaction(function () use ($project): void {
            $locked = VideoProject::query()->whereKey($project->id)->where('status', ProjectStatus::Paused)->lockForUpdate()->first();
            if ($locked?->current_stage !== null) {
                $this->queue($locked, $locked->current_stage);
            }
        });
    }

    /** Called by the job inside its transaction once a stage has finished. */
    public function advance(VideoProject $project, Stage $finished): void
    {
        $next = $finished->next();
        // Confirm sets the final scheduled or published status itself.
        if ($next === null) {
            return;
        }
        if ($project->stop_after === $finished || ($next === Stage::Publish && ! $project->auto_publish && $project->stop_after === null)) {
            $project->update(['status' => $finished === Stage::Quality ? ProjectStatus::Ready : ProjectStatus::Draft, 'stop_after' => null]);

            return;
        }
        $this->queue($project, $next);
    }

    private function queue(VideoProject $project, Stage $stage): PipelineStage
    {
        $record = PipelineStage::query()->firstOrNew(['video_project_id' => $project->id, 'stage' => $stage->value]);
        $record->fill([
            'status' => 'queued', 'run' => $record->exists ? $record->run + 1 : 1, 'attempts' => 0, 'progress' => 0,
            'error' => null, 'heartbeat_at' => null, 'started_at' => null, 'finished_at' => null,
        ])->save();
        $project->update(['status' => ProjectStatus::Processing, 'current_stage' => $stage]);
        RunPipelineStage::dispatch($project->tenant_id, $record->id, $record->run, $stage)->afterCommit();

        return $record;
    }

    private function assertPrerequisites(VideoProject $project, Stage $from): void
    {
        $missing = match ($from) {
            Stage::Research => false,
            Stage::Script => $project->topic?->researches()->exists() !== true,
            Stage::Voice, Stage::Visuals, Stage::Thumbnail, Stage::Metadata => $project->currentScript() === null,
            Stage::Render => $project->currentScript() === null || $project->latestAsset('voice') === null,
            Stage::Quality => $project->latestAsset('render') === null || $project->metadata()->doesntExist(),
            Stage::Publish => $project->qualityChecks()->doesntExist(),
            Stage::Confirm => $project->publication()->whereNotNull('youtube_video_id')->doesntExist(),
        };
        if ($missing) {
            throw new DomainException('An earlier production step has to finish first.', 'missing_prerequisite');
        }
    }
}
