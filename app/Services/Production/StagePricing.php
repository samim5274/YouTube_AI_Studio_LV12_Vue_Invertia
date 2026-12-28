<?php

declare(strict_types=1);

namespace App\Services\Production;

use App\Enums\Stage;
use App\Models\PlatformSetting;
use App\Models\VideoProject;
use App\Services\Ai\ProviderManager;

final class StagePricing
{
    public function __construct(private readonly ProviderManager $providers) {}

    /** Credits for a stage. AI stages are free when the workspace uses its own keys. */
    public function cost(VideoProject $project, Stage $stage): int
    {
        $video = $stage === Stage::Visuals && $project->channel?->settings?->visual_mode === 'video';
        $capability = match ($stage) {
            Stage::Research, Stage::Script, Stage::Metadata, Stage::Quality => 'text',
            Stage::Voice => 'speech',
            Stage::Visuals => $video ? 'video' : 'image',
            Stage::Thumbnail => 'image',
            Stage::Render, Stage::Publish, Stage::Confirm => null,
        };
        if ($capability !== null && ! $this->providers->usesPlatformCredits($capability)) {
            return 0;
        }
        if ($stage === Stage::Visuals) {
            return $this->unit($video ? 'visuals_video' : 'visuals_image') * count($project->currentScript()->scenes ?? []);
        }

        return $this->unit($stage->value);
    }

    private function unit(string $key): int
    {
        return max(0, (int) (PlatformSetting::read('credit_costs', [])[$key] ?? config('automation.credit_costs.'.$key, 0)));
    }
}
