<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Services\Billing\CreditService;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
final class GetRemainingCreditsTool extends TenantTool
{
    protected string $name = 'get_remaining_credits';

    protected string $description = 'Show how many credits are left.';

    protected string $scope = 'billing:read';

    protected function execute(array $input): array
    {
        return ['credits_remaining' => app(CreditService::class)->balance()];
    }
}
