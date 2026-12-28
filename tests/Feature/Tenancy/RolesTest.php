<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Enums\TenantRole;
use App\Models\TenantMember;
use App\Models\User;
use App\Notifications\WorkspaceInvitation;
use App\Services\Tenancy\WorkspaceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\StudioFixtures;
use Tests\TestCase;

class RolesTest extends TestCase
{
    use RefreshDatabase, StudioFixtures;

    /** @return array<string, array{TenantRole, array<string, int>}> */
    public static function access(): array
    {
        $none = ['/billing' => 403, '/automation' => 403, '/team' => 403, '/settings/workspace' => 403, '/settings/audit' => 403, '/settings/providers' => 403, '/settings/mcp' => 403, '/channels/connect' => 403];

        return [
            'admin' => [TenantRole::Admin, ['/billing' => 200, '/automation' => 200, '/team' => 200, '/settings/workspace' => 200, '/settings/audit' => 200, '/settings/providers' => 200, '/settings/mcp' => 200, '/niches' => 200, '/analytics' => 200]],
            'editor' => [TenantRole::Editor, [...$none, '/projects' => 200, '/niches' => 200, '/analytics' => 200]],
            'analyst' => [TenantRole::Analyst, [...$none, '/projects' => 200, '/niches' => 403, '/analytics' => 200]],
            'viewer' => [TenantRole::Viewer, [...$none, '/projects' => 200, '/niches' => 403, '/analytics' => 403]],
        ];
    }

    /** @param array<string, int> $expected */
    #[DataProvider('access')]
    public function test_each_role_reaches_only_its_pages(TenantRole $role, array $expected): void
    {
        $this->actingAs($this->member($this->workspace(), $role))->withSession(['auth.password_confirmed_at' => time()]);
        foreach ($expected as $url => $status) {
            $this->assertSame($status, $this->get($url)->status(), "{$role->value} {$url}");
        }
    }

    public function test_viewers_cannot_change_anything(): void
    {
        $tenant = $this->workspace();
        $project = $this->project($tenant);
        $this->actingAs($this->member($tenant, TenantRole::Viewer));
        $this->post('/projects', [])->assertForbidden();
        $this->delete("/projects/{$project->id}")->assertForbidden();
        $this->post("/projects/{$project->id}/publish")->assertForbidden();
        $this->post('/billing/cancel')->assertForbidden();
        $this->put('/automation', [])->assertForbidden();
    }

    public function test_the_owner_cannot_be_demoted_or_removed(): void
    {
        $tenant = $this->workspace();
        $owner = TenantMember::query()->where('tenant_id', $tenant->id)->first();
        $this->actingAs($this->member($tenant, TenantRole::Admin));
        $this->patch("/team/{$owner->id}", ['role' => 'viewer'])->assertSessionHas('error');
        $this->delete("/team/{$owner->id}")->assertSessionHas('error');
        $this->patch("/team/{$owner->id}", ['role' => 'owner'])->assertSessionHasErrors('role');
        $this->assertSame(TenantRole::Owner, $owner->refresh()->role);
    }

    public function test_an_invitation_works_once_and_only_for_the_invited_address(): void
    {
        Notification::fake();
        $tenant = $this->workspace();
        $this->as($tenant, fn () => app(WorkspaceService::class)->invite($tenant->owner, 'New@Example.com', TenantRole::Editor));
        $token = '';
        Notification::assertSentOnDemand(WorkspaceInvitation::class, function (WorkspaceInvitation $n) use (&$token): bool {
            $token = $n->token;

            return true;
        });

        $this->actingAs(User::factory()->create())->post("/invitations/{$token}/accept")->assertSessionHas('error');
        $this->actingAs(User::factory()->unverified()->create(['email' => 'new@example.com']))->post("/invitations/{$token}/accept")->assertRedirect('/email/verify');
        $invited = User::query()->where('email', 'new@example.com')->first();
        $invited->markEmailAsVerified();
        $this->actingAs($invited)->post("/invitations/{$token}/accept")->assertRedirect('/dashboard');
        $this->assertDatabaseHas('tenant_members', ['tenant_id' => $tenant->id, 'user_id' => $invited->id, 'role' => 'editor']);
        $this->post("/invitations/{$token}/accept")->assertSessionHas('error');
        $this->assertDatabaseMissing('tenant_invitations', ['token_hash' => $token]);
    }

    public function test_the_plan_limits_team_size(): void
    {
        $tenant = $this->workspace('free');
        $this->actingAs($tenant->owner)->post('/team/invitations', ['email' => 'x@example.com', 'role' => 'viewer'])->assertSessionHas('error');
        $this->assertDatabaseCount('tenant_invitations', 0);
    }
}
