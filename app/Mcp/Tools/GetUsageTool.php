<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Services\Billing\UsageService;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
final class GetUsageTool extends TenantTool
{
    protected string $name = 'get_usage';

    protected string $description = "Show this month's usage counters.";

    protected string $scope = 'account:read';

    protected function execute(array $input): array
    {
        return ['this_month' => app(UsageService::class)->currentMonth()];
    }
}
