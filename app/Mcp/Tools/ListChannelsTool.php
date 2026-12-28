<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Http\Controllers\ChannelController;
use App\Models\YoutubeChannel;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
final class ListChannelsTool extends TenantTool
{
    protected string $name = 'list_channels';

    protected string $description = 'List the connected YouTube channels.';

    protected string $scope = 'channels:read';

    protected function execute(array $input): array
    {
        return ['channels' => YoutubeChannel::query()->orderBy('title')->get()->map(ChannelController::data(...))->all()];
    }
}
