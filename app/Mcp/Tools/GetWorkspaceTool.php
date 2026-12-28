<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Models\YoutubeChannel;
use App\Tenancy\TenantContext;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
final class GetWorkspaceTool extends TenantTool
{
    protected string $name = 'get_workspace';

    protected string $description = 'Show the workspace this token belongs to.';

    protected string $scope = 'account:read';

    protected function execute(array $input): array
    {
        $tenant = app(TenantContext::class)->tenant();

        return ['id' => $tenant->id, 'name' => $tenant->name, 'members' => $tenant->members()->count(), 'channels' => YoutubeChannel::query()->where('status', 'connected')->count()];
    }
}
