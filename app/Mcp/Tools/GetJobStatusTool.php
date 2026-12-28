<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Models\PipelineStage;
use App\Tenancy\TenantContext;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Cache;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
final class GetJobStatusTool extends TenantTool
{
    protected string $name = 'get_job_status';

    protected string $description = 'Check a job returned by another tool.';

    protected string $scope = 'content:read';

    protected function rules(): array
    {
        return [
            'job_id' => ['required', 'uuid'],
        ];
    }

    protected function inputs(JsonSchema $schema): array
    {
        return [
            'job_id' => $schema->string()->description('Job ID.')->required(),
        ];
    }

    protected function execute(array $input): array
    {
        $topics = Cache::get(app(TenantContext::class)->cacheKey('topics:'.$input['job_id']));
        if (is_array($topics)) {
            return ['job_id' => $input['job_id'], ...$topics];
        }
        $job = PipelineStage::query()->find($input['job_id']) ?? throw new ModelNotFoundException;

        return ['job_id' => $job->id, 'project_id' => $job->video_project_id, 'stage' => $job->stage->value, 'status' => $job->status, 'progress' => $job->progress, 'error' => $job->error];
    }
}
