<?php

declare(strict_types=1);

namespace Tests\Feature\Production;

use App\Enums\ProjectStatus;
use App\Enums\Stage;
use App\Models\ContentTopic;
use App\Models\Tenant;
use App\Models\VideoProject;
use App\Services\Media\FFmpeg;
use App\Services\Production\PipelineOrchestrator;
use App\Services\Tenancy\TenantStorageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\FakeApis;
use Tests\Support\StudioFixtures;
use Tests\TestCase;

/** Remote APIs are fake, but the video is really rendered, probed and decoded by FFmpeg. */
#[Group('ffmpeg')]
class FullVideoTest extends TestCase
{
    use FakeApis, RefreshDatabase, StudioFixtures;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['ffmpeg', 'ffprobe'] as $tool) {
            if (! rescue(fn (): bool => Process::run([config("automation.{$tool}"), '-version'])->successful(), false, false)) {
                $this->markTestSkipped("{$tool} is not installed. Set FFMPEG_BINARY and FFPROBE_BINARY to run this test.");
            }
        }
        Storage::fake('local');
        $this->tenant = $this->workspace();
        $this->audio = $this->media(['-f', 'lavfi', '-i', 'sine=frequency=330:duration=1.6', '-b:a', '128k'], 'mp3');
        $this->image = $this->media(['-f', 'lavfi', '-i', 'testsrc2=size=1024x1536', '-frames:v', '1'], 'png');
    }

    public function test_a_short_goes_from_topic_to_published_on_youtube(): void
    {
        $this->fakeApis();
        $project = $this->readyToStart();
        $this->as($this->tenant, function () use ($project): void {
            app(PipelineOrchestrator::class)->start($project, Stage::Research);
            $project->refresh();
            $this->assertSame(ProjectStatus::Published, $project->status, (string) $project->failure_message);
            $this->assertSame(10, $project->stages()->where('status', 'completed')->count());
            $this->assertSame('dQw4w9WgXcQ', $project->publication->youtube_video_id);

            $path = sys_get_temp_dir().'/'.uniqid('render').'.mp4';
            app(TenantStorageService::class)->copyToLocal($project->latestAsset('render'), $path);
            $info = app(FFmpeg::class)->probe($path);
            unlink($path);
            $this->assertSame([1080, 1920], [$info['width'], $info['height']]);
            $this->assertTrue($info['has_audio']);
            $this->assertGreaterThan(4800, $info['duration_ms']);
        });
    }

    public function test_a_video_with_a_safety_problem_is_held_and_never_uploaded(): void
    {
        $this->fakeApis(['v1/responses' => fn ($r) => $r['text']['format']['name'] === 'safety_review' ? $this->text(['unsupported_claims' => ['The sea is green.'], 'policy_issues' => []]) : null]);
        $project = $this->readyToStart();
        $this->as($this->tenant, function () use ($project): void {
            app(PipelineOrchestrator::class)->start($project, Stage::Research);
            $this->assertSame(ProjectStatus::Quarantined, $project->refresh()->status);
            $this->assertNull($project->publication);
        });
        $this->assertEmpty(array_filter($this->calls, fn (string $c): bool => str_contains($c, '/upload/')));
    }

    private function readyToStart(): VideoProject
    {
        $project = $this->project($this->tenant, attributes: ['target_duration_seconds' => 15]);

        return $this->as($this->tenant, function () use ($project): VideoProject {
            $topic = ContentTopic::query()->create(['youtube_channel_id' => $project->youtube_channel_id, 'title' => 'Tides', 'topic_hash' => hash('sha256', $project->id), 'format' => 'short', 'status' => 'used']);
            $project->update(['content_topic_id' => $topic->id]);

            return $project->refresh();
        });
    }

    /** @param list<string> $arguments */
    private function media(array $arguments, string $extension): string
    {
        $name = uniqid('fixture').'.'.$extension;
        app(FFmpeg::class)->run([...$arguments, $name], sys_get_temp_dir(), 60);
        $bytes = (string) file_get_contents(sys_get_temp_dir().'/'.$name);
        unlink(sys_get_temp_dir().'/'.$name);

        return $bytes;
    }
}
