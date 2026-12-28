<?php

declare(strict_types=1);

namespace App\Services\Production\Stages;

use App\Exceptions\DomainException;
use App\Models\VideoProject;
use App\Services\Ai\Contracts\ImageProvider;
use App\Services\Ai\Data\MediaResult;
use App\Services\Ai\Data\ProviderCandidate;
use App\Services\Ai\ProviderManager;
use App\Services\Media\FFmpeg;
use App\Services\Production\AssetService;
use App\Services\Production\StageHandler;
use App\Services\Production\StageRun;

final class ThumbnailStage implements StageHandler
{
    public function __construct(private readonly ProviderManager $providers, private readonly AssetService $assets, private readonly FFmpeg $ffmpeg) {}

    public function handle(VideoProject $project, StageRun $run): void
    {
        $script = $project->currentScript() ?? throw new DomainException('This video has no script yet.', 'missing_script');
        $prompt = 'Eye-catching YouTube thumbnail background with one clear subject, strong contrast and room for a title. Scene: '
            .$script->scenes[0]['visual_prompt'].'. No text, logos, watermarks or real people.';

        $this->assets->inWorkspace(function (string $dir) use ($project, $prompt): void {
            [, $candidate] = $this->providers->run('image', fn (ImageProvider $p, ProviderCandidate $c) => $p->image($c->apiKey, $c->model->code, $prompt, $project->isShort(), $dir.'/source'), $project->id);
            // JPEG keeps it far below the upload limit.
            [$w, $h] = $project->isShort() ? [1080, 1920] : [1280, 720];
            $this->ffmpeg->run(['-i', 'source', '-vf', "scale={$w}:{$h}:force_original_aspect_ratio=increase,crop={$w}:{$h}", '-frames:v', '1', '-q:v', '3', 'thumbnail.jpg'], $dir, 60);
            $this->assets->storeGenerated($project, 'thumbnail', $dir.'/thumbnail.jpg', new MediaResult('jpg', 'image/jpeg'), $candidate, ['mode' => $candidate->mode]);
        });
    }
}
