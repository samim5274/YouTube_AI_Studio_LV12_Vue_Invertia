<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Services\Billing\SubscriptionService;
use App\Services\Tenancy\WorkspaceService;
use App\Tenancy\TenantContext;
use Database\Seeders\LocalUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class LocalUserSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_seeded_user_can_log_in_even_after_seeding_twice(): void
    {
        $this->seed(LocalUserSeeder::class);
        $this->seed(LocalUserSeeder::class);
        $this->assertDatabaseCount('users', 6);
        $this->assertDatabaseCount('tenants', 2);
        $this->assertSame(['superadmin@example.com'], User::query()->where('is_super_admin', true)->pluck('email')->all());

        foreach (['superadmin', 'owner', 'admin', 'editor', 'analyst', 'viewer'] as $name) {
            $this->post('/login', ['email' => $name.'@example.com', 'password' => '12345678'])->assertRedirect('/dashboard');
            $this->get('/dashboard')->assertOk()->assertInertia(fn ($p) => $p->where('workspace.role', $name === 'superadmin' ? 'owner' : $name)->where('workspace.usable', true));
            $this->get('/admin')->assertStatus($name === 'superadmin' ? 200 : 404);
            $this->post('/logout');
            app('auth')->forgetGuards();
        }
    }

    public function test_it_refuses_to_run_in_production(): void
    {
        $this->app['env'] = 'production';
        $this->expectException(RuntimeException::class);
        app(LocalUserSeeder::class)->run(...array_map(app(...), [WorkspaceService::class, SubscriptionService::class, TenantContext::class]));
    }
}
