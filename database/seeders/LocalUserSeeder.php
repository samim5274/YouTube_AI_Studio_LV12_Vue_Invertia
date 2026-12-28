<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\TenantRole;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\TenantMember;
use App\Models\User;
use App\Services\Billing\SubscriptionService;
use App\Services\Tenancy\WorkspaceService;
use App\Tenancy\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * One super admin and five users, one for each workspace role. Safe to run again.
 * The password is public, so this refuses to run anywhere but a local machine.
 */
class LocalUserSeeder extends Seeder
{
    public const PASSWORD = '12345678';

    public function run(WorkspaceService $workspaces, SubscriptionService $subscriptions, TenantContext $context): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('LocalUserSeeder only runs in the local environment.');
        }
        $this->call(PlatformSeeder::class);

        $admin = $this->user('Super Admin', 'superadmin@example.com', superAdmin: true);
        $this->workspace($admin, 'Admin Workspace', 'free', $workspaces, $subscriptions, $context);

        $owner = $this->user('Demo Owner', 'owner@example.com');
        $studio = $this->workspace($owner, 'Demo Studio', 'pro', $workspaces, $subscriptions, $context);

        foreach (TenantRole::cases() as $role) {
            if ($role === TenantRole::Owner) {
                continue;
            }
            $user = $this->user('Demo '.ucfirst($role->value), $role->value.'@example.com');
            TenantMember::query()->firstOrCreate(['tenant_id' => $studio->id, 'user_id' => $user->id], ['role' => $role]);
            if ($user->current_tenant_id === null) {
                $user->forceFill(['current_tenant_id' => $studio->id])->save();
            }
        }
    }

    /** Running the seeder again resets the password to the documented one. */
    private function user(string $name, string $email, bool $superAdmin = false): User
    {
        $user = User::query()->firstOrNew(['email' => $email]);
        $user->forceFill(['name' => $name, 'password' => Hash::make(self::PASSWORD), 'email_verified_at' => $user->email_verified_at ?? now(), 'is_super_admin' => $superAdmin])->save();

        return $user;
    }

    private function workspace(User $owner, string $name, string $plan, WorkspaceService $workspaces, SubscriptionService $subscriptions, TenantContext $context): Tenant
    {
        $tenant = Tenant::query()->where('owner_id', $owner->id)->first() ?? $workspaces->create($owner, $name);
        $context->run($tenant, function () use ($tenant, $plan, $subscriptions): void {
            if ($tenant->subscription()->doesntExist()) {
                $subscriptions->subscribe(SubscriptionPlan::query()->where('code', $plan)->firstOrFail(), 'monthly');
            }
        });
        Tenant::query()->whereKey($tenant->id)->whereNull('onboarded_at')->update(['onboarded_at' => now()]);

        return $tenant;
    }
}
