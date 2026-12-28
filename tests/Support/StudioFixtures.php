<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Enums\TenantRole;
use App\Models\AiProvider;
use App\Models\ContentTopic;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\TenantMember;
use App\Models\TopicResearch;
use App\Models\User;
use App\Models\VideoAsset;
use App\Models\VideoProject;
use App\Models\VideoScene;
use App\Models\VoiceProfile;
use App\Models\YoutubeChannel;
use App\Services\ApiTokenService;
use App\Services\Billing\SubscriptionService;
use App\Services\Production\ScriptService;
use App\Services\Safety\SafetyGate;
use App\Services\Tenancy\TenantStorageService;
use App\Services\Tenancy\WorkspaceService;
use App\Tenancy\TenantContext;
use Closure;
use Database\Seeders\PlatformSeeder;

trait StudioFixtures
{
    protected function workspace(string $plan = 'pro', string $name = 'Studio'): Tenant
    {
        if (SubscriptionPlan::query()->doesntExist()) {
            $this->seed(PlatformSeeder::class);
            AiProvider::query()->update(['commercial_use_confirmed_at' => now()]);
        }
        $tenant = app(WorkspaceService::class)->create(User::factory()->create(), $name);
        $this->as($tenant, fn () => app(SubscriptionService::class)->subscribe(SubscriptionPlan::query()->where('code', $plan)->firstOrFail(), 'monthly'));

        return $tenant->refresh();
    }

    protected function as(Tenant $tenant, Closure $callback): mixed
    {
        return app(TenantContext::class)->run($tenant, $callback);
    }

    protected function member(Tenant $tenant, TenantRole $role): User
    {
        $user = User::factory()->create();
        TenantMember::query()->create(['tenant_id' => $tenant->id, 'user_id' => $user->id, 'role' => $role]);
        $user->forceFill(['current_tenant_id' => $tenant->id])->save();

        return $user;
    }

    protected function channel(Tenant $tenant, string $youtubeId = 'UC_one'): YoutubeChannel
    {
        return $this->as($tenant, function () use ($youtubeId): YoutubeChannel {
            $channel = YoutubeChannel::query()->create(['youtube_channel_id' => $youtubeId, 'title' => 'Channel '.$youtubeId]);
            $channel->token()->create(['access_token' => 'ya29.access', 'refresh_token' => '1//refresh', 'expires_at' => now()->addHour(), 'scopes' => []]);
            $voice = VoiceProfile::query()->create(['name' => 'Voice', 'provider' => 'elevenlabs', 'voice_id' => 'voice123', 'is_default' => true]);
            $channel->settings()->create(['voice_profile_id' => $voice->id]);

            return $channel->refresh()->load('settings');
        });
    }

    protected function project(Tenant $tenant, ?YoutubeChannel $channel = null, array $attributes = []): VideoProject
    {
        $channel ??= $this->channel($tenant, 'UC_'.fake()->unique()->lexify('????????'));

        return $this->as($tenant, fn (): VideoProject => VideoProject::query()->create([
            'youtube_channel_id' => $channel->id, 'title' => 'Project '.$tenant->name, 'format' => 'short', 'target_duration_seconds' => 30, ...$attributes,
        ])->refresh());
    }

    /** A project with real stored files whose safety checks have not run yet. */
    protected function finishedProject(Tenant $tenant, ?YoutubeChannel $channel = null, array $attributes = []): VideoProject
    {
        $project = $this->project($tenant, $channel, $attributes);

        return $this->as($tenant, function () use ($project): VideoProject {
            $topic = ContentTopic::query()->create(['youtube_channel_id' => $project->youtube_channel_id, 'title' => 'Tides', 'topic_hash' => hash('sha256', $project->id), 'status' => 'used']);
            $research = TopicResearch::query()->create(['content_topic_id' => $topic->id, 'summary' => 'About tides', 'key_facts' => []]);
            $research->sources()->create(['url' => 'https://example.org/tides', 'is_valid' => true]);
            $project->update(['content_topic_id' => $topic->id]);
            $script = app(ScriptService::class)->addVersion($project, 'Tides', [['narration' => 'The moon pulls the sea.', 'visual_prompt' => 'Sea'], ['narration' => 'Tides rise twice a day.', 'visual_prompt' => 'Beach']], [['claim' => 'The moon causes tides', 'source_url' => 'https://example.org/tides']]);

            $asset = fn (string $kind, array $extra = []) => $this->storedAsset($project, $kind, $extra);
            foreach ($script->scenes as $i => $scene) {
                VideoScene::query()->create(['video_project_id' => $project->id, 'script_version_id' => $script->id, 'position' => $i, ...$scene, 'duration_ms' => 1500, 'voice_asset_id' => $asset('voice')->id, 'visual_asset_id' => $asset('image')->id]);
            }
            $asset('render', ['metadata' => ['script_version_id' => $script->id, 'expected_ms' => 3000]]);
            $asset('thumbnail');
            $project->metadata()->create(['title' => 'How tides work', 'description' => 'A short explanation of how tides work on Earth.', 'tags' => ['tides'], 'category_id' => '27']);

            return $project->refresh();
        });
    }

    protected function storedAsset(VideoProject $project, string $kind, array $extra = []): VideoAsset
    {
        $path = tempnam(sys_get_temp_dir(), 'asset');
        file_put_contents($path, random_bytes(600));
        $asset = $project->assets()->create([...app(TenantStorageService::class)->putLocalFile($path, 'projects/'.$project->id, 'bin', 'application/octet-stream'), 'kind' => $kind, 'source' => 'ai', 'provider' => 'openai', 'model' => 'm', 'metadata' => ['mode' => 'platform'], ...$extra]);
        $asset->license()->create(['license_type' => 'provider_terms', 'source_reference' => 'openai/m', 'commercial_use' => true]);
        unlink($path);

        return $asset;
    }

    /** Marks every safety check as passed for the project's current content. */
    protected function passChecks(VideoProject $project): void
    {
        $gate = app(SafetyGate::class);
        $fingerprint = (new \ReflectionMethod($gate, 'fingerprint'))->invoke($gate, $project);
        foreach (['qualityChecks' => ['media_integrity', 'metadata_quality'], 'copyrightChecks' => ['asset_provenance', 'license_terms'], 'reviews' => ['script_originality', 'factual_claims', 'youtube_policy', 'ai_disclosure']] as $relation => $checks) {
            foreach ($checks as $check) {
                $project->{$relation}()->updateOrCreate(['check' => $check], ['result' => 'passed', 'fingerprint' => $fingerprint]);
            }
        }
    }

    /** @param list<string>|null $scopes */
    protected function apiToken(Tenant $tenant, ?array $scopes = null, ?User $user = null): string
    {
        return $this->as($tenant, fn (): string => app(ApiTokenService::class)->issue($user ?? $tenant->owner, 'Test client', $scopes ?? array_keys(ApiTokenService::SCOPES), 30)['token']);
    }
}
