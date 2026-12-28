<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Services\Automation\AutomationPlanner;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
final class GetAutomationStatusTool extends TenantTool
{
    protected string $name = 'get_automation_status';

    protected string $description = 'Show the automation settings and whether automation is running.';

    protected string $scope = 'automation:read';

    protected function execute(array $input): array
    {
        $s = app(AutomationPlanner::class)->settings();

        return $s->only(['enabled', 'daily_video_target', 'long_form_target', 'shorts_target', 'daily_credit_budget', 'auto_publish', 'timezone', 'paused_reason']);
    }
}
