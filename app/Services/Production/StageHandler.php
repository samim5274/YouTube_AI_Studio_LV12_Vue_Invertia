<?php

declare(strict_types=1);

namespace App\Services\Production;

use App\Models\VideoProject;

interface StageHandler
{
    /** Must be safe to run again: skip work that already produced a stored result. */
    public function handle(VideoProject $project, StageRun $run): void;
}
