<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\ProjectStatus;
use App\Enums\Stage;
use App\Exceptions\ContentQuarantined;
use App\Exceptions\DomainException;
use App\Exceptions\ProviderException;
use App\Exceptions\StageWaiting;
use App\Models\AutomationSetting;
use App\Models\CreditTransaction;
use App\Models\PipelineStage;
use App\Models\VideoProject;
use App\Services\Billing\CreditService;
use App\Services\Billing\EntitlementService;
use App\Services\Billing\UsageService;
use App\Services\Production\PipelineOrchestrator;
use App\Services\Production\StageHandler;
use App\Services\Production\StagePricing;
use App\Services\Production\StageRun;
use App\Services\Production\Stages;
use App\Services\SecretFilter;
use App\Tenancy\TenantAwareJob;
use App\Tenancy\TenantContext;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Runs one production stage. Attempts are counted on the stage row rather than by
 * the queue, so waiting for a rate limit or for YouTube never uses one up.
 */
class RunPipelineStage implements ShouldQueue
{
    use Queueable;

    private const MAX_ATTEMPTS = 4;

    private const BACKOFF = [30, 120, 600];

    /** @var array<string, class-string<StageHandler>> */
    private const HANDLERS = [
        'research' => Stages\ResearchStage::class, 'script' => Stages\ScriptStage::class, 'voice' => Stages\VoiceStage::class,
        'visuals' => Stages\VisualsStage::class, 'render' => Stages\RenderStage::class, 'thumbnail' => Stages\ThumbnailStage::class,
        'metadata' => Stages\MetadataStage::class, 'quality' => Stages\QualityStage::class,
        'publish' => Stages\PublishStage::class, 'confirm' => Stages\ConfirmStage::class,
    ];

    /** Unlimited for the queue; see MAX_ATTEMPTS. */
    public int $tries = 0;

    public int $timeout;

    public function __construct(
        public readonly string $tenantId,
        public readonly string $stageId,
        public readonly int $run,
        Stage $stage,
    ) {
        $this->timeout = $stage->timeout();
        $this->onQueue($stage->queue());
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [new TenantAwareJob($this->tenantId)];
    }

    public function retryUntil(): DateTimeInterface
    {
        return now()->addDays(3);
    }

    /** @return list<string> */
    public function tags(): array
    {
        return ['tenant:'.$this->tenantId, 'stage:'.$this->stageId];
    }

    public function handle(TenantContext $context, PipelineOrchestrator $orchestrator, CreditService $credits, StagePricing $pricing, EntitlementService $entitlements, UsageService $usage): void
    {
        // Held for the whole run and released by expiry if the worker dies.
        $lock = Cache::lock('pipeline-stage:'.$this->stageId, $this->timeout + 60);
        if (! $lock->get()) {
            $this->release(30);

            return;
        }

        try {
            $record = $this->claim($context, $entitlements);
            if ($record === null) {
                return;
            }
            $project = $record->project;
            $run = new StageRun($record);

            try {
                $this->charge($project, $record, $credits, $pricing);
                app(self::HANDLERS[$record->stage->value])->handle($project, $run);
                DB::transaction(function () use ($record, $orchestrator, $usage): void {
                    $project = VideoProject::query()->whereKey($record->video_project_id)->lockForUpdate()->firstOrFail();
                    $record->update(['status' => 'completed', 'progress' => 100, 'finished_at' => now(), 'error' => null]);
                    $usage->record('stage.'.$record->stage->value, 1, 'stage:'.$record->id.':'.$record->run, $project->id);
                    // Cancelled while running: keep the result, start nothing new.
                    if ($project->status === ProjectStatus::Processing) {
                        $orchestrator->advance($project, $record->stage);
                    }
                });
            } catch (Throwable $e) {
                $this->recover($e, $project, $record, $run, $credits);
            }
        } finally {
            $lock->release();
        }
    }

