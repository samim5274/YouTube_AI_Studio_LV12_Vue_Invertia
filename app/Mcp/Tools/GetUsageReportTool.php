<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Models\AiUsageLog;
use App\Services\Billing\CreditService;
use App\Services\Billing\UsageService;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
final class GetUsageReportTool extends TenantTool
{
    protected string $name = 'get_usage_report';

    protected string $description = 'Show AI usage by provider this month.';

    protected string $scope = 'billing:read';

    protected function execute(array $input): array
    {
        $providers = AiUsageLog::query()->where('created_at', '>=', now()->startOfMonth())->groupBy('provider', 'capability')
            ->selectRaw('provider, capability, count(*) as calls, sum(case when success then 0 else 1 end) as failures')->toBase()->get()->map(fn (object $r): array => (array) $r)->all();

        return ['credits_remaining' => app(CreditService::class)->balance(), 'this_month' => app(UsageService::class)->currentMonth(), 'providers' => $providers];
    }
}
