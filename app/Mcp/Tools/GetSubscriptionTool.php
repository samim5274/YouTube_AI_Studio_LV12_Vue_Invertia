<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Services\Billing\EntitlementService;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
final class GetSubscriptionTool extends TenantTool
{
    protected string $name = 'get_subscription';

    protected string $description = 'Show the current plan, its limits and the renewal date.';

    protected string $scope = 'billing:read';

    protected function execute(array $input): array
    {
        $s = app(EntitlementService::class)->subscription();

        return [
            'plan' => $s?->plan->name, 'status' => $s?->status->value, 'interval' => $s?->interval, 'period_end' => $s?->current_period_end->toIso8601String(),
            'limits' => $s?->plan->only(['max_channels', 'max_members', 'daily_video_limit', 'monthly_credits', 'max_video_duration_seconds', 'max_concurrent_jobs']),
        ];
    }
}
