<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Services\Safety\SafetyGate;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
final class ValidateScriptTool extends TenantTool
{
    protected string $name = 'validate_script';

    protected string $description = 'Check the current script for unsourced claims and repeated content. The full safety review still runs before publishing.';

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
        $problems = app(SafetyGate::class)->scriptProblems($this->project($input['project_id']));

        return ['passed' => $problems === [], 'problems' => $problems];
    }
}
