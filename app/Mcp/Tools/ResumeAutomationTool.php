<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Services\Automation\AutomationPlanner;

final class ResumeAutomationTool extends TenantTool
{
    protected string $name = 'resume_automation';

    protected string $description = 'Start creating automatic videos again.';

    protected string $scope = 'automation:write';

    protected bool $mutates = true;

    protected function execute(array $input): array
    {
        $s = app(AutomationPlanner::class)->setEnabled(true);

        return $s->only(['enabled', 'daily_video_target', 'long_form_target', 'shorts_target', 'daily_credit_budget', 'auto_publish', 'timezone', 'paused_reason']);
    }
}
