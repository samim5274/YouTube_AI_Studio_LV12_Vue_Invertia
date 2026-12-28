<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Services\Analytics\AnalyticsService;
use App\Services\Billing\EntitlementService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
final class GetChannelAnalyticsTool extends TenantTool
{
    protected string $name = 'get_channel_analytics';

    protected string $description = 'Summarise views, watch time and subscribers for one channel.';

    protected string $scope = 'analytics:read';

    protected function rules(): array
    {
        return [
            'channel_id' => ['required', 'uuid'],
            'days' => ['nullable', 'integer', 'between:1,90'],
        ];
    }

    protected function inputs(JsonSchema $schema): array
    {
        return [
            'channel_id' => $schema->string()->description('Channel ID from list_channels.')->required(),
            'days' => $schema->integer()->description('1 to 90, default 28.')->min(1)->max(90),
        ];
    }

    protected function execute(array $input): array
    {
        app(EntitlementService::class)->assertFeature('analytics');

        return app(AnalyticsService::class)->summary((int) ($input['days'] ?? 28), $this->channel($input['channel_id'])->id);
    }
}
