<?php

declare(strict_types=1);

namespace App\Services\Analytics;

use App\Exceptions\ProviderException;
use App\Models\ChannelAnalytics;
use App\Models\VideoAnalytics;
use App\Models\VideoPublication;
use App\Models\YoutubeChannel;
use App\Services\Billing\EntitlementService;
use App\Services\Youtube\YoutubeClient;

/** YouTube's reporting API exposes no thumbnail impressions, so none are shown or estimated. */
final class AnalyticsService
{
    public function __construct(private readonly YoutubeClient $youtube, private readonly EntitlementService $entitlements) {}

    public function sync(int $days = 28): void
    {
        if (! $this->entitlements->isUsable() || ! $this->entitlements->hasFeature('analytics')) {
            return;
        }
        [$from, $to] = [today()->subDays($days)->toDateString(), today()->toDateString()];
        foreach (YoutubeChannel::query()->where('status', 'connected')->get() as $channel) {
            try {
                $this->syncChannel($channel, $from, $to);
            } catch (ProviderException $e) {
                $channel->update(['last_error' => $e->getMessage()]);
                report($e);
            }
        }
    }

    /** @return array<string, mixed> */
    public function summary(int $days = 28, ?string $channelId = null): array
    {
        $from = today()->subDays($days)->toDateString();
        $daily = ChannelAnalytics::query()->whereDate('date', '>=', $from)->when($channelId, fn ($q) => $q->where('youtube_channel_id', $channelId))
            ->groupBy('date')->orderBy('date')->selectRaw('date, sum(views) as views, sum(minutes_watched) as minutes, sum(subscribers_gained) as gained, sum(subscribers_lost) as lost')->get();

        return [
            'views' => (int) $daily->sum('views'), 'minutes_watched' => (int) $daily->sum('minutes'),
            'subscribers_net' => (int) $daily->sum('gained') - (int) $daily->sum('lost'),
            'daily' => $daily->map(fn ($row): array => ['date' => substr((string) $row->date, 0, 10), 'views' => (int) $row->views, 'minutes_watched' => (int) $row->minutes])->all(),
        ];
    }

    private function syncChannel(YoutubeChannel $channel, string $from, string $to): void
    {
        foreach ($this->youtube->dailyReport($channel, ['views', 'estimatedMinutesWatched', 'averageViewDuration', 'subscribersGained', 'subscribersLost'], $from, $to) as $row) {
            ChannelAnalytics::query()->updateOrCreate(['youtube_channel_id' => $channel->id, 'date' => $row['day']], [
                'views' => $row['views'], 'minutes_watched' => $row['estimatedMinutesWatched'], 'average_view_seconds' => $row['averageViewDuration'],
                'subscribers_gained' => $row['subscribersGained'], 'subscribers_lost' => $row['subscribersLost'],
            ]);
        }
        $publications = VideoPublication::query()->where('youtube_channel_id', $channel->id)->where('status', 'published')->where('published_at', '>=', now()->subDays(90))->get();
        foreach ($publications as $publication) {
            foreach ($this->youtube->dailyReport($channel, ['views', 'estimatedMinutesWatched', 'averageViewDuration'], $from, $to, $publication->youtube_video_id) as $row) {
                VideoAnalytics::query()->updateOrCreate(['video_publication_id' => $publication->id, 'date' => $row['day']], [
                    'views' => $row['views'], 'minutes_watched' => $row['estimatedMinutesWatched'], 'average_view_seconds' => $row['averageViewDuration'],
                ]);
            }
        }
    }
}
