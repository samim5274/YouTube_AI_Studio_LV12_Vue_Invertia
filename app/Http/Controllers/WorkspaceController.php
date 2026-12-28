<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\SupportAccessGrant;
use App\Models\Tenant;
use App\Services\AuditLogger;
use App\Services\Billing\EntitlementService;
use App\Services\Billing\UsageService;
use App\Services\Tenancy\TenantStorageService;
use App\Services\Tenancy\WorkspaceService;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class WorkspaceController extends Controller
{
    public function show(TenantContext $context, UsageService $usage, TenantStorageService $storage, EntitlementService $entitlements): Response
    {
        return Inertia::render('Settings/Workspace', [
            'name' => $context->tenant()->name,
            'usage' => $usage->currentMonth(),
            'storage' => ['used_mb' => round($storage->usedBytes() / 1048576, 1), 'limit_mb' => $entitlements->plan()->storage_limit_mb],
            'grants' => SupportAccessGrant::query()->whereNull('revoked_at')->where('expires_at', '>', now())->get(['id', 'reason', 'expires_at']),
        ]);
    }

    public function store(Request $request, WorkspaceService $workspaces): RedirectResponse
    {
        $workspaces->create($request->user(), $request->validate(['name' => ['required', 'string', 'max:80']])['name']);

        return redirect()->route('onboarding');
    }

    public function update(Request $request, TenantContext $context, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:80']]);
        $context->tenant()->update($data);
        $audit->record('workspace.renamed', 'tenant', $context->id(), $data);

        return back()->with('success', 'Workspace saved.');
    }

    public function switch(Request $request, Tenant $workspace, WorkspaceService $workspaces): RedirectResponse
    {
        $workspaces->switchTo($request->user(), $workspace);

        return redirect()->route('dashboard');
    }

    public function audit(TenantContext $context): Response
    {
        return Inertia::render('Settings/Audit', [
            'logs' => AuditLog::query()->with('user:id,name')->where('tenant_id', $context->id())->latest('created_at')->paginate(30)
                ->through(fn (AuditLog $l): array => ['id' => $l->id, 'action' => $l->action, 'user' => $l->user?->name, 'actor' => $l->actor_type, 'ip' => $l->ip_address, 'at' => $l->created_at->toIso8601String()]),
        ]);
    }

    public function grantSupport(Request $request, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:200'], 'hours' => ['required', 'integer', 'min:1', 'max:72']]);
        $grant = SupportAccessGrant::query()->create(['granted_by' => $request->user()->id, 'reason' => $data['reason'], 'expires_at' => now()->addHours((int) $data['hours'])]);
        $audit->record('support.granted', 'support_grant', $grant->id, $data);

        return back()->with('success', 'Support can view this workspace until the access expires.');
    }

    public function revokeSupport(SupportAccessGrant $grant, AuditLogger $audit): RedirectResponse
    {
        $grant->update(['revoked_at' => now()]);
        $audit->record('support.revoked', 'support_grant', $grant->id);

        return back()->with('success', 'Support access ended.');
    }
}
