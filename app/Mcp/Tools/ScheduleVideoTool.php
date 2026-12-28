<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Services\Production\PipelineOrchestrator;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Carbon;

final class ScheduleVideoTool extends TenantTool
{
    protected string $name = 'schedule_video';

    protected string $description = 'Publish a finished video at a future time. Safety checks run again first and cannot be skipped.';

    protected string $scope = 'publishing:write';

    protected bool $mutates = true;

    protected function rules(): array
    {
        return [
            'project_id' => ['required', 'uuid'],
            'publish_at' => ['required', 'date', 'after:now'],
        ];
    }

    protected function inputs(JsonSchema $schema): array
    {
        return [
            'project_id' => $schema->string()->description('Video project ID.')->required(),
            'publish_at' => $schema->string()->description('Future time in ISO 8601, with an offset.')->required(),
        ];
    }

    protected function execute(array $input): array
    {
        $job = app(PipelineOrchestrator::class)->publish($this->project($input['project_id']), Carbon::parse($input['publish_at']));

        return ['job_id' => $job->id, 'project_id' => $job->video_project_id, 'status' => $job->status];
    }
}
