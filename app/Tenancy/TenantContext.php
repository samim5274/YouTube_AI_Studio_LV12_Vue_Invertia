<?php

declare(strict_types=1);

namespace App\Tenancy;

use App\Exceptions\TenantContextException;
use App\Models\Tenant;
use Closure;

/**
 * Holds the active tenant for the current request, job or command. Bound as a
 * scoped singleton, so queue workers start every job with an empty context.
 */
final class TenantContext
{
    private ?Tenant $tenant = null;

    private bool $platform = false;

    public function set(Tenant $tenant): void
    {
        $this->tenant = $tenant;
    }

    public function clear(): void
    {
        $this->tenant = null;
    }

    public function has(): bool
    {
        return $this->tenant !== null;
    }

    public function tenant(): Tenant
    {
        return $this->tenant ?? throw new TenantContextException('No tenant context is active.');
    }

    public function id(): string
    {
        return $this->tenant()->id;
    }

    /** True only inside runAsPlatform(), where tenant scoping is deliberately off. */
    public function isPlatform(): bool
    {
        return $this->platform;
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function run(Tenant $tenant, Closure $callback): mixed
    {
        [$previous, $wasPlatform] = [$this->tenant, $this->platform];
        [$this->tenant, $this->platform] = [$tenant, false];

        try {
            return $callback();
        } finally {
            [$this->tenant, $this->platform] = [$previous, $wasPlatform];
        }
    }

    /**
     * Cross-tenant access for platform code: schedulers, webhooks, Super Admin
     * aggregates. Every use should be easy to justify in review.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function runAsPlatform(Closure $callback): mixed
    {
        $previous = $this->platform;
        $this->platform = true;

        try {
            return $callback();
        } finally {
            $this->platform = $previous;
        }
    }

    public function cacheKey(string $key): string
    {
        return 'tenant:'.$this->id().':'.$key;
    }
}
