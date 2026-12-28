<?php

declare(strict_types=1);

namespace App\Services\Production\Stages;

use App\Exceptions\DomainException;
use App\Models\VideoProject;
use App\Models\VideoScene;
use App\Models\VoiceGeneration;
use App\Models\VoiceProfile;
use App\Services\Ai\Contracts\SpeechProvider;
use App\Services\Ai\Data\ProviderCandidate;
use App\Services\Ai\ProviderManager;
use App\Services\Media\FFmpeg;
use App\Services\Production\AssetService;
use App\Services\Production\StageHandler;
use App\Services\Production\StageRun;

final class VoiceStage implements StageHandler
{
    public function __construct(private readonly ProviderManager $providers, private readonly AssetService $assets, private readonly FFmpeg $ffmpeg) {}

    public function handle(VideoProject $project, StageRun $run): void
    {
        $script = $project->currentScript() ?? throw new DomainException('This video has no script yet.', 'missing_script');
        $voice = $project->channel?->settings?->voiceProfile ?? VoiceProfile::query()->where('is_default', true)->first()
            ?? throw new DomainException('Add a voice profile in Settings before generating narration.', 'voice_profile_required');

        foreach ($script->scenes as $i => $scene) {
            $record = VideoScene::query()->firstOrCreate(
                ['script_version_id' => $script->id, 'position' => $i],
                ['video_project_id' => $project->id, 'narration' => $scene['narration'], 'visual_prompt' => $scene['visual_prompt']],
            );
            if ($record->voice_asset_id === null) {
                $this->assets->inWorkspace(fn (string $dir) => $this->narrate($project, $record, $voice, $dir));
            }
            $run->progress((int) (($i + 1) / count($script->scenes) * 100));
        }
    }

    private function narrate(VideoProject $project, VideoScene $scene, VoiceProfile $voice, string $directory): void
    {
        $path = $directory.'/voice';
        [$result, $candidate] = $this->providers->run('speech', fn (SpeechProvider $p, ProviderCandidate $c) => $p->synthesize(
            $c->apiKey, $c->model->code, $scene->narration, $voice->voice_id, $voice->language, $voice->settings ?? [], $path,
        ), $project->id, $voice->provider);
        $duration = $this->ffmpeg->probe($path)['duration_ms'];
        if ($duration < 200) {
            throw new \RuntimeException('Narration audio is empty.');
        }
        $asset = $this->assets->storeGenerated($project, 'voice', $path, $result, $candidate, ['scene' => $scene->position, 'mode' => $candidate->mode]);
        $scene->update(['voice_asset_id' => $asset->id, 'duration_ms' => $duration]);
        VoiceGeneration::query()->create(['video_scene_id' => $scene->id, 'voice_profile_id' => $voice->id, 'video_asset_id' => $asset->id, 'characters' => mb_strlen($scene->narration)]);
    }
}
