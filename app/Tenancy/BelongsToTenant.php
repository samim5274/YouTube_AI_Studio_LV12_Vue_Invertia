<?php

declare(strict_types=1);

namespace App\Tenancy;

use App\Exceptions\TenantContextException;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope);

        static::creating(function (Model $model): void {
            $context = app(TenantContext::class);

            if ($context->isPlatform() && $model->getAttribute('tenant_id') !== null) {
                return;
            }
            if ($model->getAttribute('tenant_id') !== null && $model->getAttribute('tenant_id') !== $context->id()) {
                throw new TenantContextException('A record cannot be created for another tenant.');
            }

            $model->setAttribute('tenant_id', $context->id());
        });

        static::updating(function (Model $model): void {
            if ($model->isDirty('tenant_id')) {
                throw new TenantContextException('A record cannot move between tenants.');
            }
        });
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
