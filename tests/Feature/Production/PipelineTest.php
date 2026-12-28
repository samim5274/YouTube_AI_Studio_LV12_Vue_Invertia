<?php

declare(strict_types=1);

namespace Tests\Feature\Production;

use App\Enums\ProjectStatus;
use App\Enums\Stage;
use App\Exceptions\DomainException;
use App\Jobs\RunPipelineStage;
use App\Jobs\RunTenantTask;
use App\Models\AutomationRun;
use App\Models\ContentTopic;
use App\Models\CreditTransaction;
use App\Models\PipelineStage;
use App\Models\Tenant;
use App\Models\VideoProject;
use App\Services\Automation\AutomationPlanner;
use App\Services\Billing\CreditService;
use App\Services\Billing\EntitlementService;
use App\Services\Billing\UsageService;
use App\Services\Production\PipelineOrchestrator;
use App\Services\Production\PipelineRecovery;
use App\Services\Production\StagePricing;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeApis;
use Tests\Support\StudioFixtures;
use Tests\TestCase;

class PipelineTest extends TestCase
{
    use FakeApis, RefreshDatabase, StudioFixtures;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->tenant = $this->workspace();
    }

    public function test_research_keeps_only_facts_from_pages_the_search_really_used(): void
    {
        $this->fakeApis();
        $project = $this->project($this->tenant, attributes: ['content_topic_id' => null]);
        $this->as($this->tenant, function () use ($project): void {
            ContentTopic::query()->create(['youtube_channel_id' => $project->youtube_channel_id, 'title' => 'Tides', 'topic_hash' => str_repeat('a', 64), 'format' => 'short', 'status' => 'approved']);
            app(PipelineOrchestrator::class)->start($project, Stage::Research, Stage::Script);
            $project->refresh();

            $this->assertSame(ProjectStatus::Draft, $project->status);
            $this->assertCount(2, $project->topic->researches()->first()->key_facts);
            $this->assertSame('Why the sea moves', $project->currentScript()->title);
            $this->assertSame(25000 - 15, app(CreditService::class)->balance());
        });
    }

    public function test_a_failed_stage_refunds_its_credits_and_can_be_retried(): void
    {
        $this->fakeApis(['v1/responses' => fn () => Http::response(['error' => ['message' => 'bad key sk-abcdefghijkl']], 401)]);
        $project = $this->withTopic();
        $this->as($this->tenant, function () use ($project): void {
            app(PipelineOrchestrator::class)->start($project, Stage::Research);
            $project->refresh();
            $this->assertSame(ProjectStatus::Failed, $project->status);
            $this->assertStringNotContainsString('sk-abc', (string) $project->failure_message);
            $this->assertSame(25000, app(CreditService::class)->balance());
            $this->assertSame(0, (int) CreditTransaction::query()->whereIn('type', ['debit', 'refund'])->sum('amount'));
        });
        Queue::fake();
        $this->as($this->tenant, fn () => app(PipelineOrchestrator::class)->retry($project));
        Queue::assertPushed(RunPipelineStage::class, 1);
    }

    public function test_a_temporary_error_is_queued_again_and_charged_once(): void
    {
        $this->fakeApis(['v1/responses' => fn () => Http::response([], 503)]);
        $project = $this->withTopic();
        $this->as($this->tenant, function () use ($project): void {
            app(PipelineOrchestrator::class)->start($project, Stage::Research);
            $stage = PipelineStage::query()->first();
            $this->assertSame('queued', $stage->status);
            $this->rerun($stage);
            $this->assertSame(2, $stage->refresh()->attempts);
            $this->assertSame(1, CreditTransaction::query()->where('type', 'debit')->count());
            $this->rerun($stage);
            $this->rerun($stage);
            $this->assertSame('failed', $stage->refresh()->status);
            $this->assertSame(25000, app(CreditService::class)->balance());
        });
    }

    public function test_a_duplicate_or_outdated_job_does_nothing(): void
    {
        $this->fakeApis();
        $project = $this->withTopic();
        $this->as($this->tenant, function () use ($project): void {
            app(PipelineOrchestrator::class)->start($project, Stage::Research, Stage::Research);
            $calls = count($this->calls);
            $stage = PipelineStage::query()->first();
            $this->rerun($stage);
            RunPipelineStage::dispatch($this->tenant->id, $stage->id, 99, Stage::Research);
            $this->assertCount($calls, $this->calls);
        });
    }

    public function test_the_same_video_cannot_be_started_twice(): void
    {
        Queue::fake();
        $project = $this->withTopic();
        $this->as($this->tenant, function () use ($project): void {
            app(PipelineOrchestrator::class)->start($project, Stage::Research);
            $this->expectException(DomainException::class);
            app(PipelineOrchestrator::class)->start($project, Stage::Research);
        });
    }

    public function test_work_pauses_when_the_plan_ends_and_resumes_when_it_is_back(): void
    {
        Queue::fake();
        $project = $this->withTopic();
        $this->as($this->tenant, function () use ($project): void {
            app(PipelineOrchestrator::class)->start($project, Stage::Research);
            $subscription = $this->tenant->subscription()->first();
            $subscription->update(['status' => 'expired']);
            $stage = PipelineStage::query()->first();
            (new RunPipelineStage($this->tenant->id, $stage->id, $stage->run, Stage::Research))->withFakeQueueInteractions()->handle(...$this->dependencies());
            $this->assertSame(ProjectStatus::Paused, $project->refresh()->status);

            $subscription->update(['status' => 'active', 'current_period_end' => now()->addMonth()]);
            $this->assertSame(1, app(PipelineRecovery::class)->run());
            $this->assertSame(ProjectStatus::Processing, $project->refresh()->status);
        });
    }

    public function test_lost_workers_are_recovered(): void
    {
        Queue::fake();
        $project = $this->withTopic();
        $this->as($this->tenant, function () use ($project): void {
            app(PipelineOrchestrator::class)->start($project, Stage::Research);
            PipelineStage::query()->update(['status' => 'running', 'heartbeat_at' => now()]);
            $this->assertSame(0, app(PipelineRecovery::class)->run());
            $this->travel(5)->hours();
            $this->assertSame(1, app(PipelineRecovery::class)->run());
        });
        Queue::assertPushed(RunPipelineStage::class, 2);
    }

    public function test_rendering_never_runs_inside_a_web_request(): void
    {
        Queue::fake();
        $project = $this->finishedProject($this->tenant);
        $this->actingAs($this->tenant->owner)->post("/projects/{$project->id}/start", ['from' => 'render'])->assertSessionHas('success');
        Queue::assertPushedOn('render', RunPipelineStage::class);
    }

    public function test_automation_makes_one_long_video_and_two_shorts_once_a_day(): void
    {
        Queue::fake();
        $channel = $this->channel($this->tenant);
        $this->as($this->tenant, function () use ($channel): void {
            $channel->settings->update(['automation_enabled' => true]);
            $planner = app(AutomationPlanner::class);
            $planner->setEnabled(true);
            $this->assertSame(3, $planner->run());
            $this->assertSame(0, $planner->run(), 'Running again on the same day must not add videos.');
            $this->assertSame(['long' => 1, 'short' => 2], VideoProject::query()->toBase()->groupBy('format')->selectRaw('format, count(*) as n')->orderBy('format')->pluck('n', 'format')->all());

            $this->travel(1)->days();
            $this->assertSame(3, $planner->run());
            $planner->setEnabled(false);
            $this->travel(1)->days();
            $this->assertSame(0, $planner->run());
            $this->assertSame(6, AutomationRun::query()->count());
        });
    }

    public function test_the_scheduler_queues_one_job_per_workspace(): void
    {
        Queue::fake();
        $this->workspace(name: 'Second');
        $this->artisan('tenants:run', ['task' => 'automation'])->assertSuccessful();
        Queue::assertPushed(RunTenantTask::class, 2);
    }

    private function withTopic(): VideoProject
    {
        $project = $this->project($this->tenant);

        return $this->as($this->tenant, function () use ($project): VideoProject {
            $topic = ContentTopic::query()->create(['youtube_channel_id' => $project->youtube_channel_id, 'title' => 'Tides', 'topic_hash' => hash('sha256', $project->id), 'format' => 'short', 'status' => 'used']);
            $project->update(['content_topic_id' => $topic->id]);

            return $project->refresh();
        });
    }

    private function rerun(PipelineStage $stage): void
    {
        RunPipelineStage::dispatch($this->tenant->id, $stage->id, $stage->run, $stage->stage);
    }

    /** @return list<object> */
    private function dependencies(): array
    {
        return array_map(app(...), [TenantContext::class, PipelineOrchestrator::class, CreditService::class, StagePricing::class, EntitlementService::class, UsageService::class]);
    }
}
