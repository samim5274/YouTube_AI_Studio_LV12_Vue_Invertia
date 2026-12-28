<?php

declare(strict_types=1);

namespace App\Services\Production\Stages;

use App\Exceptions\DomainException;
use App\Models\VideoProject;
use App\Models\VideoRenderJob;
use App\Models\VideoScene;
use App\Services\Media\VideoRenderer;
use App\Services\Production\AssetService;
use App\Services\Production\StageHandler;
use App\Services\Production\StageRun;
use App\Services\Tenancy\TenantStorageService;
use Throwable;

final class RenderStage implements StageHandler
{
    public function __construct(private readonly VideoRenderer $renderer, private readonly AssetService $assets, private readonly TenantStorageService $storage) {}

    public function handle(VideoProject $project, StageRun $run): void
    {
        $script = $project->currentScript();
        $scenes = VideoScene::query()->with(['voiceAsset', 'visualAsset'])->where('script_version_id', $script?->id)->orderBy('position')->get();
        if ($script === null || $scenes->count() !== count($script->scenes) || $scenes->contains(fn (VideoScene $s): bool => $s->voiceAsset === null || $s->visualAsset === null)) {
            throw new DomainException('Every scene needs narration and a visual before rendering.', 'missing_assets');
        }

        $job = VideoRenderJob::query()->create(['video_project_id' => $project->id, 'status' => 'running']);
        try {
            $this->assets->inWorkspace(function (string $dir) use ($project, $script, $scenes, $run, $job): void {
                $inputs = [];
                foreach ($scenes as $i => $scene) {
                    $this->storage->copyToLocal($scene->voiceAsset, "{$dir}/voice{$i}");
                    $this->storage->copyToLocal($scene->visualAsset, "{$dir}/visual{$i}");
                    $inputs[] = [
                        'audio' => "voice{$i}", 'visual' => "visual{$i}", 'is_video' => $scene->visualAsset->kind === 'video',
                        'narration' => $scene->narration, 'duration_ms' => (int) $scene->duration_ms,
                    ];
                }
                $output = $this->renderer->render($inputs, $project->isShort(), $project->channel?->settings->burn_subtitles ?? true, $dir, function (int $percent) use ($run, $job): void {
                    $run->progress($percent);
                    $job->update(['progress' => $percent]);
                });
                $metadata = ['script_version_id' => $script->id, 'expected_ms' => $scenes->sum('duration_ms')];
                $this->assets->storeDerived($project, 'subtitle', $output['subtitles'], 'srt', 'application/x-subrip', $metadata);
                $asset = $this->assets->storeDerived($project, 'render', $output['video'], 'mp4', 'video/mp4', $metadata);
                $job->update(['status' => 'completed', 'progress' => 100, 'video_asset_id' => $asset->id, 'finished_at' => now()]);
            });
        } catch (Throwable $e) {
            $job->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 1000), 'finished_at' => now()]);
            throw $e;
        }
    }
}
