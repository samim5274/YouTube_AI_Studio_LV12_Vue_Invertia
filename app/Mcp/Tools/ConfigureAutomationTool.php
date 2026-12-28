<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Services\Automation\AutomationPlanner;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;

final class ConfigureAutomationTool extends TenantTool
{
    protected string $name = 'configure_automation';

    protected string $description = 'Change the daily targets. Long-form and Shorts targets must add up to the daily target.';

    protected string $scope = 'automation:write';

    protected bool $mutates = true;

    protected function rules(): array
    {
        return [
            'daily_video_target' => ['required', 'integer', 'between:0,100'],
            'long_form_target' => ['required', 'integer', 'between:0,100'],
            'shorts_target' => ['required', 'integer', 'between:0,100'],
            'daily_credit_budget' => ['nullable', 'integer', 'min:1'],
        ];
    }

    protected function inputs(JsonSchema $schema): array
    {
        return [
            'daily_video_target' => $schema->integer()->min(0)->max(100)->required(),
            'long_form_target' => $schema->integer()->min(0)->max(100)->required(),
            'shorts_target' => $schema->integer()->min(0)->max(100)->required(),
            'daily_credit_budget' => $schema->integer()->description('Optional daily credit cap.')->min(1),
        ];
    }

    protected function execute(array $input): array
    {
        $s = app(AutomationPlanner::class)->configure(Arr::except($input, 'idempotency_key'));

        return $s->only(['enabled', 'daily_video_target', 'long_form_target', 'shorts_target', 'daily_credit_budget', 'auto_publish', 'timezone', 'paused_reason']);
    }
}
