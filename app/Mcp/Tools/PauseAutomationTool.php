<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Services\Automation\AutomationPlanner;

final class PauseAutomationTool extends TenantTool
{
    protected string $name = 'pause_automation';

    protected string $description = 'Stop creating new automatic videos. Work already in progress finishes.';

    protected string $scope = 'automation:write';

    protected bool $mutates = true;

    protected function execute(array $input): array
    {
        $s = app(AutomationPlanner::class)->setEnabled(false);

        return $s->only(['enabled', 'daily_video_target', 'long_form_target', 'shorts_target', 'daily_credit_budget', 'auto_publish', 'timezone', 'paused_reason']);
    }
}
