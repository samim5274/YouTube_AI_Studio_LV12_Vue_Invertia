<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Exceptions\DomainException;
use App\Exceptions\ProviderException;
use App\Models\Niche;
use App\Models\PublishingSchedule;
use App\Models\VoiceProfile;
use App\Models\YoutubeChannel;
use App\Services\AuditLogger;
use App\Services\Billing\EntitlementService;
use App\Services\Youtube\ChannelService;
use App\Services\Youtube\GoogleOAuth;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class ChannelController extends Controller
{
    public function index(EntitlementService $entitlements, GoogleOAuth $oauth): Response
    {
        return Inertia::render('Channels/Index', [
            'channels' => YoutubeChannel::query()->with('settings')->orderBy('title')->get()->map(fn (YoutubeChannel $c): array => [
                ...self::data($c), 'automation_enabled' => $c->settings->automation_enabled ?? false,
            ]),
            'limit' => $entitlements->plan()->max_channels, 'configured' => $oauth->isConfigured(),
        ]);
    }

    public function connect(Request $request, GoogleOAuth $oauth): HttpResponse
    {
        return Inertia::location($oauth->authorizationUrl($request));
    }

    public function callback(Request $request, ChannelService $channels): RedirectResponse
    {
        try {
            $channel = $channels->connect($request, $request->user());
        } catch (DomainException|ProviderException $e) {
            // back() would return to Google here.
            return redirect()->route('channels.index')->with('error', $e->getMessage());
        }

        return redirect()->route('channels.show', $channel)->with('success', "{$channel->title} is connected.");
    }

    public function show(YoutubeChannel $channel): Response
    {
        return Inertia::render('Channels/Show', [
            'channel' => self::data($channel),
            'settings' => $channel->settings?->only(['language', 'timezone', 'privacy', 'category_id', 'made_for_kids', 'automation_enabled', 'visual_mode', 'visual_style', 'burn_subtitles', 'voice_profile_id']),
            'schedules' => $channel->schedules()->orderBy('time')->get(['format', 'day_of_week', 'time', 'is_active']),
            'nicheIds' => $channel->channelNiches()->pluck('niche_id'),
            'niches' => Niche::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'voices' => VoiceProfile::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function update(Request $request, YoutubeChannel $channel, ChannelService $channels, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'language' => ['required', 'string', 'regex:/^[a-z]{2}$/'], 'timezone' => ['required', 'timezone'], 'privacy' => ['required', 'in:public,unlisted,private'],
            'category_id' => ['required', 'regex:/^\d{1,3}$/'], 'made_for_kids' => ['required', 'boolean'], 'automation_enabled' => ['required', 'boolean'],
            'visual_mode' => ['required', 'in:image,video'], 'visual_style' => ['nullable', 'string', 'max:200'], 'burn_subtitles' => ['required', 'boolean'],
            'voice_profile_id' => ['nullable', 'uuid'],
            'niche_ids' => ['array', 'max:50'], 'niche_ids.*' => ['uuid'],
            'schedules' => ['array', 'max:30'], 'schedules.*.format' => ['required', 'in:long,short'], 'schedules.*.day_of_week' => ['nullable', 'integer', 'between:0,6'],
            'schedules.*.time' => ['required', 'date_format:H:i'], 'schedules.*.is_active' => ['required', 'boolean'],
        ]);
        // Scoped lookup: a voice from another workspace is a 404.
        $voice = isset($data['voice_profile_id']) ? VoiceProfile::query()->findOrFail($data['voice_profile_id'])->id : null;

        DB::transaction(function () use ($channel, $channels, $data, $voice): void {
            $channel->settings()->updateOrCreate([], [...collect($data)->except(['niche_ids', 'schedules'])->all(), 'voice_profile_id' => $voice]);
            $channels->syncNiches($channel, $data['niche_ids'] ?? []);
            PublishingSchedule::query()->where('youtube_channel_id', $channel->id)->delete();
            foreach ($data['schedules'] ?? [] as $schedule) {
                $channel->schedules()->create(collect($schedule)->only(['format', 'day_of_week', 'time', 'is_active'])->all());
            }
        });
        $audit->record('channel.updated', 'youtube_channel', $channel->id);

        return back()->with('success', 'Channel settings saved.');
    }

    public function destroy(YoutubeChannel $channel, ChannelService $channels): RedirectResponse
    {
        $channels->disconnect($channel);

        return redirect()->route('channels.index')->with('success', 'Channel disconnected.');
    }

    /** @return array<string, mixed> */
    public static function data(YoutubeChannel $c): array
    {
        return ['id' => $c->id, 'youtube_id' => $c->youtube_channel_id, 'title' => $c->title, 'thumbnail_url' => $c->thumbnail_url, 'status' => $c->status, 'last_error' => $c->last_error];
    }
}
