<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\TenantRole;
use App\Models\TenantInvitation;
use App\Models\TenantMember;
use App\Services\Billing\EntitlementService;
use App\Services\Tenancy\WorkspaceService;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class TeamController extends Controller
{
    public function __construct(private readonly WorkspaceService $workspaces, private readonly TenantContext $context) {}

    public function index(EntitlementService $entitlements): Response
    {
        $tenant = $this->context->tenant();

        return Inertia::render('Team/Index', [
            'members' => $tenant->members()->with('user:id,name,email')->oldest()->get()
                ->map(fn (TenantMember $m): array => ['id' => $m->id, 'user_id' => $m->user_id, 'name' => $m->user->name, 'email' => $m->user->email, 'role' => $m->role->value]),
            'invitations' => $this->workspaces->openInvitations($tenant)->get()
                ->map(fn (TenantInvitation $i): array => ['id' => $i->id, 'email' => $i->email, 'role' => $i->role, 'expires_at' => $i->expires_at->toIso8601String()]),
            'roles' => TenantRole::assignable(), 'limit' => $entitlements->plan()->max_members,
        ]);
    }

    public function invite(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:255'], 'role' => ['required', Rule::in(TenantRole::assignable())]]);
        $this->workspaces->invite($request->user(), $data['email'], TenantRole::from($data['role']));

        return back()->with('success', 'Invitation sent.');
    }

    public function revoke(string $invitation): RedirectResponse
    {
        $this->context->tenant()->invitations()->findOrFail($invitation)->update(['revoked_at' => now()]);

        return back()->with('success', 'Invitation withdrawn.');
    }

    public function update(Request $request, TenantMember $member): RedirectResponse
    {
        $data = $request->validate(['role' => ['required', Rule::in(TenantRole::assignable())]]);
        $this->workspaces->changeRole($request->user(), $member, TenantRole::from($data['role']));

        return back()->with('success', 'Role updated.');
    }

    public function destroy(Request $request, TenantMember $member): RedirectResponse
    {
        $this->workspaces->removeMember($request->user(), $member);

        return back()->with('success', 'Member removed.');
    }

    public function showInvitation(string $token): Response
    {
        $invitation = $this->workspaces->findInvitation($token);

        return Inertia::render('Team/Invitation', ['token' => $token, 'workspace' => $invitation?->tenant?->name, 'email' => $invitation?->email, 'role' => $invitation?->role]);
    }

    public function accept(Request $request, string $token): RedirectResponse
    {
        $tenant = $this->workspaces->accept($request->user(), $token);

        return redirect()->route('dashboard')->with('success', "Welcome to {$tenant->name}.");
    }
}
