<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\StudioFixtures;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use RefreshDatabase, StudioFixtures;

    private Tenant $tenant;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->tenant = $this->workspace();
        $this->admin = User::factory()->create();
        $this->admin->forceFill(['is_super_admin' => true])->save();
    }

    public function test_customers_cannot_find_the_admin_panel(): void
    {
        $this->actingAs($this->tenant->owner);
        foreach (['/admin', '/admin/users', '/admin/tenants', '/admin/payments', '/admin/plans', '/admin/settings', '/admin/audit'] as $url) {
            $this->get($url)->assertNotFound();
        }
        $this->patch("/admin/tenants/{$this->tenant->id}", ['credits' => 100, 'reason' => 'x', 'request_id' => (string) Str::uuid()])->assertNotFound();
    }

    public function test_every_admin_page_renders(): void
    {
        $this->finishedProject($this->tenant);
        $this->actingAs($this->admin);
        foreach (['/admin', '/admin/users?search=a', '/admin/tenants', "/admin/tenants/{$this->tenant->id}", '/admin/payments', '/admin/plans', '/admin/settings', '/admin/audit'] as $url) {
            $response = $this->get($url);
            $this->assertSame(200, $response->status(), $url);
            $this->assertStringNotContainsString('sk-platform', $response->content());
        }
    }

    public function test_customer_content_is_hidden_until_the_customer_allows_it(): void
    {
        $this->finishedProject($this->tenant, attributes: ['title' => 'Private plans']);
        $url = "/admin/tenants/{$this->tenant->id}";
        $this->assertStringNotContainsString('Private plans', $this->actingAs($this->admin)->get($url)->content());

        $this->actingAs($this->tenant->owner)->post('/settings/support-access', ['reason' => 'Render problem', 'hours' => 4])->assertSessionHas('success');
        $this->actingAs($this->admin)->get($url)->assertInertia(fn ($p) => $p->has('projects', 1));
        $this->assertDatabaseHas('audit_logs', ['action' => 'support.content_viewed', 'tenant_id' => $this->tenant->id, 'user_id' => $this->admin->id]);

        $this->travel(5)->hours();
        $this->get($url)->assertInertia(fn ($p) => $p->where('projects', null));
    }

    public function test_support_credits_are_added_once(): void
    {
        $data = ['credits' => 50, 'reason' => 'Goodwill', 'request_id' => (string) Str::uuid()];
        $this->actingAs($this->admin)->patch("/admin/tenants/{$this->tenant->id}", $data);
        $this->patch("/admin/tenants/{$this->tenant->id}", $data);
        $this->assertSame(25050, $this->tenant->refresh()->credit_balance);
    }

    public function test_a_suspended_workspace_is_closed(): void
    {
        $token = $this->apiToken($this->tenant);
        $this->actingAs($this->admin)->patch("/admin/tenants/{$this->tenant->id}", ['status' => 'suspended', 'reason' => 'Abuse'])->assertSessionHas('success');
        $this->assertNotSame(200, $this->actingAs($this->tenant->owner)->get('/dashboard')->status());
        $this->withToken($token)->getJson('/api/v1/usage')->assertUnauthorized();
    }

    public function test_plan_changes_take_effect_at_once(): void
    {
        $plan = SubscriptionPlan::query()->where('code', 'pro')->first();
        $fields = $plan->only(['code', 'name', 'currency', 'monthly_price_minor', 'annual_price_minor', 'trial_days', 'max_channels', 'max_members', 'daily_video_limit', 'monthly_credits', 'storage_limit_mb', 'max_video_duration_seconds', 'max_concurrent_jobs', 'analytics_access', 'mcp_access', 'is_active', 'sort_order']);
        $this->actingAs($this->admin)->put("/admin/plans/{$plan->id}", [...$fields, 'mcp_access' => false])->assertSessionHas('success');
        $this->withToken($this->apiToken($this->tenant))->getJson('/api/v1/usage')->assertForbidden();
    }

    public function test_production_admins_need_two_factor(): void
    {
        $this->app['env'] = 'production';
        $this->actingAs($this->admin)->get('/admin')->assertRedirect('/settings/security');
    }

    public function test_only_the_command_line_makes_an_admin(): void
    {
        $owner = $this->tenant->owner;
        $this->artisan('admin:promote', ['email' => $owner->email])->assertSuccessful();
        $this->assertTrue($owner->refresh()->is_super_admin);
        $this->artisan('admin:promote', ['email' => $owner->email, '--revoke' => true])->assertSuccessful();
        $this->assertFalse($owner->refresh()->is_super_admin);
    }
}
