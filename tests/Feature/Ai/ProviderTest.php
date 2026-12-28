<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Enums\Stage;
use App\Exceptions\ProviderException;
use App\Models\AiProvider;
use App\Models\AiUsageLog;
use App\Models\Tenant;
use App\Models\TenantAiSetting;
use App\Services\Ai\Contracts\TextProvider;
use App\Services\Ai\Data\TextRequest;
use App\Services\Ai\ProviderManager;
use App\Services\Media\SafeHttpClient;
use App\Services\Production\StagePricing;
use App\Services\SecretFilter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\FakeApis;
use Tests\Support\StudioFixtures;
use Tests\TestCase;

class ProviderTest extends TestCase
{
    use FakeApis, RefreshDatabase, StudioFixtures;

    private const KEY = 'sk-customer-secret-1234';

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant = $this->workspace();
        $this->actingAs($this->tenant->owner)->withSession(['auth.password_confirmed_at' => time()]);
    }

    public function test_a_customer_key_is_encrypted_masked_and_used(): void
    {
        $this->saveKey();
        $this->assertStringNotContainsString(self::KEY, (string) DB::table('tenant_ai_settings')->value('credentials'));
        $page = $this->get('/settings/providers')->assertOk();
        $this->assertStringNotContainsString(self::KEY, $page->content());
        $page->assertInertia(fn ($p) => $p->where('providers', fn ($list) => collect($list)->firstWhere('code', 'openai')['key_last4'] === '1234'));
        $this->assertStringNotContainsString(self::KEY, (string) DB::table('audit_logs')->pluck('metadata')->implode(''));

        $this->fakeApis();
        $this->generate();
        Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'Bearer '.self::KEY));
    }

    public function test_own_keys_cost_no_credits_and_never_fall_back_to_platform_keys(): void
    {
        $project = $this->finishedProject($this->tenant);
        $cost = fn () => $this->as($this->tenant, fn () => app(StagePricing::class)->cost($project, Stage::Script));
        $this->assertSame(10, $cost());
        $this->saveKey();
        $this->assertSame(0, $cost());

        $this->fakeApis(['v1/responses' => fn () => Http::response([], 500)]);
        try {
            $this->generate();
            $this->fail('The provider error must surface.');
        } catch (ProviderException) {
            Http::assertNotSent(fn ($r) => $r->hasHeader('Authorization', 'Bearer sk-platform-openai-test'));
        }
        $this->as($this->tenant, fn () => $this->assertSame(['byok'], AiUsageLog::query()->pluck('mode')->unique()->all()));
    }

    public function test_a_connection_test_reports_a_rejected_key(): void
    {
        $this->saveKey();
        Http::fake(['api.openai.com/v1/models' => Http::response(['error' => []], 401)]);
        $id = AiProvider::query()->where('code', 'openai')->value('id');
        $this->post("/settings/providers/{$id}/test")->assertSessionHas('error', 'The provider rejected this API key.');
        $this->as($this->tenant, fn () => $this->assertSame('failed', TenantAiSetting::query()->value('test_status')));
    }

    public function test_replacing_a_key_clears_the_commercial_use_confirmation(): void
    {
        $this->saveKey(['commercial_use' => true]);
        $this->as($this->tenant, fn () => $this->assertNotNull(TenantAiSetting::query()->first()->commercial_use_confirmed_at));
        $this->saveKey(['api_key' => 'sk-another-key-9999']);
        $this->as($this->tenant, fn () => $this->assertNull(TenantAiSetting::query()->first()->commercial_use_confirmed_at));
    }

    public function test_cost_is_recorded_from_real_usage(): void
    {
        $this->fakeApis();
        $this->generate();
        // 1,000 input tokens at $1 and 500 output tokens at $5 per million.
        $this->as($this->tenant, fn () => $this->assertSame(3500, (int) AiUsageLog::query()->value('cost_micros')));
    }

    /** @return array<string, array{string}> */
    public static function blockedUrls(): array
    {
        return ['loopback' => ['http://127.0.0.1/'], 'cloud metadata' => ['http://169.254.169.254/latest/meta-data'], 'private' => ['http://10.0.0.5/'], 'ipv6' => ['http://[::1]/'], 'file' => ['file:///etc/passwd'], 'port' => ['http://93.184.215.14:6379/'], 'user info' => ['http://a@93.184.215.14/']];
    }

    #[DataProvider('blockedUrls')]
    public function test_source_checks_cannot_reach_internal_addresses(string $url): void
    {
        Http::fake();
        $this->assertThrows(fn () => app(SafeHttpClient::class)->get($url), ProviderException::class);
        Http::assertNothingSent();
    }

    public function test_a_redirect_to_an_internal_address_is_blocked(): void
    {
        Http::fake(['93.184.215.14/*' => Http::response('', 302, ['Location' => 'http://169.254.169.254/'])]);
        $this->assertThrows(fn () => app(SafeHttpClient::class)->get('http://93.184.215.14/x'), ProviderException::class);
        Http::assertSentCount(1);
    }

    public function test_secrets_are_removed_from_text_and_arrays(): void
    {
        $clean = json_encode(app(SecretFilter::class)->clean(['api_key' => 'x', 'nested' => ['refresh_token' => 'y', 'note' => 'uses sk-abcdefghijk and ya29.abc']]));
        foreach (['"x"', '"y"', 'sk-abc', 'ya29'] as $secret) {
            $this->assertStringNotContainsString($secret, (string) $clean);
        }
    }

    /** @param array<string, mixed> $data */
    private function saveKey(array $data = []): void
    {
        $id = AiProvider::query()->where('code', 'openai')->value('id');
        $this->put("/settings/providers/{$id}", ['mode' => 'byok', 'api_key' => self::KEY, 'enabled' => true, 'priority' => 10, 'commercial_use' => false, 'models' => [], ...$data])->assertSessionHas('success');
    }

    private function generate(): void
    {
        $this->as($this->tenant, fn () => app(ProviderManager::class)->run('text', fn (TextProvider $p, $c) => $p->generate($c->apiKey, $c->model->code, new TextRequest('i', 'x', 'video_metadata', ['type' => 'object']))));
    }
}
