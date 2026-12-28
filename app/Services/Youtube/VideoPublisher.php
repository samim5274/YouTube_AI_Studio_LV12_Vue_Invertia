<?php

declare(strict_types=1);

namespace App\Services\Youtube;

use App\Enums\ProjectStatus;
use App\Exceptions\DomainException;
use App\Exceptions\ProviderException;
use App\Exceptions\StageWaiting;
use App\Models\VideoProject;
use App\Models\VideoPublication;
use App\Services\AuditLogger;
use App\Services\Billing\UsageService;
use App\Services\Production\AssetService;
use App\Services\Production\StageRun;
use App\Services\Safety\SafetyGate;
use App\Services\Tenancy\TenantStorageService;

/**
 * Uploads privately, waits for YouTube to finish processing, then goes public or
 * schedules. The upload session is saved before any bytes are sent and is always
 * asked what happened before anything is sent again, so a retry cannot create a
 * second video.
 */
final class VideoPublisher
{
    public function __construct(
        private readonly YoutubeClient $youtube,
        private readonly SafetyGate $gate,
        private readonly AssetService $assets,
        private readonly TenantStorageService $storage,
        private readonly UsageService $usage,
        private readonly AuditLogger $audit,
    ) {}

    public function upload(VideoProject $project, StageRun $run): void
    {
        $this->gate->assertPublishable($project);
        $channel = $project->channel;
        $render = $project->latestAsset('render');
        $metadata = $project->metadata;
        $settings = $channel->settings;

        $publication = VideoPublication::query()->firstOrCreate(['video_project_id' => $project->id], [
            'youtube_channel_id' => $channel->id, 'status' => 'pending', 'privacy' => $settings->privacy, 'publish_at' => $project->scheduled_publish_at,
        ]);
        if ($publication->youtube_video_id === null) {
            if ($publication->render_checksum !== null && $publication->render_checksum !== $render->checksum && $publication->bytes_sent) {
                $this->needsReconciliation($publication);
            }
            $this->assets->inWorkspace(function (string $dir) use ($publication, $render, $metadata, $settings, $channel, $run): void {
                $path = $dir.'/video.mp4';
                $this->storage->copyToLocal($render, $path);
                $bytes = (int) filesize($path);
                $state = $publication->upload_session === null ? new UploadState(gone: true) : $this->youtube->uploadState($channel, $publication->upload_session, $bytes);

                if ($state->gone) {
                    // The final part may have arrived before the session vanished. Never guess.
                    if ($publication->bytes_sent) {
                        $this->needsReconciliation($publication);
                    }
                    $session = $this->youtube->startUpload($channel, [
                        'snippet' => ['title' => $metadata->title, 'description' => $metadata->description, 'tags' => $metadata->tags, 'categoryId' => $metadata->category_id],
                        'status' => ['privacyStatus' => 'private', 'selfDeclaredMadeForKids' => $settings->made_for_kids, 'containsSyntheticMedia' => $metadata->contains_synthetic_media],
                    ], $bytes, 'video/mp4');
                    $publication->update(['status' => 'uploading', 'upload_session' => $session, 'render_checksum' => $render->checksum]);
                    $state = new UploadState;
                }
                if ($state->videoId === null) {
                    $mark = function (int $offset) use ($publication, $bytes): void {
                        if (! $publication->bytes_sent && $bytes - $offset <= YoutubeClient::CHUNK) {
                            $publication->update(['bytes_sent' => true]);
                        }
                    };
                    $mark($state->offset);
                    $state = $this->youtube->uploadBytes($channel, $publication->upload_session, $path, 'video/mp4', $state->offset, function (int $offset) use ($mark, $run, $bytes): void {
                        $mark($offset);
                        $run->progress((int) ($offset / $bytes * 95));
                    });
                    if ($state->videoId === null) {
                        $this->needsReconciliation($publication);
                    }
                }
                $publication->update(['youtube_video_id' => $state->videoId, 'status' => 'processing', 'upload_session' => null, 'last_error' => null]);
            });
            $this->audit->record('video.uploaded', 'video_publication', $publication->id, ['youtube_video_id' => $publication->youtube_video_id]);
        }
    }

