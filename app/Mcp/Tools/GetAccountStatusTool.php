<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Models\User;
use App\Services\Billing\EntitlementService;
use App\Services\Tenancy\TenantAuthorizationService;
use Illuminate\Support\Facades\Auth;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
final class GetAccountStatusTool extends TenantTool
{
    protected string $name = 'get_account_status';

    protected string $description = 'Show who this token acts as, and whether the workspace can generate videos.';

    protected string $scope = 'account:read';

    protected function execute(array $input): array
    {
        /** @var User $user */
        $user = Auth::user();

        return ['user' => $user->name, 'role' => app(TenantAuthorizationService::class)->membership($user)?->role->value, 'can_generate' => app(EntitlementService::class)->isUsable()];
    }
}
