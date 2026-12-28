<?php

declare(strict_types=1);

namespace App\Services\Tenancy;

use App\Models\TenantDomain;
use App\Models\TenantMember;
use App\Models\User;
use Illuminate\Http\Request;

/** Decides the active tenant from server-side state only; request input is never consulted. */
final class TenantResolver
{
    /** Returns the membership, so the caller always has proof the user belongs there. */
    public function resolve(Request $request, User $user): ?TenantMember
    {
        $memberships = $user->memberships()->with('tenant')->whereHas('tenant')->oldest()->get();

        $domainTenant = TenantDomain::query()->where('domain', $request->getHost())->whereNotNull('verified_at')->value('tenant_id');
        if ($domainTenant !== null) {
            return $memberships->firstWhere('tenant_id', $domainTenant);
        }

        return $memberships->firstWhere('tenant_id', $user->current_tenant_id) ?? $memberships->first();
    }
}
