<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Exceptions\DomainException;
use App\Exceptions\ProviderException;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\AiUsageLog;
use App\Models\TenantAiSetting;
use App\Services\Ai\Contracts\Provider;
use App\Services\Ai\Data\ProviderCandidate;
use App\Services\Ai\Providers\ElevenLabsProvider;
use App\Services\Ai\Providers\OpenAiProvider;
use App\Services\Ai\Providers\ReplicateProvider;
use App\Services\Billing\EntitlementService;
use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;

/** Picks credentials and model for a capability, runs the call, falls back and meters usage. */
final class ProviderManager
{
    /** @var array<string, class-string<Provider>> */
    private const ADAPTERS = ['openai' => OpenAiProvider::class, 'elevenlabs' => ElevenLabsProvider::class, 'replicate' => ReplicateProvider::class];

    public function __construct(private readonly EntitlementService $entitlements, private readonly TenantContext $context) {}

    public function adapter(string $code): Provider
    {
        return app(self::ADAPTERS[$code] ?? throw new ProviderException('No adapter exists for this provider.', 'unknown_provider'));
    }

    /**
     * Usable providers in priority order. All share the first one's billing mode:
     * a failing customer key never silently moves the work onto platform credits.
     *
     * @return list<ProviderCandidate>
     */
    public function candidates(string $capability, ?string $onlyProvider = null): array
    {
        $settings = TenantAiSetting::query()->get()->keyBy('provider_id');
        $providers = AiProvider::query()->where('is_active', true)
            ->when($onlyProvider, fn ($q) => $q->where('code', $onlyProvider))
            ->with(['models' => fn ($q) => $q->where('capability', $capability)->where('is_active', true)->orderByDesc('is_default')])
            ->orderBy('code')->get()->sortBy(fn (AiProvider $p): int => $settings->get($p->id)->priority ?? 50);

        $candidates = [];
        foreach ($providers as $provider) {
            $setting = $settings->get($provider->id);
            if ($provider->models->isEmpty() || ! isset(self::ADAPTERS[$provider->code]) || $setting?->is_enabled === false || ! $this->entitlements->allowsProvider($provider->code)) {
                continue;
            }
            $mode = $setting->mode ?? 'platform';
            $key = $mode === 'byok' ? $setting->credentials : config('services.ai.'.$provider->code);
            if (blank($key)) {
                continue;
            }
            /** @var AiModel $model */
            $model = $provider->models->firstWhere('code', $setting?->models[$capability] ?? null) ?? $provider->models->first();
            $candidates[] = new ProviderCandidate($provider->code, $model, $mode, (string) $key);
        }

        return array_values(array_filter($candidates, fn (ProviderCandidate $c): bool => $c->mode === $candidates[0]->mode));
    }

    /** Whether the next call for this capability would be paid for with platform credits. */
    public function usesPlatformCredits(string $capability): bool
    {
        return ($this->candidates($capability)[0] ?? null)?->isPlatformManaged() ?? true;
    }

    /**
     * @template T of object
     *
     * @param  Closure(Provider, ProviderCandidate): T  $call
     * @return array{0: T, 1: ProviderCandidate}
     */
    public function run(string $capability, Closure $call, ?string $projectId = null, ?string $onlyProvider = null): array
    {
        $candidates = $this->candidates($capability, $onlyProvider);
        if ($candidates === []) {
            throw new DomainException("No {$capability} provider is configured. Add an API key in Settings, AI providers.", 'provider_not_configured');
        }

        $last = null;
        foreach ($candidates as $candidate) {
            $cooldown = $this->context->cacheKey('provider-cooldown:'.$candidate->provider);
            if (Cache::has($cooldown)) {
                $last ??= new ProviderException('The provider is rate limited.', 'rate_limited', true, 60);

                continue;
            }

            $started = hrtime(true);
            try {
                $result = $call($this->adapter($candidate->provider), $candidate);
                $this->log($capability, $candidate, $projectId, $started, $result->inputUnits ?? 0, $result->outputUnits ?? 0);

                return [$result, $candidate];
            } catch (ConnectionException) {
                $last = new ProviderException('The provider could not be reached.', 'connection_failed', true);
            } catch (ProviderException $e) {
                $last = $e;
            }
            $this->log($capability, $candidate, $projectId, $started, error: $last->errorCode);
            if ($last->errorCode === 'rate_limited') {
                Cache::put($cooldown, true, $last->retryAfter ?? 30);
            }
            // A refusal is an answer, not an outage: do not shop the prompt around.
            if ($last->errorCode === 'refused') {
                throw $last;
            }
        }

        throw $last;
    }

    private function log(string $capability, ProviderCandidate $candidate, ?string $projectId, int $started, int $input = 0, int $output = 0, ?string $error = null): void
    {
        AiUsageLog::query()->create([
            'video_project_id' => $projectId, 'provider' => $candidate->provider, 'model' => $candidate->model->code, 'capability' => $capability,
            'mode' => $candidate->mode, 'input_units' => $input, 'output_units' => $output, 'cost_micros' => $this->cost($candidate->model, $input, $output),
            'success' => $error === null, 'error_code' => $error, 'latency_ms' => intdiv(hrtime(true) - $started, 1_000_000), 'created_at' => now(),
        ]);
    }

    private function cost(AiModel $model, int $input, int $output): int
    {
        $divisor = match ($model->price_unit) {
            'token' => 1_000_000,
            'character' => 1_000,
            default => 1,
        };

        return intdiv($input * (int) $model->input_price_micros + $output * (int) $model->output_price_micros, $divisor);
    }
}
