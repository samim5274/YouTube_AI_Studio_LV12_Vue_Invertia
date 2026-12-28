<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Enums\TenantRole;
use App\Exceptions\TenantContextException;
use App\Jobs\RunTenantTask;
use App\Models\ChannelAnalytics;
use App\Models\ContentTopic;
use App\Models\Niche;
use App\Models\SubscriptionInvoice;
use App\Models\Tenant;
use App\Models\TenantMember;
use App\Models\TenantModel;
use App\Models\VideoProject;
use App\Models\YoutubeChannel;
use App\Services\ApiTokenService;
use App\Services\Tenancy\TenantStorageService;
use App\Tenancy\TenantAwareJob;
use App\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\StudioFixtures;
use Tests\TestCase;

/** Tenant A knows the exact ID of every Tenant B record used here, and must still get nothing. */
class IsolationTest extends TestCase
{
    use RefreshDatabase, StudioFixtures;

    private Tenant $a;

    private Tenant $b;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->a = $this->workspace(name: 'Alpha');
        $this->b = $this->workspace(name: 'Bravo');
    }

    public function test_queries_without_a_tenant_fail_instead_of_returning_everything(): void
    {
        $this->expectException(TenantContextException::class);
        VideoProject::query()->get();
    }

    public function test_queries_only_see_the_active_tenant(): void
    {
        $mine = $this->project($this->a);
        $theirs = $this->project($this->b);

        $this->as($this->a, function () use ($mine, $theirs): void {
            $this->assertSame([$mine->id], VideoProject::query()->pluck('id')->all());
            $this->assertNull(VideoProject::query()->find($theirs->id));
            $this->assertSame(0, VideoProject::query()->whereKey($theirs->id)->update(['title' => 'Hacked']));
            $this->assertSame(0, VideoProject::query()->whereKey($theirs->id)->delete());
        });
    }

    public function test_tenant_id_cannot_be_mass_assigned_or_changed(): void
    {
        $this->as($this->a, function (): void {
            $this->assertFalse((new Niche)->isFillable('tenant_id'));
            $niche = Niche::query()->first();
            $niche->tenant_id = $this->b->id;
            $this->expectException(TenantContextException::class);
            $niche->save();
        });
    }

    public function test_the_database_refuses_a_reference_to_another_tenants_row(): void
    {
        $theirs = $this->channel($this->b);
        $this->expectException(QueryException::class);
        $this->as($this->a, fn () => VideoProject::query()->create(['youtube_channel_id' => $theirs->id, 'title' => 'x', 'format' => 'long', 'target_duration_seconds' => 60]));
    }

    public function test_known_ids_of_another_tenant_return_404_everywhere(): void
    {
        $project = $this->finishedProject($this->b);
        [$asset, $topic, $niche, $voice, $invoice, $client, $member] = $this->as($this->b, fn (): array => [
            $project->latestAsset('render'), ContentTopic::query()->first(), Niche::query()->first(), $project->channel->settings->voiceProfile,
            SubscriptionInvoice::query()->create(['subscription_id' => $this->b->subscription()->first()->id, 'plan_id' => $this->b->subscription()->first()->plan_id, 'number' => 'INV-B', 'purpose' => 'renewal', 'interval' => 'monthly', 'currency' => 'BDT', 'amount_minor' => 1]),
            app(ApiTokenService::class)->issue($this->b->owner, 'b', ['account:read'], 30)['client'], TenantMember::query()->where('tenant_id', $this->b->id)->first(),
        ]);
        $this->actingAs($this->a->owner)->withSession(['auth.password_confirmed_at' => time()]);

        foreach ([
            ['get', "/projects/{$project->id}"], ['get', "/assets/{$asset->id}"], ['delete', "/projects/{$project->id}"], ['post', "/projects/{$project->id}/script"], ['put', "/projects/{$project->id}/metadata"],
            ['post', "/projects/{$project->id}/start"], ['post', "/projects/{$project->id}/retry"], ['post', "/projects/{$project->id}/cancel"], ['post', "/projects/{$project->id}/publish"],
            ['get', "/channels/{$project->youtube_channel_id}"], ['put', "/channels/{$project->youtube_channel_id}"], ['delete', "/channels/{$project->youtube_channel_id}"],
            ['patch', "/content/topics/{$topic->id}"], ['put', "/niches/{$niche->id}"], ['delete', "/settings/voices/{$voice->id}"], ['delete', "/settings/mcp/{$client->id}"],
            ['post', "/billing/invoices/{$invoice->id}/checkout"], ['post', "/billing/invoices/{$invoice->id}/manual"], ['delete', "/team/{$member->id}"], ['get', "/analytics?channel={$project->youtube_channel_id}"],
        ] as [$method, $url]) {
            $this->{$method}($url, ['role' => 'viewer'])->assertNotFound();
        }
        $this->assertDatabaseHas('video_projects', ['id' => $project->id, 'deleted_at' => null]);
        $this->assertDatabaseHas('tenant_members', ['id' => $member->id]);
    }

    public function test_foreign_ids_in_a_request_body_are_rejected(): void
    {
        $mine = $this->channel($this->a);
        $theirs = $this->channel($this->b, 'UC_b');
        $voice = $this->as($this->b, fn () => $theirs->settings->voice_profile_id);
        $niche = $this->as($this->b, fn () => Niche::query()->first()->id);
        $this->actingAs($this->a->owner);
        $valid = ['language' => 'en', 'timezone' => 'Asia/Dhaka', 'privacy' => 'public', 'category_id' => '27', 'made_for_kids' => false, 'automation_enabled' => false, 'visual_mode' => 'image', 'burn_subtitles' => true];

        $this->post('/projects', ['channel_id' => $theirs->id, 'format' => 'long', 'auto_publish' => true])->assertNotFound();
        $this->put("/channels/{$mine->id}", [...$valid, 'voice_profile_id' => $voice])->assertNotFound();
        $this->put("/channels/{$mine->id}", [...$valid, 'niche_ids' => [$niche]])->assertRedirect();
        $this->assertDatabaseMissing('channel_niches', ['niche_id' => $niche]);
    }

    public function test_a_supplied_tenant_id_is_ignored(): void
    {
        $this->actingAs($this->a->owner)->post('/niches', ['name' => 'Injected', 'is_active' => true, 'tenant_id' => $this->b->id])->assertRedirect();
        $this->assertDatabaseHas('niches', ['name' => 'Injected', 'tenant_id' => $this->a->id]);
    }

    public function test_a_user_cannot_switch_into_a_workspace_they_do_not_belong_to(): void
    {
        $user = $this->a->owner;
        $this->actingAs($user)->post("/workspaces/{$this->b->id}/switch")->assertSessionHas('error');
        // Even a tampered pointer is useless without a membership.
        $user->forceFill(['current_tenant_id' => $this->b->id])->save();
        $this->get('/dashboard')->assertInertia(fn ($page) => $page->where('workspace.id', $this->a->id));
    }

    public function test_removed_members_lose_access_at_once(): void
    {
        $user = $this->member($this->a, TenantRole::Editor);
        $this->actingAs($user)->get('/projects')->assertOk();
        TenantMember::query()->where('user_id', $user->id)->delete();
        $this->get('/projects')->assertRedirect('/onboarding');
    }

    public function test_lists_search_and_analytics_never_mix_tenants(): void
    {
        $theirs = $this->finishedProject($this->b);
        $this->as($this->b, fn () => ChannelAnalytics::query()->create(['youtube_channel_id' => $theirs->youtube_channel_id, 'date' => today()->toDateString(), 'views' => 999]));
        $this->actingAs($this->a->owner);

        $this->get('/content?search=Tides')->assertInertia(fn ($page) => $page->count('topics.data', 0));
        $this->get('/projects')->assertInertia(fn ($page) => $page->count('projects.data', 0));
        $this->get('/publishing')->assertInertia(fn ($page) => $page->count('publications.data', 0));
        $this->get('/settings/audit')->assertInertia(fn ($page) => $page->where('logs.data', fn ($logs) => collect($logs)->every(fn ($l) => $l['user'] !== $this->b->owner->name)));
    }

    public function test_storage_refuses_paths_outside_the_tenant(): void
    {
        $asset = $this->as($this->b, fn () => $this->finishedProject($this->b)->latestAsset('render'));
        $this->as($this->a, function () use ($asset): void {
            $this->expectException(TenantContextException::class);
            app(TenantStorageService::class)->download($asset);
        });
    }

    public function test_the_owner_can_download_their_own_file(): void
    {
        $asset = $this->as($this->a, fn () => $this->finishedProject($this->a)->latestAsset('render'));
        $this->actingAs($this->a->owner)->get("/assets/{$asset->id}")->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_jobs_run_in_their_own_tenant_and_leave_nothing_behind(): void
    {
        $seen = null;
        (new TenantAwareJob($this->b->id))->handle(new RunTenantTask($this->b->id, 'recover'), function () use (&$seen): void {
            $seen = app(TenantContext::class)->id();
        });
        $this->assertSame($this->b->id, $seen);
        $this->assertFalse(app(TenantContext::class)->has());
    }

    public function test_a_job_for_a_deleted_tenant_does_nothing(): void
    {
        (new TenantAwareJob((string) Str::uuid7()))->handle(new RunTenantTask('x', 'recover'), fn () => $this->fail('The job must not run.'));
        $this->addToAssertionCount(1);
    }

    public function test_cache_keys_are_separate_per_tenant(): void
    {
        $key = fn (): string => app(TenantContext::class)->cacheKey('x');
        $this->assertNotSame($this->as($this->a, $key), $this->as($this->b, $key));
    }

    public function test_every_tenant_owned_table_has_a_model_with_the_scope(): void
    {
        $identity = ['tenant_members', 'tenant_invitations', 'tenant_domains', 'audit_logs'];
        $scoped = collect(glob(app_path('Models/*.php')))->map(fn (string $f): string => 'App\\Models\\'.basename($f, '.php'))
            ->filter(fn (string $c): bool => is_subclass_of($c, TenantModel::class))->map(fn (string $c): string => (new $c)->getTable())->all();
        foreach (DB::getSchemaBuilder()->getTableListing(schemaQualified: false) as $table) {
            if (DB::getSchemaBuilder()->hasColumn($table, 'tenant_id') && ! in_array($table, $identity, true)) {
                $this->assertContains($table, $scoped, "{$table} has a tenant_id but no scoped model.");
            }
        }
        $this->assertNotEmpty($scoped);
        $this->assertTrue(is_subclass_of(YoutubeChannel::class, TenantModel::class));
    }
}
