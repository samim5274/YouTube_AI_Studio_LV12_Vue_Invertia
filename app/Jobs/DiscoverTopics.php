<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\Stage;
use App\Models\ContentPlan;
use App\Models\ContentTopic;
use App\Models\CreditTransaction;
use App\Models\Niche;
use App\Models\VideoProject;
use App\Models\YoutubeChannel;
use App\Services\Billing\CreditService;
use App\Services\Billing\EntitlementService;
use App\Services\Production\StagePricing;
use App\Services\Production\TopicService;
use App\Tenancy\TenantAwareJob;
use App\Tenancy\TenantContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Throwable;

/** Finds topics for the calendar. The caller can follow it by its request ID. */
class DiscoverTopics implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $backoff = 60;

    public int $timeout = 300;

    public function __construct(
        public readonly string $tenantId, public readonly string $requestId, public readonly string $channelId,
        public readonly ?string $nicheId, public readonly string $format, public readonly int $count, public readonly ?string $planId = null,
    ) {
        $this->onQueue('research');
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [new TenantAwareJob($this->tenantId)];
    }

    public function handle(TenantContext $context, TopicService $topics, CreditService $credits, StagePricing $pricing, EntitlementService $entitlements): void
    {
        $entitlements->assertUsable();
        $channel = YoutubeChannel::query()->findOrFail($this->channelId);
        $cost = $pricing->cost(new VideoProject, Stage::Research);
        if ($cost > 0) {
            $credits->debit($cost, 'topics:'.$this->requestId, 'Topic ideas for '.$channel->title);
        }
        $found = $topics->discover($channel, $this->nicheId ? Niche::query()->find($this->nicheId) : null, $this->format, $this->count, planId: $this->planId);
        if ($this->planId !== null) {
            $start = ContentPlan::query()->findOrFail($this->planId)->starts_on;
            $found->each(fn (ContentTopic $topic, int $day) => $topic->update(['scheduled_for' => $start->copy()->addDays($day)]));
        }
        Cache::put($context->cacheKey('topics:'.$this->requestId), ['status' => 'completed', 'created' => $found->count()], 3600);
    }

    public function failed(?Throwable $e): void
    {
        (new TenantAwareJob($this->tenantId))->handle($this, function (): void {
            $debit = CreditTransaction::query()->where('idempotency_key', 'topics:'.$this->requestId)->first();
            if ($debit !== null) {
                app(CreditService::class)->refund($debit, 'Refund: topic search failed');
            }
            Cache::put(app(TenantContext::class)->cacheKey('topics:'.$this->requestId), ['status' => 'failed'], 3600);
        });
    }
}
