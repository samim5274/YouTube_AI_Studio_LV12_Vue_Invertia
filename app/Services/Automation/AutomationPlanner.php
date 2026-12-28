<?php

declare(strict_types=1);

namespace App\Services\Automation;

use App\Enums\Stage;
use App\Exceptions\DomainException;
use App\Models\AutomationRun;
use App\Models\AutomationSetting;
use App\Models\ChannelNiche;
use App\Models\YoutubeChannel;
use App\Services\AuditLogger;
use App\Services\Billing\CreditService;
use App\Services\Billing\EntitlementService;
use App\Services\Production\PipelineOrchestrator;
use App\Services\Production\ProjectService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** Creates today's videos for the current workspace. Each daily slot is claimed once. */
final class AutomationPlanner
{
    public function __construct(
        private readonly EntitlementService $entitlements,
        private readonly CreditService $credits,
        private readonly ProjectService $projects,
        private readonly PipelineOrchestrator $orchestrator,
        private readonly AuditLogger $audit,
    ) {}

    public function settings(): AutomationSetting
    {
        return AutomationSetting::query()->firstOrCreate([])->refresh();
    }

    /** @param array<string, mixed> $data */
    public function configure(array $data): AutomationSetting
    {
        $settings = $this->settings();
        $settings->fill($data);
        if ($settings->long_form_target + $settings->shorts_target !== (int) $settings->daily_video_target) {
            throw new DomainException('Long-form and Shorts targets must add up to the daily target.', 'invalid_targets');
        }
        if ($settings->daily_video_target > $this->entitlements->plan()->daily_video_limit) {
            throw new DomainException('Your plan allows '.$this->entitlements->plan()->daily_video_limit.' videos per day.', 'daily_limit');
        }
        if ($settings->enabled && $settings->isDirty('enabled')) {
            $this->entitlements->assertUsable();
            $settings->paused_reason = null;
        }
        $changes = array_keys($settings->getDirty());
        $settings->save();
        $this->audit->record('automation.configured', 'automation_setting', $settings->id, ['changed' => $changes, 'enabled' => $settings->enabled]);

        return $settings;
    }

    public function setEnabled(bool $enabled): AutomationSetting
    {
        return $this->configure(['enabled' => $enabled]);
    }

    /** @return int Number of videos started */
    public function run(): int
    {
        $settings = $this->settings();
        if (! $settings->enabled || $settings->paused_reason !== null || ! $this->entitlements->isUsable()) {
            return 0;
        }
        $channels = YoutubeChannel::query()->with(['settings', 'schedules'])->where('status', 'connected')
            ->whereHas('settings', fn ($q) => $q->where('automation_enabled', true))->orderBy('id')->get();
        if ($channels->isEmpty()) {
            return 0;
        }

        $today = CarbonImmutable::now($settings->timezone);
        $slots = [];
        for ($i = 1; $i <= max($settings->long_form_target, $settings->shorts_target); $i++) {
            if ($i <= $settings->long_form_target) {
                $slots[] = ['long', $i];
            }
            if ($i <= $settings->shorts_target) {
                $slots[] = ['short', $i];
            }
        }

        $started = 0;
        foreach ($slots as $index => [$format, $number]) {
            $started += (int) $this->fill($settings, $channels, $today, $format, $number, $index);
        }

        return $started;
    }

    /** @param Collection<int, YoutubeChannel> $channels */
    private function fill(AutomationSetting $settings, Collection $channels, CarbonImmutable $today, string $format, int $number, int $index): bool
    {
        /** @var YoutubeChannel $channel */
        $channel = $channels[$index % $channels->count()];
        // createOrFirst leans on the unique key, so overlapping runs cannot double-book a slot.
        $run = AutomationRun::query()->createOrFirst(
            ['run_date' => $today->toDateString(), 'slot' => "{$format}-{$number}"],
            ['youtube_channel_id' => $channel->id, 'status' => 'planned'],
        );
        if (! $run->wasRecentlyCreated) {
            return false;
        }

        try {
            if ($this->credits->balance() <= 0) {
                throw new DomainException('No credits are left.', 'insufficient_credits');
            }
            $project = $this->projects->create($channel, $format, $this->nextNiche($channel)?->niche, autoPublish: $settings->auto_publish, publishAt: $this->publishTime($channel, $format, $number));
            $run->update(['video_project_id' => $project->id, 'status' => 'started']);
            $this->orchestrator->start($project, Stage::Research);
        } catch (DomainException $e) {
            $run->update(['status' => 'skipped', 'note' => $e->getMessage()]);

            return false;
        }

        return true;
    }

    /** Least recently used niche first, so every niche gets its turn. */
    private function nextNiche(YoutubeChannel $channel): ?ChannelNiche
    {
        $next = $channel->channelNiches()->with('niche')->whereHas('niche', fn ($q) => $q->where('is_active', true))
            ->orderByRaw('last_used_at is not null')->orderBy('last_used_at')->orderBy('id')->first();
        $next?->update(['last_used_at' => now()]);

        return $next;
    }

    /** The slot's scheduled time today, or tomorrow when it is too close. Null means as soon as ready. */
    private function publishTime(YoutubeChannel $channel, string $format, int $number): ?CarbonImmutable
    {
        $local = CarbonImmutable::now($channel->settings->timezone);
        foreach ([$local, $local->addDay()] as $day) {
            $times = $channel->schedules->where('is_active', true)->where('format', $format)
                ->filter(fn ($s): bool => $s->day_of_week === null || (int) $s->day_of_week === $day->dayOfWeek)->sortBy('time')->values();
            if ($times->isEmpty()) {
                continue;
            }
            $at = $day->setTimeFromTimeString($times[($number - 1) % $times->count()]->time);
            if ($at->isAfter($local->addHours(2))) {
                return $at->utc();
            }
        }

        return null;
    }
}
