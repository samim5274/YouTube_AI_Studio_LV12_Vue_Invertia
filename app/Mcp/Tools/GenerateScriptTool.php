<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Enums\Stage;
use App\Services\Production\PipelineOrchestrator;
use Illuminate\Contracts\JsonSchema\JsonSchema;

final class GenerateScriptTool extends TenantTool
{
    protected string $name = 'generate_script';

    protected string $description = 'Write a script for a researched project. Uses credits. Returns a job ID.';

    protected string $scope = 'content:write';

    protected bool $mutates = true;

    protected function rules(): array
    {
        return [
            'project_id' => ['required', 'uuid'],
        ];
    }

    protected function inputs(JsonSchema $schema): array
    {
        return [
            'project_id' => $schema->string()->description('Video project ID.')->required(),
        ];
    }

    protected function execute(array $input): array
    {
        $job = app(PipelineOrchestrator::class)->start($this->project($input['project_id']), Stage::Script, Stage::Script);

        return ['job_id' => $job->id, 'project_id' => $job->video_project_id, 'status' => $job->status];
    }
}
