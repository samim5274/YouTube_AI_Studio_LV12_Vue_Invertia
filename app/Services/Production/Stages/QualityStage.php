<?php

declare(strict_types=1);

namespace App\Services\Production\Stages;

use App\Exceptions\ContentQuarantined;
use App\Models\VideoProject;
use App\Services\Production\StageHandler;
use App\Services\Production\StageRun;
use App\Services\Safety\SafetyGate;

final class QualityStage implements StageHandler
{
    public function __construct(private readonly SafetyGate $gate) {}

    public function handle(VideoProject $project, StageRun $run): void
    {
        $failed = $this->gate->evaluate($project, $run->heartbeat(...));
        if ($failed !== []) {
            throw new ContentQuarantined($failed);
        }
        $run->log('All safety checks passed.');
    }
}
