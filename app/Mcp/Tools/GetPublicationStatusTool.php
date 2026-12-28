<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Http\Controllers\PublishingController;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
final class GetPublicationStatusTool extends TenantTool
{
    protected string $name = 'get_publication_status';

    protected string $description = 'Show the production and YouTube publishing status of a project.';

    protected string $scope = 'content:read';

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
        $project = $this->project($input['project_id']);
        $publication = $project->publication()->first();

        return ['project_status' => $project->status->value, 'failure' => $project->failure_message, 'publication' => $publication ? PublishingController::data($publication) : null];
    }
}
