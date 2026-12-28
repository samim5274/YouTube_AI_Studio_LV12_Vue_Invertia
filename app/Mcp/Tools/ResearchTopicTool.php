<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Enums\Stage;
use App\Exceptions\DomainException;
use App\Models\User;
use App\Services\Production\PipelineOrchestrator;
use App\Services\Production\ProjectService;
use App\Services\Production\TopicService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

final class ResearchTopicTool extends TenantTool
{
    protected string $name = 'research_topic';

    protected string $description = 'Create a video project for a topic and research it with verified sources. Uses credits. Returns a job ID.';

    protected string $scope = 'content:write';

    protected bool $mutates = true;

    protected function rules(): array
    {
        return [
            'channel_id' => ['required', 'uuid'],
            'title' => ['required', 'string', 'max:200'],
            'angle' => ['nullable', 'string', 'max:1000'],
            'format' => ['required', 'in:long,short'],
        ];
    }

    protected function inputs(JsonSchema $schema): array
    {
        return [
            'channel_id' => $schema->string()->description('Channel ID from list_channels.')->required(),
            'title' => $schema->string()->description('Topic to research.')->max(200)->required(),
            'angle' => $schema->string()->description('Optional point of view.')->max(1000),
            'format' => $schema->string()->enum(['long', 'short'])->required(),
        ];
    }

    protected function execute(array $input): array
    {
        $job = DB::transaction(function () use ($input) {
            $channel = $this->channel($input['channel_id']);
            $topic = app(TopicService::class)->add($channel, $input['title'], $input['format'], angle: $input['angle'] ?? null)
                ?? throw new DomainException('This channel already has a very similar topic.', 'duplicate_topic');
            /** @var User $user */
            $user = Auth::user();
            $project = app(ProjectService::class)->create($channel, $input['format'], topic: $topic, autoPublish: false, creator: $user);

            return app(PipelineOrchestrator::class)->start($project, Stage::Research, Stage::Research);
        });

        return ['job_id' => $job->id, 'project_id' => $job->video_project_id, 'status' => $job->status];
    }
}
