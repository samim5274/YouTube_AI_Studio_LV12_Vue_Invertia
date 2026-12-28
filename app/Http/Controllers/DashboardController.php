<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\TenantAiSetting;
use App\Models\VideoProject;
use App\Models\VoiceProfile;
use App\Models\YoutubeChannel;
use App\Services\Automation\AutomationPlanner;
use App\Services\Billing\EntitlementService;
use App\Services\Billing\UsageService;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(AutomationPlanner $automation, UsageService $usage, EntitlementService $entitlements): Response
    {
        $counts = VideoProject::query()->groupBy('status')->selectRaw('status, count(*) as total')->toBase()->pluck('total', 'status');
        $settings = $automation->settings();
        $channels = YoutubeChannel::query()->where('status', 'connected')->count();

        return Inertia::render('Dashboard/Index', [
            'stats' => [
                'channels' => $channels, 'videos' => (int) $counts->sum(), 'published' => (int) ($counts['published'] ?? 0),
                'scheduled' => (int) ($counts['scheduled'] ?? 0), 'processing' => (int) ($counts['processing'] ?? 0),
                'attention' => (int) ($counts['failed'] ?? 0) + (int) ($counts['quarantined'] ?? 0),
            ],
            'plan' => ['monthly_credits' => $entitlements->plan()->monthly_credits, 'daily_video_limit' => $entitlements->plan()->daily_video_limit, 'used_today' => $entitlements->videosCreatedSince(now()->startOfDay())],
            'usage' => $usage->currentMonth(),
            'automation' => ['enabled' => $settings->enabled, 'paused_reason' => $settings->paused_reason, 'daily_video_target' => $settings->daily_video_target],
            'recent' => VideoProject::query()->with(['channel:id,title', 'stages'])->latest()->limit(6)->get()->map(ProjectController::row(...)),
            'setup' => [
                'channel' => $channels > 0,
                'ai' => TenantAiSetting::query()->where('is_enabled', true)->exists() || filled(config('services.ai.openai')),
                'voice' => VoiceProfile::query()->exists(), 'automation' => $settings->enabled,
            ],
        ]);
    }
}
