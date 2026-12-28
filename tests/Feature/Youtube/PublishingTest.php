<?php

declare(strict_types=1);

namespace Tests\Feature\Youtube;

use App\Enums\ProjectStatus;
use App\Enums\Stage;
use App\Jobs\RunPipelineStage;
use App\Models\PipelineStage;
use App\Models\Tenant;
use App\Models\VideoProject;
use App\Services\Production\PipelineOrchestrator;
use App\Services\Youtube\VideoPublisher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeApis;
use Tests\Support\StudioFixtures;
use Tests\TestCase;

class PublishingTest extends TestCase
{
    use FakeApis, RefreshDatabase, StudioFixtures;

    private Tenant $tenant;

    private VideoProject $project;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->tenant = $this->workspace();
        $this->project = $this->finishedProject($this->tenant);
        $this->as($this->tenant, fn () => $this->passChecks($this->project));
    }

    public function test_it_uploads_privately_then_publishes_after_youtube_has_processed_it(): void
    {
        $this->fakeApis();
        $this->publish();
        $this->assertSame(ProjectStatus::Published, $this->project->status);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'uploadType=resumable') && $r['status']['privacyStatus'] === 'private' && $r['status']['containsSyntheticMedia'] === true);
        $this->assertLessThan(array_search('PUT /youtube/v3/videos', $this->calls, true), array_search('GET /youtube/v3/videos', $this->calls, true));
    }

    public function test_nothing_is_uploaded_when_the_checks_are_missing_failed_or_outdated(): void
    {
        $this->fakeApis();
        $break = [
            'outdated' => fn () => $this->project->metadata->update(['title' => 'A different title']),
            'failed' => fn () => $this->project->reviews()->where('check', 'youtube_policy')->update(['result' => 'failed']),
            'missing' => fn () => $this->project->copyrightChecks()->where('check', 'license_terms')->delete(),
        ];
        foreach ($break as $name => $change) {
            $this->as($this->tenant, function () use ($change): void {
                $this->project->metadata->update(['title' => 'How tides work']);
                $this->passChecks($this->project->refresh());
                $change();
            });
            $this->publish();
            $this->assertSame(ProjectStatus::Quarantined, $this->project->status, $name);
        }
        $this->assertSame([], $this->calls);
    }

    public function test_an_unclear_upload_is_never_repeated_without_a_person(): void
    {
        $this->fakeApis(['upload/session-1' => fn ($r) => $r->hasHeader('Content-Range', 'bytes */600') ? Http::response('', 404) : throw new ConnectionException('reset')]);
        $this->publish();
        $this->as($this->tenant, function (): void {
            $stage = $this->project->stages()->where('stage', 'publish')->first();
            RunPipelineStage::dispatch($this->tenant->id, $stage->id, $stage->run, Stage::Publish);
        });
        $this->project->refresh();
        $publication = $this->as($this->tenant, fn () => $this->project->publication()->first());
        $this->assertSame('needs_reconciliation', $publication->status);
        $this->assertCount(1, array_filter($this->calls, fn (string $c): bool => $c === 'POST /upload/youtube/v3/videos'));
    }

    public function test_an_interrupted_upload_continues_where_youtube_left_off(): void
    {
        $this->as($this->tenant, fn () => $this->project->publication()->create(['youtube_channel_id' => $this->project->youtube_channel_id, 'status' => 'uploading', 'privacy' => 'public', 'upload_session' => 'https://www.googleapis.com/upload/session-1', 'render_checksum' => $this->project->latestAsset('render')->checksum]));
        $this->fakeApis(['upload/session-1' => fn ($r) => $r->hasHeader('Content-Range', 'bytes */600') ? Http::response('', 308, ['Range' => 'bytes=0-255']) : null]);
        $this->publish();
        Http::assertSent(fn ($r) => $r->hasHeader('Content-Range', 'bytes 256-599/600'));
        $this->assertNotContains('POST /upload/youtube/v3/videos', $this->calls);
        $this->assertSame(ProjectStatus::Published, $this->project->status);
    }

    public function test_a_video_youtube_keeps_private_is_not_reported_as_published(): void
    {
        $this->fakeApis(['PUT https://www.googleapis.com/youtube/v3/videos' => fn () => Http::response(['status' => ['privacyStatus' => 'private']])]);
        $this->publish();
        $this->assertSame(ProjectStatus::Failed, $this->project->status);
        $this->assertSame('private_locked', $this->as($this->tenant, fn () => $this->project->publication()->first()->status));
    }

    public function test_a_scheduled_video_only_counts_as_published_once_it_is_public(): void
    {
        $this->fakeApis();
        $at = now()->addDay()->startOfMinute();
        $this->as($this->tenant, fn () => $this->project->update(['scheduled_publish_at' => $at]));
        $this->publish();
        $this->assertSame(ProjectStatus::Scheduled, $this->project->status);
        Http::assertSent(fn ($r) => $r->method() === 'PUT' && ($r['status']['publishAt'] ?? null) === $at->toIso8601ZuluString() && $r['status']['privacyStatus'] === 'private');

        $sync = fn () => $this->as($this->tenant, fn () => app(VideoPublisher::class)->syncScheduled($this->project->publication()->first()));
        $sync();
        $this->assertSame(ProjectStatus::Scheduled, $this->fresh()->status);
    }

    public function test_a_rejected_video_is_reported(): void
    {
        $this->fakeApis(['GET https://www.googleapis.com/youtube/v3/videos' => fn () => $this->remoteVideo(['uploadStatus' => 'rejected', 'rejectionReason' => 'duplicate'])]);
        $this->publish();
        $this->assertSame(ProjectStatus::Failed, $this->project->status);
        $this->assertStringContainsString('duplicate', (string) $this->project->failure_message);
    }

    public function test_a_revoked_google_grant_asks_for_a_new_connection(): void
    {
        config(['services.google' => ['client_id' => 'id', 'client_secret' => 'secret']]);
        $this->fakeApis(['oauth2.googleapis.com/token' => fn () => Http::response(['error' => 'invalid_grant'], 400)]);
        $this->as($this->tenant, fn () => $this->project->channel->token()->first()->update(['expires_at' => now()->subHour()]));
        $this->publish();
        $this->assertSame('reauth_required', $this->as($this->tenant, fn () => $this->project->channel()->first()->status));
        $this->assertSame(ProjectStatus::Failed, $this->project->status);
    }

    public function test_editing_details_after_the_checks_forces_them_to_run_again(): void
    {
        $this->as($this->tenant, fn () => $this->project->update(['status' => 'ready']));
        Queue::fake();
        $this->actingAs($this->tenant->owner)->post("/projects/{$this->project->id}/publish")->assertSessionHas('success');
        Queue::assertPushed(RunPipelineStage::class, fn ($job) => $this->as($this->tenant, fn () => PipelineStage::query()->find($job->stageId)->stage === Stage::Quality));
    }

    private function publish(): void
    {
        $this->as($this->tenant, fn () => app(PipelineOrchestrator::class)->start($this->fresh(), Stage::Publish));
        $this->fresh();
    }

    private function fresh(): VideoProject
    {
        return $this->project = $this->as($this->tenant, fn () => VideoProject::query()->findOrFail($this->project->id));
    }
}
