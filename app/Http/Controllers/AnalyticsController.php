<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\VideoAnalytics;
use App\Models\VideoPublication;
use App\Models\YoutubeChannel;
use App\Services\Analytics\AnalyticsService;
use App\Services\Billing\EntitlementService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AnalyticsController extends Controller
{
    public function __invoke(Request $request, AnalyticsService $analytics, EntitlementService $entitlements): Response
    {
        $data = $request->validate(['days' => ['nullable', 'integer', 'in:7,28,90'], 'channel' => ['nullable', 'uuid']]);
        $days = (int) ($data['days'] ?? 28);
        $allowed = $entitlements->hasFeature('analytics');
        $channel = isset($data['channel']) ? YoutubeChannel::query()->findOrFail($data['channel']) : null;
        $totals = $allowed ? VideoAnalytics::query()->whereDate('date', '>=', today()->subDays($days))->groupBy('video_publication_id')
            ->selectRaw('video_publication_id, sum(views) as views, sum(minutes_watched) as minutes')->orderByDesc('views')->limit(20)->get()->keyBy('video_publication_id') : collect();
        $publications = VideoPublication::query()->with('project:id,tenant_id,title')->whereIn('id', $totals->keys())->get();

        return Inertia::render('Analytics/Index', [
            'allowed' => $allowed, 'days' => $days, 'channelId' => $channel?->id,
            'summary' => $allowed ? $analytics->summary($days, $channel?->id) : null,
            'videos' => $publications->map(fn (VideoPublication $p): array => ['id' => $p->id, 'title' => $p->project?->title, 'views' => (int) $totals[$p->id]->views, 'minutes_watched' => (int) $totals[$p->id]->minutes])->sortByDesc('views')->values(),
            'channels' => YoutubeChannel::query()->orderBy('title')->get(['id', 'title']),
        ]);
    }
}