    public function confirm(VideoProject $project, StageRun $run): void
    {
        $publication = $project->publication()->firstOrFail();
        $channel = $project->channel;
        $video = $this->youtube->video($channel, $publication->youtube_video_id)
            ?? throw new ProviderException('The video is no longer on YouTube.', 'video_missing');
        $status = $video['status'] ?? [];

        if (in_array($status['uploadStatus'] ?? '', ['failed', 'rejected', 'deleted'], true)) {
            $reason = $status['rejectionReason'] ?? $status['failureReason'] ?? $status['uploadStatus'];
            $publication->update(['status' => 'rejected', 'last_error' => "YouTube rejected the video: {$reason}."]);
            throw new ProviderException("YouTube rejected the video: {$reason}.", 'youtube_rejected');
        }
        if (($status['uploadStatus'] ?? '') !== 'processed' || ($video['processingDetails']['processingStatus'] ?? '') !== 'succeeded') {
            throw new StageWaiting('YouTube is still processing the video.', 60);
        }

        if (! $publication->thumbnail_set) {
            $this->assets->inWorkspace(function (string $dir) use ($project, $channel, $publication): void {
                $thumbnail = $project->latestAsset('thumbnail');
                $this->storage->copyToLocal($thumbnail, $dir.'/thumbnail.jpg');
                $this->youtube->setThumbnail($channel, $publication->youtube_video_id, $dir.'/thumbnail.jpg', $thumbnail->mime);
            });
            $publication->update(['thumbnail_set' => true]);
        }

        $scheduled = $publication->publish_at?->isFuture() && $publication->privacy === 'public';
        if (($status['privacyStatus'] ?? '') !== $publication->privacy && ! isset($status['publishAt'])) {
            $this->gate->assertPublishable($project);
            $applied = $this->youtube->updateStatus($channel, $publication->youtube_video_id, array_filter([
                'privacyStatus' => $scheduled ? 'private' : $publication->privacy,
                'publishAt' => $scheduled ? $publication->publish_at->toIso8601ZuluString() : null,
                'selfDeclaredMadeForKids' => $channel->settings->made_for_kids,
                'containsSyntheticMedia' => $project->metadata->contains_synthetic_media,
            ], fn (mixed $v): bool => $v !== null));
            $accepted = $scheduled ? isset($applied['publishAt']) : ($applied['privacyStatus'] ?? '') === $publication->privacy;
            // Trust what YouTube says it applied, not what was requested.
            if (! $accepted) {
                $publication->update(['status' => 'private_locked', 'last_error' => 'YouTube kept the video private.']);
                throw new ProviderException('YouTube kept the video private. New Google API projects stay private until they pass Google\'s audit.', 'private_locked');
            }
        } elseif (isset($status['publishAt'])) {
            $scheduled = true;
        }

        $publication->update(['status' => $scheduled ? 'scheduled' : 'published', 'published_at' => $scheduled ? null : now(), 'last_error' => null]);
        $project->update(['status' => $scheduled ? ProjectStatus::Scheduled : ProjectStatus::Published]);
        $this->usage->record('videos_published', 1, 'published:'.$publication->id, $project->id);
        $this->audit->record($scheduled ? 'video.scheduled' : 'video.published', 'video_publication', $publication->id, ['youtube_video_id' => $publication->youtube_video_id]);
        $run->log($scheduled ? 'Scheduled on YouTube.' : 'Published on YouTube.');
    }

    /** Checks whether a scheduled video has really gone public. */
    public function syncScheduled(VideoPublication $publication): void
    {
        $video = $this->youtube->video($publication->channel, (string) $publication->youtube_video_id);
        if (($video['status']['privacyStatus'] ?? null) === 'public') {
            $publication->update(['status' => 'published', 'published_at' => $publication->publish_at ?? now()]);
            $publication->project?->update(['status' => ProjectStatus::Published]);
        } elseif ($video === null) {
            $publication->update(['status' => 'missing', 'last_error' => 'The video is no longer on YouTube.']);
        }
    }

    /**
     * Settles an upload whose outcome was unknown, after a person has looked in
     * YouTube Studio: link the video that is there, or confirm there is none.
     */
    public function reconcile(VideoPublication $publication, ?string $videoId): void
    {
        if ($publication->status !== 'needs_reconciliation') {
            throw new DomainException('This upload does not need attention.', 'not_reconcilable');
        }
        if ($videoId !== null) {
            $video = $this->youtube->video($publication->channel, $videoId);
            // Only the owner can read processing details, which proves the channel owns this video.
            if (! isset($video['processingDetails'])) {
                throw new DomainException('That video was not found on this channel.', 'video_not_found');
            }
            $publication->update(['youtube_video_id' => $videoId, 'status' => 'processing', 'upload_session' => null, 'last_error' => null]);
        } else {
            $publication->update(['status' => 'pending', 'upload_session' => null, 'bytes_sent' => false, 'last_error' => null]);
        }
        $this->audit->record('video.reconciled', 'video_publication', $publication->id, ['linked' => $videoId]);
    }

    private function needsReconciliation(VideoPublication $publication): never
    {
        $publication->update(['status' => 'needs_reconciliation', 'last_error' => 'The upload may already be on YouTube.']);
        throw new ProviderException('The upload may already be on YouTube, so it was not sent again. Check YouTube Studio, then link or discard the upload.', 'needs_reconciliation');
    }
}