    private function claim(TenantContext $context, EntitlementService $entitlements): ?PipelineStage
    {
        // One claim at a time per workspace, so the concurrency limit is exact.
        return Cache::lock($context->cacheKey('stage-claim'), 15)->block(10, function () use ($entitlements): ?PipelineStage {
            $record = PipelineStage::query()->with('project')->find($this->stageId);
            // Superseded by a newer run, finished, cancelled or deleted: nothing to do.
            if ($record === null || $record->run !== $this->run || ! in_array($record->status, ['queued', 'running'], true) || $record->project?->status !== ProjectStatus::Processing) {
                return null;
            }
            // Confirm only reads back a video that is already uploaded, so it may always finish.
            if ($record->stage !== Stage::Confirm && ! $entitlements->isUsable()) {
                $record->update(['status' => 'paused']);
                $record->project->update(['status' => ProjectStatus::Paused, 'failure_code' => 'subscription_inactive', 'failure_message' => 'Waiting for an active subscription.']);

                return null;
            }
            if ($record->stage !== Stage::Confirm && ! $entitlements->hasJobCapacity($record->id)) {
                $this->release(30);

                return null;
            }
            // Only a worker that died mid-stage leaves "running" behind with every attempt used.
            if ($record->attempts >= self::MAX_ATTEMPTS) {
                $this->markFailed($record->project, $record, 'worker_lost', 'This step stopped unexpectedly several times.', app(CreditService::class));

                return null;
            }
            $record->update(['status' => 'running', 'attempts' => $record->attempts + 1, 'started_at' => $record->started_at ?? now(), 'heartbeat_at' => now()]);

            return $record;
        });
    }

    private function charge(VideoProject $project, PipelineStage $record, CreditService $credits, StagePricing $pricing): void
    {
        $key = $this->creditKey($record);
        if (CreditTransaction::query()->where('idempotency_key', $key)->exists()) {
            return;
        }
        $cost = $pricing->cost($project, $record->stage);
        if ($cost === 0) {
            return;
        }
        $budget = $project->created_by === null ? AutomationSetting::query()->value('daily_credit_budget') : null;
        if ($budget !== null) {
            $spent = -(int) CreditTransaction::query()->whereIn('type', ['debit', 'refund'])->where('created_at', '>=', now()->startOfDay())->sum('amount');
            if ($spent + $cost > $budget) {
                throw new StageWaiting('The daily credit budget is used up.', 3600);
            }
        }
        $credits->debit($cost, $key, ucfirst($record->stage->value).' for "'.$project->title.'"', $project->id);
    }

    private function recover(Throwable $e, VideoProject $project, PipelineStage $record, StageRun $run, CreditService $credits): void
    {
        if ($e instanceof StageWaiting) {
            $record->update(['status' => 'queued', 'attempts' => max(0, $record->attempts - 1), 'error' => $e->getMessage()]);
            $this->release($e->seconds);

            return;
        }
        if ($e instanceof ContentQuarantined) {
            $record->update(['status' => 'failed', 'error' => $e->getMessage(), 'finished_at' => now()]);
            $project->update(['status' => ProjectStatus::Quarantined, 'failure_code' => 'safety_checks_failed', 'failure_message' => $e->getMessage()]);
            $run->log($e->getMessage(), 'warning');

            return;
        }

        $permanent = $e instanceof DomainException || ($e instanceof ProviderException && ! $e->retryable);
        $code = $e instanceof DomainException || $e instanceof ProviderException ? $e->errorCode : 'internal_error';
        // Unexpected errors go to the log; customers see a plain sentence.
        $message = $code === 'internal_error' ? 'Something went wrong while running this step.' : app(SecretFilter::class)->text($e->getMessage());
        if ($code === 'internal_error') {
            report($e);
        }
        if (! $permanent && $record->attempts < self::MAX_ATTEMPTS) {
            $delay = $e instanceof ProviderException && $e->retryAfter !== null ? $e->retryAfter : self::BACKOFF[$record->attempts - 1];
            $record->update(['status' => 'queued', 'error' => $message]);
            $run->log("{$message} Trying again in {$delay} seconds.", 'warning');
            $this->release($delay);

            return;
        }
        $run->log($message, 'error');
        $this->markFailed($project, $record, $code, $message, $credits);
    }

    private function markFailed(VideoProject $project, PipelineStage $record, string $code, string $message, CreditService $credits): void
    {
        DB::transaction(function () use ($project, $record, $code, $message, $credits): void {
            $record->update(['status' => 'failed', 'error' => $message, 'finished_at' => now()]);
            $project->update(['status' => ProjectStatus::Failed, 'failure_code' => $code, 'failure_message' => $message]);
            $debit = CreditTransaction::query()->where('idempotency_key', $this->creditKey($record))->first();
            if ($debit !== null) {
                $credits->refund($debit, 'Refund: '.$record->stage->value.' failed');
            }
        });
    }

    private function creditKey(PipelineStage $record): string
    {
        return 'stage:'.$record->id.':'.$record->run;
    }
}
