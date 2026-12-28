<?php

declare(strict_types=1);

namespace App\Services\Production;

use App\Enums\ProjectStatus;
use App\Exceptions\DomainException;
use App\Models\ContentTopic;
use App\Models\Niche;
use App\Models\Tenant;
use App\Models\User;
use App\Models\VideoProject;
use App\Models\YoutubeChannel;
use App\Services\Billing\EntitlementService;
use App\Tenancy\TenantContext;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

final class ProjectService
{
    public function __construct(private readonly TenantContext $context, private readonly EntitlementService $entitlements) {}

    public function create(YoutubeChannel $channel, string $format, ?Niche $niche = null, ?ContentTopic $topic = null, ?int $duration = null, bool $autoPublish = true, ?CarbonInterface $publishAt = null, ?User $creator = null): VideoProject
    {
        if ($channel->status !== 'connected') {
            throw new DomainException('Connect this YouTube channel first.', 'channel_not_connected');
        }
        if ($topic !== null && $topic->youtube_channel_id !== $channel->id) {
            throw new DomainException('That topic belongs to a different channel.', 'topic_channel_mismatch');
        }
        $duration ??= min((int) config('automation.durations.'.$format), $this->entitlements->plan()->max_video_duration_seconds);

        return DB::transaction(function () use ($channel, $format, $niche, $topic, $duration, $autoPublish, $publishAt, $creator): VideoProject {
            Tenant::query()->whereKey($this->context->id())->lockForUpdate()->first();
            $this->entitlements->assertCanCreateVideo($duration);
            if ($topic !== null && ContentTopic::query()->whereKey($topic->id)->whereIn('status', ['suggested', 'approved'])->update(['status' => 'used']) === 0) {
                throw new DomainException('That topic has already been used.', 'topic_used');
            }

            return VideoProject::query()->create([
                'youtube_channel_id' => $channel->id, 'niche_id' => $niche->id ?? $topic?->niche_id, 'content_topic_id' => $topic?->id,
                'title' => $topic->title ?? 'New '.($format === 'short' ? 'Short' : 'video').($niche ? ' about '.$niche->name : ''),
                'format' => $format, 'status' => ProjectStatus::Draft, 'auto_publish' => $autoPublish, 'target_duration_seconds' => $duration,
                'language' => $channel->settings->language ?? 'en', 'scheduled_publish_at' => $publishAt, 'created_by' => $creator?->id,
            ]);
        });
    }
}
