<?php

declare(strict_types=1);

namespace App\Services\Production\Stages;

use App\Models\VideoProject;
use App\Services\Production\StageHandler;
use App\Services\Production\StageRun;
use App\Services\Youtube\VideoPublisher;

final class ConfirmStage implements StageHandler
{
    public function __construct(private readonly VideoPublisher $publisher) {}

    public function handle(VideoProject $project, StageRun $run): void
    {
        $this->publisher->confirm($project, $run);
    }
}
