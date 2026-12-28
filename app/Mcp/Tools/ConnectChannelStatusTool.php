<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
final class ConnectChannelStatusTool extends TenantTool
{
    protected string $name = 'connect_channel_status';

    protected string $description = 'Check whether a channel is connected or needs to be reconnected. Connecting happens in the web app.';

    protected string $scope = 'channels:read';

    protected function rules(): array
    {
        return [
            'channel_id' => ['required', 'uuid'],
        ];
    }

    protected function inputs(JsonSchema $schema): array
    {
        return [
            'channel_id' => $schema->string()->description('Channel ID from list_channels.')->required(),
        ];
    }

    protected function execute(array $input): array
    {
        $channel = $this->channel($input['channel_id']);

        return ['id' => $channel->id, 'title' => $channel->title, 'status' => $channel->status, 'last_error' => $channel->last_error];
    }
}
