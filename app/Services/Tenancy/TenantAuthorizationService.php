<?php

declare(strict_types=1);

namespace App\Services\Tenancy;

use App\Enums\Permission;
use App\Models\Tenant;
use App\Models\TenantMember;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;

final class TenantAuthorizationService
{
    public function __construct(private readonly TenantContext $context) {}

    public function membership(User $user, ?Tenant $tenant = null): ?TenantMember
    {
        return TenantMember::query()
            ->where('tenant_id', ($tenant ?? $this->context->tenant())->id)
            ->where('user_id', $user->id)
            ->first();
    }

    public function allows(User $user, Permission $permission, ?Tenant $tenant = null): bool
    {
        return $this->membership($user, $tenant)?->role->can($permission) ?? false;
    }

    public function authorize(?User $user, Permission $permission, ?Tenant $tenant = null): void
    {
        if ($user === null || ! $this->allows($user, $permission, $tenant)) {
            throw new AuthorizationException('Your role does not allow this action.');
        }
    }
}
