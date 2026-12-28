<?php

declare(strict_types=1);

namespace App\Services\Tenancy;

use App\Enums\TenantRole;
use App\Exceptions\DomainException;
use App\Models\AutomationSetting;
use App\Models\Niche;
use App\Models\Tenant;
use App\Models\TenantInvitation;
use App\Models\TenantMember;
use App\Models\User;
use App\Notifications\WorkspaceInvitation;
use App\Services\AuditLogger;
use App\Services\Billing\EntitlementService;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

final class WorkspaceService
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly EntitlementService $entitlements,
        private readonly AuditLogger $audit,
    ) {}

    public function create(User $owner, string $name): Tenant
    {
        return DB::transaction(function () use ($owner, $name): Tenant {
            User::query()->whereKey($owner->id)->lockForUpdate()->first();
            if (Tenant::query()->where('owner_id', $owner->id)->count() >= (int) config('automation.max_owned_workspaces')) {
                throw new DomainException('You have reached the limit of workspaces you can own.', 'workspace_limit');
            }

            $tenant = Tenant::query()->create([
                'name' => $name,
                'slug' => (Str::slug($name) ?: 'workspace').'-'.Str::lower(Str::random(8)),
                'owner_id' => $owner->id,
            ]);
            $tenant->members()->create(['user_id' => $owner->id, 'role' => TenantRole::Owner]);
            $owner->forceFill(['current_tenant_id' => $tenant->id])->save();

            $this->context->run($tenant, function (): void {
                AutomationSetting::query()->create([
                    'daily_video_target' => config('automation.defaults.daily_video_target'),
                    'long_form_target' => config('automation.defaults.long_form_target'),
                    'shorts_target' => config('automation.defaults.shorts_target'),
                ]);
                foreach (config('automation.default_niches') as $niche) {
                    Niche::query()->create(['name' => $niche]);
                }
            });
            $this->audit->record('workspace.created', 'tenant', $tenant->id, ['name' => $name], tenantId: $tenant->id);

            return $tenant;
        });
    }

    public function switchTo(User $user, Tenant $tenant): void
    {
        if (! $user->memberships()->where('tenant_id', $tenant->id)->exists()) {
            throw new DomainException('You are not a member of that workspace.', 'not_a_member');
        }
        $user->forceFill(['current_tenant_id' => $tenant->id])->save();
    }

    public function invite(User $inviter, string $email, TenantRole $role): TenantInvitation
    {
        $tenant = $this->context->tenant();
        $email = Str::lower($email);
        if ($role === TenantRole::Owner) {
            throw new DomainException('Ownership cannot be granted by invitation.', 'invalid_role');
        }
        if ($tenant->members()->whereHas('user', fn ($q) => $q->where('email', $email))->exists()) {
            throw new DomainException('That person is already a member.', 'already_member');
        }

        $token = Str::random(48);
        $invitation = DB::transaction(function () use ($tenant, $inviter, $email, $role, $token): TenantInvitation {
            Tenant::query()->whereKey($tenant->id)->lockForUpdate()->first();
            $tenant->invitations()->where('email', $email)->whereNull('accepted_at')->update(['revoked_at' => now()]);
            $this->entitlements->assertCanAddMember($this->openInvitations($tenant)->count());

            return $tenant->invitations()->create([
                'email' => $email, 'role' => $role->value, 'token_hash' => hash('sha256', $token),
                'invited_by' => $inviter->id, 'expires_at' => now()->addDays(7),
            ]);
        });
        Notification::route('mail', $email)->notify(new WorkspaceInvitation($tenant->name, $inviter->name, $token));
        $this->audit->record('team.invited', 'invitation', $invitation->id, ['email' => $email, 'role' => $role->value]);

        return $invitation;
    }

    public function findInvitation(string $token): ?TenantInvitation
    {
        return TenantInvitation::query()->with('tenant')->where('token_hash', hash('sha256', $token))
            ->whereNull('accepted_at')->whereNull('revoked_at')->where('expires_at', '>', now())->first();
    }

    public function accept(User $user, string $token): Tenant
    {
        return DB::transaction(function () use ($user, $token): Tenant {
            $found = $this->findInvitation($token);
            $invitation = $found === null ? null : TenantInvitation::query()->whereKey($found->id)->whereNull('accepted_at')->whereNull('revoked_at')->lockForUpdate()->first();
            if ($invitation === null || $invitation->tenant === null) {
                throw new DomainException('This invitation has expired or was already used.', 'invalid_invitation');
            }
            // The link alone is not enough: it must be used by the invited, verified address.
            if (Str::lower($user->email) !== $invitation->email || ! $user->hasVerifiedEmail()) {
                throw new DomainException('Sign in with the verified email address this invitation was sent to.', 'wrong_account');
            }

            $tenant = $invitation->tenant;
            Tenant::query()->whereKey($tenant->id)->lockForUpdate()->first();
            $this->context->run($tenant, fn () => $this->entitlements->assertCanAddMember());
            TenantMember::query()->firstOrCreate(['tenant_id' => $tenant->id, 'user_id' => $user->id], ['role' => $invitation->role]);
            $invitation->update(['accepted_at' => now()]);
            $user->forceFill(['current_tenant_id' => $tenant->id])->save();
            $this->audit->record('team.joined', 'user', $user->id, ['role' => $invitation->role], tenantId: $tenant->id);

            return $tenant;
        });
    }

    public function changeRole(User $actor, TenantMember $member, TenantRole $role): void
    {
        $this->assertManageable($actor, $member);
        if ($role === TenantRole::Owner) {
            throw new DomainException('Ownership cannot be reassigned here.', 'invalid_role');
        }
        $from = $member->role->value;
        $member->update(['role' => $role]);
        $this->audit->record('team.role_changed', 'user', $member->user_id, ['from' => $from, 'to' => $role->value]);
    }

    public function removeMember(User $actor, TenantMember $member): void
    {
        $this->assertManageable($actor, $member);
        $member->delete();
        User::query()->whereKey($member->user_id)->where('current_tenant_id', $member->tenant_id)->update(['current_tenant_id' => null]);
        $this->audit->record('team.removed', 'user', $member->user_id);
    }

    /** @return HasMany<TenantInvitation, Tenant> */
    public function openInvitations(Tenant $tenant): HasMany
    {
        return $tenant->invitations()->whereNull('accepted_at')->whereNull('revoked_at')->where('expires_at', '>', now());
    }

    private function assertManageable(User $actor, TenantMember $member): void
    {
        // TenantMember is not globally scoped, so check the tenant explicitly.
        if ($member->tenant_id !== $this->context->id()) {
            abort(404);
        }
        if ($member->role === TenantRole::Owner) {
            throw new DomainException('The workspace owner cannot be changed or removed.', 'owner_protected');
        }
        if ($member->user_id === $actor->id) {
            throw new DomainException('You cannot change your own membership.', 'self_change');
        }
    }
}
