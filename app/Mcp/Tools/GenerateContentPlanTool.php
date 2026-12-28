<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Jobs\DiscoverTopics;
use App\Models\ContentPlan;
use App\Models\Niche;
use App\Services\Billing\EntitlementService;
use App\Tenancy\TenantContext;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;

final class GenerateContentPlanTool extends TenantTool
{
    protected string $name = 'generate_content_plan';

    protected string $description = 'Fill a content calendar with one new topic per day. Uses credits. Topics appear in the calendar shortly afterwards.';

    protected string $scope = 'content:write';

    protected bool $mutates = true;

    protected function rules(): array
    {
        return [
            'channel_id' => ['required', 'uuid'],
            'niche_id' => ['nullable', 'uuid'],
            'days' => ['required', 'integer', 'between:1,14'],
            'format' => ['required', 'in:long,short'],
        ];
    }

    protected function inputs(JsonSchema $schema): array
    {
        return [
            'channel_id' => $schema->string()->description('Channel ID from list_channels.')->required(),
            'niche_id' => $schema->string()->description('Optional niche ID.'),
            'days' => $schema->integer()->description('1 to 14.')->min(1)->max(14)->required(),
            'format' => $schema->string()->enum(['long', 'short'])->required(),
        ];
    }

    protected function execute(array $input): array
    {
        app(EntitlementService::class)->assertUsable();
        $channel = $this->channel($input['channel_id']);
        $niche = isset($input['niche_id']) ? Niche::query()->findOrFail($input['niche_id']) : null;
        $start = today()->addDay();
        $plan = ContentPlan::query()->create(['youtube_channel_id' => $channel->id, 'title' => 'Plan from '.$start->toDateString(), 'starts_on' => $start, 'ends_on' => $start->copy()->addDays((int) $input['days'] - 1)]);
        $id = (string) Str::uuid7();
        DiscoverTopics::dispatch(app(TenantContext::class)->id(), $id, $channel->id, $niche?->id, $input['format'], (int) $input['days'], $plan->id);

        return ['job_id' => $id, 'content_plan_id' => $plan->id, 'status' => 'queued'];
    }
}
