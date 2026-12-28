<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\VideoPublication;
use App\Services\Analytics\AnalyticsService;
use App\Services\Automation\AutomationPlanner;
use App\Services\Billing\SubscriptionService;
use App\Services\Production\PipelineRecovery;
use App\Services\Youtube\VideoPublisher;
use App\Tenancy\TenantAwareJob;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use InvalidArgumentException;

/** One scheduled task for one workspace, so a failure in one never affects the others. */
class RunTenantTask implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public const TASKS = ['subscription', 'automation', 'recover', 'scheduled-videos', 'analytics'];

    public int $tries = 2;

    public int $timeout = 600;

    public int $uniqueFor = 900;

    public function __construct(public readonly string $tenantId, public readonly string $task)
    {
        $this->onQueue($task === 'analytics' ? 'analytics' : 'maintenance');
    }

    public function uniqueId(): string
    {
        return $this->tenantId.':'.$this->task;
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [new TenantAwareJob($this->tenantId)];
    }

    public function handle(): void
    {
        match ($this->task) {
            'subscription' => app(SubscriptionService::class)->tick(),
            'automation' => app(AutomationPlanner::class)->run(),
            'recover' => app(PipelineRecovery::class)->run(),
            'scheduled-videos' => $this->syncScheduledVideos(),
            'analytics' => app(AnalyticsService::class)->sync(),
            default => throw new InvalidArgumentException('Unknown task.'),
        };
    }

    private function syncScheduledVideos(): void
    {
        VideoPublication::query()->with(['channel', 'project'])->where('status', 'scheduled')->where('publish_at', '<=', now())->get()
            ->each(fn (VideoPublication $p) => rescue(fn () => app(VideoPublisher::class)->syncScheduled($p)));
    }
}
