<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Exceptions\DomainException;
use App\Exceptions\ProviderException;
use App\Models\AiProvider;
use App\Models\TenantAiSetting;
use App\Services\AuditLogger;
use App\Services\Billing\EntitlementService;
use Illuminate\Http\Client\ConnectionException;
use SensitiveParameter;

final class ProviderSettingsService
{
    public function __construct(private readonly ProviderManager $providers, private readonly EntitlementService $entitlements, private readonly AuditLogger $audit) {}

    /** @param array<string, string> $models */
    public function save(AiProvider $provider, string $mode, #[SensitiveParameter] ?string $apiKey, bool $enabled, int $priority, array $models, bool $commercialUse): TenantAiSetting
    {
        if (! $this->entitlements->allowsProvider($provider->code)) {
            throw new DomainException('Your plan does not include this provider.', 'provider_not_in_plan');
        }
        $setting = TenantAiSetting::query()->firstOrNew(['provider_id' => $provider->id]);
        $rotated = filled($apiKey);
        if ($mode === 'byok' && ! $rotated && blank($setting->credentials)) {
            throw new DomainException('Enter your API key to use your own account.', 'api_key_required');
        }
        $setting->fill(['mode' => $mode, 'is_enabled' => $enabled, 'priority' => $priority, 'models' => $models]);
        if ($rotated || ! $commercialUse) {
            $setting->commercial_use_confirmed_at = null;
        }
        if ($commercialUse && $mode === 'byok') {
            $setting->commercial_use_confirmed_at ??= now();
        }
        if ($rotated) {
            $setting->fill(['credentials' => $apiKey, 'key_last4' => substr((string) $apiKey, -4), 'rotated_at' => now(), 'test_status' => null, 'last_tested_at' => null]);
        }
        if ($mode === 'platform') {
            // Do not keep a customer key that is no longer in use.
            $setting->fill(['credentials' => null, 'key_last4' => null, 'test_status' => null, 'commercial_use_confirmed_at' => null]);
        }
        $setting->save();
        $this->audit->record($rotated ? 'provider.key_rotated' : 'provider.updated', 'ai_provider', $provider->id, ['provider' => $provider->code, 'mode' => $mode, 'enabled' => $enabled]);

        return $setting;
    }

    /** Tests the stored key. Returns null on success, or a message that is safe to show. */
    public function test(TenantAiSetting $setting): ?string
    {
        $provider = $setting->provider;
        $key = $setting->mode === 'byok' ? $setting->credentials : config('services.ai.'.$provider->code);
        $error = blank($key) ? 'No API key is configured.' : null;
        if ($error === null) {
            try {
                $this->providers->adapter($provider->code)->testConnection((string) $key);
            } catch (ProviderException $e) {
                $error = $e->errorCode === 'invalid_credentials' ? 'The provider rejected this API key.' : $e->getMessage();
            } catch (ConnectionException) {
                $error = 'The provider could not be reached.';
            }
        }
        $setting->update(['test_status' => $error === null ? 'ok' : 'failed', 'last_tested_at' => now()]);

        return $error;
    }
}
