<?php

declare(strict_types=1);

namespace Tests\Feature\Mcp;

use App\Enums\TenantRole;
use App\Jobs\RunPipelineStage;
use App\Mcp\StudioServer;
use App\Models\McpAccessToken;
use App\Models\Tenant;
use App\Models\TenantMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Support\StudioFixtures;
use Tests\TestCase;

class McpTest extends TestCase
{
    use RefreshDatabase, StudioFixtures;

    private Tenant $a;

    private Tenant $b;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Queue::fake();
        $this->a = $this->workspace(name: 'Alpha');
        $this->b = $this->workspace(name: 'Bravo');
    }

    public function test_it_requires_a_valid_token(): void
    {
        $this->rpc(null, 'tools/list')->assertUnauthorized();
        $this->rpc('ytmcp_wrong', 'tools/list')->assertUnauthorized();
        $token = $this->apiToken($this->a);
        McpAccessToken::query()->withoutGlobalScopes()->update(['expires_at' => now()->subMinute()]);
        $this->rpc($token, 'tools/list')->assertUnauthorized();
    }

    public function test_it_speaks_mcp_and_lists_every_required_tool(): void
    {
        $token = $this->apiToken($this->a);
        $this->rpc($token, 'initialize', ['protocolVersion' => '2025-06-18', 'capabilities' => (object) [], 'clientInfo' => ['name' => 't', 'version' => '1']])->assertOk()->assertJsonPath('result.serverInfo.name', 'AI YouTube Studio');
        $names = collect($this->rpc($token, 'tools/list')->assertOk()->json('result.tools'))->pluck('name')->all();
        $this->assertEqualsCanonicalizing([
            'get_account_status', 'get_workspace', 'get_subscription', 'get_usage', 'list_channels', 'connect_channel_status', 'get_channel_analytics', 'research_topic', 'generate_content_plan', 'generate_script', 'validate_script',
            'generate_voice', 'generate_video', 'render_video', 'generate_thumbnail', 'validate_video', 'schedule_video', 'publish_video', 'get_publication_status', 'get_automation_status', 'configure_automation', 'pause_automation', 'resume_automation', 'get_usage_report', 'get_remaining_credits', 'get_job_status',
        ], $names);
    }

    public function test_no_tool_accepts_a_tenant_or_workspace_id(): void
    {
        foreach ($this->rpc($this->apiToken($this->a), 'tools/list')->json('result.tools') as $tool) {
            $this->assertEmpty(array_intersect(['tenant_id', 'workspace_id'], array_keys($tool['inputSchema']['properties'] ?? [])), $tool['name']);
        }
    }

    public function test_every_read_tool_works_for_its_own_workspace(): void
    {
        $project = $this->finishedProject($this->a);
        $token = $this->apiToken($this->a);
        foreach (['get_account_status', 'get_workspace', 'get_subscription', 'get_usage', 'list_channels', 'get_automation_status', 'get_usage_report', 'get_remaining_credits'] as $tool) {
            $this->assertFalse($this->tool($token, $tool)->json('result.isError'), $tool);
        }
        foreach (['connect_channel_status', 'get_channel_analytics'] as $tool) {
            $this->assertFalse($this->tool($token, $tool, ['channel_id' => $project->youtube_channel_id])->json('result.isError'), $tool);
        }
        foreach (['validate_script', 'get_publication_status'] as $tool) {
            $this->assertFalse($this->tool($token, $tool, ['project_id' => $project->id])->json('result.isError'), $tool);
        }
    }

    public function test_tools_cannot_reach_another_tenant_by_id(): void
    {
        $theirs = $this->finishedProject($this->b);
        $token = $this->apiToken($this->a);
        $missing = '0198aaaa-0000-7000-8000-000000000000';
        foreach (['generate_script', 'validate_script', 'generate_voice', 'generate_video', 'render_video', 'generate_thumbnail', 'validate_video', 'publish_video', 'get_publication_status'] as $tool) {
            $real = $this->tool($token, $tool, ['project_id' => $theirs->id])->assertJsonPath('result.isError', true)->json('result.content.0.text');
            $this->assertSame($this->tool($token, $tool, ['project_id' => $missing])->json('result.content.0.text'), $real, 'The answer must not reveal that the record exists.');
        }
        $this->tool($token, 'connect_channel_status', ['channel_id' => $theirs->youtube_channel_id])->assertJsonPath('result.isError', true);
        $this->assertStringNotContainsString($theirs->youtube_channel_id, $this->tool($token, 'list_channels')->content());
        Queue::assertNothingPushed();
    }

    public function test_scopes_and_roles_are_both_enforced(): void
    {
        $readOnly = $this->apiToken($this->a, ['account:read']);
        $this->tool($readOnly, 'pause_automation')->assertJsonPath('result.isError', true);
        $this->tool($readOnly, 'get_workspace')->assertJsonPath('result.isError', false);

        // A viewer's token cannot do more than a viewer, whatever scopes it holds.
        $viewer = $this->member($this->a, TenantRole::Viewer);
        $this->tool($this->apiToken($this->a, user: $viewer), 'pause_automation')->assertJsonPath('result.isError', true);
    }

    public function test_access_ends_with_membership_or_the_plan_feature(): void
    {
        $editor = $this->member($this->a, TenantRole::Editor);
        $token = $this->apiToken($this->a, user: $editor);
        $this->rpc($token, 'tools/list')->assertOk();
        TenantMember::query()->where('user_id', $editor->id)->delete();
        $this->rpc($token, 'tools/list')->assertUnauthorized();

        $this->rpc($this->apiToken($this->workspace('free')), 'tools/list')->assertForbidden();
    }

    public function test_long_work_returns_a_job_id_and_repeats_are_idempotent(): void
    {
        $channel = $this->channel($this->a);
        $token = $this->apiToken($this->a);
        $input = ['channel_id' => $channel->id, 'title' => 'How bridges stay up', 'format' => 'short', 'idempotency_key' => 'k1'];
        $first = $this->tool($token, 'research_topic', $input)->assertJsonPath('result.isError', false)->json('result.structuredContent');
        $second = $this->tool($token, 'research_topic', $input)->json('result.structuredContent');

        $this->assertSame($first, $second);
        Queue::assertPushed(RunPipelineStage::class, 1);
        $this->tool($token, 'get_job_status', ['job_id' => $first['job_id']])->assertJsonPath('result.structuredContent.status', 'queued');
        $this->tool($this->apiToken($this->b), 'get_job_status', ['job_id' => $first['job_id']])->assertJsonPath('result.isError', true);
    }

    public function test_publishing_cannot_skip_the_safety_checks(): void
    {
        $project = $this->finishedProject($this->a);
        $this->tool($this->apiToken($this->a), 'publish_video', ['project_id' => $project->id])->assertJsonPath('result.isError', true);
        Queue::assertNothingPushed();
    }

    public function test_calls_are_audited_with_the_tenant(): void
    {
        $this->tool($this->apiToken($this->a), 'get_workspace');
        $this->assertDatabaseHas('audit_logs', ['tenant_id' => $this->a->id, 'action' => 'mcp.tool_called', 'subject_id' => 'get_workspace', 'actor_type' => 'mcp']);
    }

    public function test_rate_limits_are_per_tenant(): void
    {
        $a = $this->apiToken($this->a);
        for ($i = 0; $i < 60; $i++) {
            $this->rpc($a, 'ping');
        }
        $this->rpc($a, 'ping')->assertTooManyRequests();
        $this->rpc($this->apiToken($this->b), 'ping')->assertOk();
    }

    public function test_repeated_bad_tokens_are_blocked(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->rpc('ytmcp_wrong'.$i, 'ping')->assertUnauthorized();
        }
        $this->rpc('ytmcp_wrong', 'ping')->assertTooManyRequests();
    }

    public function test_the_rest_api_uses_the_same_isolation_and_scopes(): void
    {
        $theirs = $this->project($this->b);
        $mine = $this->project($this->a);
        $this->withToken($this->apiToken($this->a));
        $this->getJson("/api/v1/projects/{$mine->id}")->assertOk()->assertJsonPath('data.id', $mine->id);
        $this->getJson("/api/v1/projects/{$theirs->id}")->assertNotFound();
        $this->getJson('/api/v1/projects')->assertJsonCount(1, 'data');
        $this->withToken($this->apiToken($this->a, ['account:read']))->getJson('/api/v1/projects')->assertForbidden();
    }

    public function test_only_a_hash_of_the_token_is_stored(): void
    {
        $token = $this->apiToken($this->a);
        $this->assertDatabaseMissing('mcp_access_tokens', ['token_hash' => $token]);
        $this->assertDatabaseHas('mcp_access_tokens', ['token_hash' => hash('sha256', $token)]);
        $this->assertTrue(class_exists(StudioServer::class));
    }

    /** @param array<string, mixed> $arguments */
    private function tool(string $token, string $name, array $arguments = []): TestResponse
    {
        return $this->rpc($token, 'tools/call', ['name' => $name, 'arguments' => (object) $arguments])->assertOk();
    }

    /** @param array<string, mixed> $params */
    private function rpc(?string $token, string $method, array $params = []): TestResponse
    {
        // Each call is its own client: forget who the previous request signed in.
        app('auth')->forgetGuards();

        return $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => (object) $params], array_filter(['Accept' => 'application/json, text/event-stream', 'Authorization' => $token ? 'Bearer '.$token : null]));
    }
}
