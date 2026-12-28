<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Enums\SubscriptionStatus;
use App\Exceptions\DomainException;
use App\Models\PipelineStage;
use App\Models\SubscriptionPlan;
use App\Models\TenantSubscription;
use App\Models\VideoProject;
use App\Models\YoutubeChannel;
use App\Tenancy\TenantContext;
use Carbon\CarbonInterface;

/** Answers "may this workspace do that?" from the plan stored in the database. */
final class EntitlementService
{
    public function __construct(private readonly TenantContext $context) {}

    public function subscription(): ?TenantSubscription
    {
        return TenantSubscription::query()->with('plan')->first();
    }

    public function plan(): SubscriptionPlan
    {
        return $this->subscription()?->plan ?? throw new DomainException('Choose a subscription plan first.', 'no_subscription');
    }

    /** True while the subscription is paid up, in trial or in grace. Dates count even if the scheduler is late. */
    public function isUsable(): bool
    {
        $subscription = $this->subscription();
        if ($subscription === null || ! $subscription->status->allowsUsage() || $this->context->tenant()->status !== 'active') {
            return false;
        }
        if ($subscription->status === SubscriptionStatus::Trialing) {
            return $subscription->current_period_end->isFuture();
        }
        $limit = $subscription->grace_ends_at ?? $subscription->current_period_end->copy()->addDays((int) config('automation.billing.grace_days'));

        return $limit->isFuture();
    }

    public function assertUsable(): void
    {
        if (! $this->isUsable()) {
            throw new DomainException('Your subscription is not active. Renew it to continue generating videos.', 'subscription_inactive');
        }
    }

    public function assertCanAddChannel(): void
    {
        $this->assertUsable();
        if (YoutubeChannel::query()->where('status', '!=', 'disconnected')->count() >= $this->plan()->max_channels) {
            throw new DomainException('Your plan does not allow more YouTube channels.', 'channel_limit');
        }
    }

    public function assertCanAddMember(int $reserved = 0): void
    {
        $this->assertUsable();
        if ($this->context->tenant()->members()->count() + $reserved >= $this->plan()->max_members) {
            throw new DomainException('Your plan does not allow more team members.', 'member_limit');
        }
    }

    /** Call while holding the tenant row lock, so parallel requests cannot both take the last slot. */
    public function assertCanCreateVideo(int $durationSeconds): void
    {
        $this->assertUsable();
        $plan = $this->plan();
        if ($this->videosCreatedSince(now()->startOfDay()) >= $plan->daily_video_limit) {
            throw new DomainException('You have reached your daily video limit.', 'daily_limit');
        }
        if ($durationSeconds > $plan->max_video_duration_seconds) {
            throw new DomainException('That video is longer than your plan allows.', 'duration_limit');
        }
    }

    public function videosCreatedSince(CarbonInterface $since): int
    {
        return VideoProject::query()->withTrashed()->where('created_at', '>=', $since)->count();
    }

    public function hasJobCapacity(?string $exceptStageId = null): bool
    {
        return PipelineStage::query()->where('status', 'running')
            ->when($exceptStageId, fn ($q) => $q->whereKeyNot($exceptStageId))
            ->count() < $this->plan()->max_concurrent_jobs;
    }

    public function allowsProvider(string $code): bool
    {
        $allowed = $this->plan()->allowed_providers;

        return $allowed === null || in_array($code, $allowed, true);
    }

    public function hasFeature(string $feature): bool
    {
        $plan = $this->plan();

        return match ($feature) {
            'analytics' => $plan->analytics_access,
            'mcp' => $plan->mcp_access,
            default => in_array($feature, $plan->features ?? [], true),
        };
    }

    public function assertFeature(string $feature): void
    {
        $this->assertUsable();
        if (! $this->hasFeature($feature)) {
            throw new DomainException('Your plan does not include this feature.', 'feature_unavailable');
        }
    }
}
