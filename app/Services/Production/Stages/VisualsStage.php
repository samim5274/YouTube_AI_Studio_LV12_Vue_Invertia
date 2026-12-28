<?php

declare(strict_types=1);

namespace App\Services\Production\Stages;

use App\Exceptions\DomainException;
use App\Models\VideoProject;
use App\Models\VideoScene;
use App\Services\Ai\Contracts\ImageProvider;
use App\Services\Ai\Contracts\VideoProvider;
use App\Services\Ai\Data\ProviderCandidate;
use App\Services\Ai\ProviderManager;
use App\Services\Production\AssetService;
use App\Services\Production\StageHandler;
use App\Services\Production\StageRun;

final class VisualsStage implements StageHandler
{
    public function __construct(private readonly ProviderManager $providers, private readonly AssetService $assets) {}

    public function handle(VideoProject $project, StageRun $run): void
    {
        $settings = $project->channel?->settings;
        $video = $settings?->visual_mode === 'video';
        $scenes = VideoScene::query()->where('script_version_id', $project->currentScript()?->id)->orderBy('position')->get();
        if ($scenes->isEmpty()) {
            throw new DomainException('Generate the narration before the visuals.', 'missing_scenes');
        }

        foreach ($scenes as $i => $scene) {
            // Scenes finished by an earlier attempt are kept, so a retry never pays twice for them.
            if ($scene->visual_asset_id === null) {
                $prompt = $scene->visual_prompt.($settings?->visual_style ? '. Style: '.$settings->visual_style : '').'. No text, captions, logos or watermarks.';
                $this->assets->inWorkspace(function (string $dir) use ($project, $scene, $video, $prompt, $run): void {
                    $path = $dir.'/visual';
                    [$result, $candidate] = $video
                        ? $this->providers->run('video', fn (VideoProvider $p, ProviderCandidate $c) => $p->video($c->apiKey, $c->model->code, $prompt, (int) ceil(($scene->duration_ms ?? 5000) / 1000), $project->isShort(), $path, $run->heartbeat(...)), $project->id)
                        : $this->providers->run('image', fn (ImageProvider $p, ProviderCandidate $c) => $p->image($c->apiKey, $c->model->code, $prompt, $project->isShort(), $path), $project->id);
                    $asset = $this->assets->storeGenerated($project, $video ? 'video' : 'image', $path, $result, $candidate, ['scene' => $scene->position, 'mode' => $candidate->mode]);
                    $scene->update(['visual_asset_id' => $asset->id]);
                });
            }
            $run->progress((int) (($i + 1) / $scenes->count() * 100));
        }
    }
}
