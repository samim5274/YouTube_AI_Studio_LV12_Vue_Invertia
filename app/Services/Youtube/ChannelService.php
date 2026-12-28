<?php

declare(strict_types=1);

namespace App\Services\Youtube;

use App\Exceptions\DomainException;
use App\Models\ChannelNiche;
use App\Models\Niche;
use App\Models\Tenant;
use App\Models\User;
use App\Models\YoutubeChannel;
use App\Services\AuditLogger;
use App\Services\Billing\EntitlementService;
use App\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class ChannelService
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly GoogleOAuth $oauth,
        private readonly YoutubeClient $youtube,
        private readonly EntitlementService $entitlements,
        private readonly AuditLogger $audit,
    ) {}

    public function connect(Request $request, User $user): YoutubeChannel
    {
        $token = $this->oauth->exchange($request);
        $remote = $this->youtube->ownChannel($token['access_token']);

        // Serialise by YouTube channel, so two workspaces cannot claim it together.
        return Cache::lock('youtube-connect:'.$remote['id'], 30)->block(10, fn (): YoutubeChannel => DB::transaction(function () use ($token, $remote, $user): YoutubeChannel {
            Tenant::query()->whereKey($this->context->id())->lockForUpdate()->first();
            $elsewhere = $this->context->runAsPlatform(fn (): bool => YoutubeChannel::query()->where('youtube_channel_id', $remote['id'])
                ->where('tenant_id', '!=', $this->context->id())->where('status', '!=', 'disconnected')->exists());
            if ($elsewhere) {
                throw new DomainException('This YouTube channel is already connected to another workspace.', 'channel_in_use');
            }

            $channel = YoutubeChannel::query()->withTrashed()->where('youtube_channel_id', $remote['id'])->first();
            if ($channel === null || $channel->trashed() || $channel->status === 'disconnected') {
                $this->entitlements->assertCanAddChannel();
            }
            $channel ??= new YoutubeChannel(['youtube_channel_id' => $remote['id']]);
            $channel->fill(['title' => $remote['title'], 'thumbnail_url' => $remote['thumbnail'], 'status' => 'connected', 'last_error' => null, 'connected_by' => $user->id]);
            $channel->deleted_at = null;
            $channel->save();
            $channel->token()->updateOrCreate([], [
                'access_token' => $token['access_token'], 'refresh_token' => $token['refresh_token'],
                'expires_at' => now()->addSeconds((int) $token['expires_in']), 'scopes' => explode(' ', $token['scope']),
            ]);
            if ($channel->settings()->doesntExist()) {
                $channel->settings()->create(['language' => 'en']);
                foreach ([['long', '18:00'], ['short', '12:00'], ['short', '20:00']] as [$format, $time]) {
                    $channel->schedules()->create(['format' => $format, 'time' => $time]);
                }
            }
            $this->audit->record('channel.connected', 'youtube_channel', $channel->id, ['title' => $channel->title]);

            return $channel;
        }));
    }

    public function disconnect(YoutubeChannel $channel): void
    {
        $token = $channel->token()->first();
        if ($token !== null) {
            $this->oauth->revoke($token);
            $token->delete();
        }
        $channel->update(['status' => 'disconnected']);
        $channel->settings()->update(['automation_enabled' => false]);
        $this->audit->record('channel.disconnected', 'youtube_channel', $channel->id, ['title' => $channel->title]);
    }

    /** @param list<string> $nicheIds */
    public function syncNiches(YoutubeChannel $channel, array $nicheIds): void
    {
        // The scoped query drops IDs that belong to other workspaces.
        $valid = Niche::query()->whereIn('id', $nicheIds)->pluck('id');
        $channel->channelNiches()->whereNotIn('niche_id', $valid)->delete();
        foreach ($valid as $id) {
            ChannelNiche::query()->firstOrCreate(['youtube_channel_id' => $channel->id, 'niche_id' => $id]);
        }
    }
}
