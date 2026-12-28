<?php

declare(strict_types=1);

namespace Tests\Feature\Youtube;

use App\Models\Tenant;
use App\Models\YoutubeChannel;
use App\Services\Youtube\GoogleOAuth;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\StudioFixtures;
use Tests\TestCase;

class ConnectTest extends TestCase
{
    use RefreshDatabase, StudioFixtures;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.google' => ['client_id' => 'client', 'client_secret' => 'GOCSPX-secret']]);
        $this->tenant = $this->workspace();
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'ya29.new', 'refresh_token' => '1//new', 'expires_in' => 3600, 'scope' => implode(' ', GoogleOAuth::SCOPES)]),
            'www.googleapis.com/youtube/v3/channels*' => Http::response(['items' => [['id' => 'UC_mine', 'snippet' => ['title' => 'My channel']]]]),
        ]);
    }

    public function test_a_channel_is_connected_with_pkce_and_encrypted_tokens(): void
    {
        $state = $this->start();
        $this->get("/channels/callback?code=abc&state={$state}")->assertSessionHas('success');
        Http::assertSent(fn ($r) => ! str_contains($r->url(), 'token') || strlen($r['code_verifier']) >= 43);
        $raw = (array) DB::table('youtube_channel_tokens')->first();
        $this->assertStringNotContainsString('ya29', (string) $raw['access_token']);
        $this->assertStringNotContainsString('1//new', (string) $raw['refresh_token']);

        $channel = $this->as($this->tenant, fn () => YoutubeChannel::query()->first());
        foreach (['/channels', "/channels/{$channel->id}", '/dashboard'] as $url) {
            $page = $this->get($url)->assertOk()->content();
            foreach (['ya29', '1//new', 'GOCSPX', 'sk-platform'] as $secret) {
                $this->assertStringNotContainsString($secret, $page);
            }
        }
    }

    public function test_a_forged_reused_or_foreign_state_is_refused(): void
    {
        $this->start();
        $this->get('/channels/callback?code=abc&state=forged')->assertSessionHas('error');

        $state = $this->start();
        $this->get("/channels/callback?code=abc&state={$state}");
        $this->get("/channels/callback?code=abc&state={$state}")->assertSessionHas('error');

        $state = $this->start();
        $this->actingAs($this->workspace(name: 'Other')->owner)->get("/channels/callback?code=abc&state={$state}")->assertSessionHas('error');
        $this->assertDatabaseCount('youtube_channels', 1);
    }

    public function test_one_youtube_channel_belongs_to_one_workspace(): void
    {
        $this->channel($this->workspace(name: 'Other'), 'UC_mine');
        $state = $this->start();
        $this->get("/channels/callback?code=abc&state={$state}")->assertSessionHas('error');
        $this->as($this->tenant, fn () => $this->assertSame(0, YoutubeChannel::query()->count()));
    }

    public function test_disconnecting_deletes_the_tokens(): void
    {
        Http::fake(['oauth2.googleapis.com/revoke' => Http::response()]);
        $channel = $this->channel($this->tenant);
        $this->actingAs($this->tenant->owner)->delete("/channels/{$channel->id}")->assertRedirect('/channels');
        $this->assertDatabaseCount('youtube_channel_tokens', 0);
    }

    private function start(): string
    {
        $location = (string) $this->actingAs($this->tenant->owner)->get('/channels/connect')->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $this->assertSame('S256', $query['code_challenge_method']);

        return (string) $query['state'];
    }
}
