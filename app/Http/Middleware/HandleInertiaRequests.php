<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\Permission;
use App\Models\TenantMember;
use App\Services\Billing\CreditService;
use App\Services\Billing\EntitlementService;
use App\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    /** @return array<string, mixed> Every value here reaches the browser, so list fields one by one. */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'appName' => config('app.name'),
            'auth' => fn (): array => ['user' => ($user = $request->user()) === null ? null : [
                'id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'verified' => $user->hasVerifiedEmail(),
                'is_super_admin' => $user->is_super_admin, 'two_factor' => $user->two_factor_confirmed_at !== null,
            ]],
            'workspace' => fn (): ?array => $this->workspace($request),
            'workspaces' => fn (): array => $request->user()?->memberships()->with('tenant:id,name')->whereHas('tenant')->get()
                ->map(fn (TenantMember $m): array => ['id' => $m->tenant_id, 'name' => $m->tenant->name])->all() ?? [],
            'flash' => fn (): array => ['success' => $request->session()->get('success'), 'error' => $request->session()->get('error')],
        ];
    }

    /** @return array<string, mixed>|null */
    private function workspace(Request $request): ?array
    {
        $membership = $request->attributes->get('membership');
        if (! $membership instanceof TenantMember || ! app(TenantContext::class)->has()) {
            return null;
        }
        $entitlements = app(EntitlementService::class);
        $subscription = $entitlements->subscription();

        return [
            'id' => $membership->tenant_id, 'name' => $membership->tenant->name, 'role' => $membership->role->value,
            'permissions' => array_map(fn (Permission $p): string => $p->value, $membership->role->permissions()),
            'credits' => app(CreditService::class)->balance(),
            'plan' => $subscription?->plan->name, 'subscription_status' => $subscription?->status->value, 'usable' => $entitlements->isUsable(),
        ];
    }
}
