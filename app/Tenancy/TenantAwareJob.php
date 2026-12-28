<?php

declare(strict_types=1);

namespace App\Tenancy;

use App\Models\Tenant;
use Closure;

/** Job middleware: restores the tenant captured at dispatch for the job's whole run. */
final class TenantAwareJob
{
    public function __construct(private readonly string $tenantId) {}

    public function handle(object $job, Closure $next): void
    {
        $tenant = Tenant::query()->find($this->tenantId);

        // The workspace was deleted after dispatch: drop the work.
        if ($tenant === null) {
            return;
        }

        app(TenantContext::class)->run($tenant, fn () => $next($job));
    }
}
