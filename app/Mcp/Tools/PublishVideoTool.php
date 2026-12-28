<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Services\Production\PipelineOrchestrator;
use Illuminate\Contracts\JsonSchema\JsonSchema;

final class PublishVideoTool extends TenantTool
{
    protected string $name = 'publish_video';

    protected string $description = 'Publish a finished video now. Safety checks run again first and cannot be skipped.';

    protected string $scope = 'publishing:write';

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
        $job = app(PipelineOrchestrator::class)->publish($this->project($input['project_id']));

        return ['job_id' => $job->id, 'project_id' => $job->video_project_id, 'status' => $job->status];
    }
}
