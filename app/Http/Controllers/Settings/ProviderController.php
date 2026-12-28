<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\AiModel;
use App\Models\AiPromptTemplate;
use App\Models\AiProvider;
use App\Models\TenantAiSetting;
use App\Models\VoiceProfile;
use App\Services\Ai\ProviderSettingsService;
use App\Services\Billing\EntitlementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ProviderController extends Controller
{
    private const STYLE_KEYS = ['topics', 'research', 'script', 'metadata'];

    public function index(EntitlementService $entitlements): Response
    {
        $settings = TenantAiSetting::query()->get()->keyBy('provider_id');

        return Inertia::render('Settings/Providers', [
            'providers' => AiProvider::query()->where('is_active', true)->with(['models' => fn ($q) => $q->where('is_active', true)])->orderBy('name')->get()->map(function (AiProvider $p) use ($settings, $entitlements): array {
                $s = $settings->get($p->id);

                // Only the last four characters of a key ever leave the server.
                return [
                    'id' => $p->id, 'code' => $p->code, 'name' => $p->name, 'allowed' => $entitlements->allowsProvider($p->code), 'platform_available' => filled(config('services.ai.'.$p->code)),
                    'mode' => $s->mode ?? 'platform', 'enabled' => $s->is_enabled ?? true, 'priority' => $s->priority ?? 50, 'key_last4' => $s?->key_last4, 'models' => (object) ($s->models ?? []),
                    'commercial_use' => $s?->commercial_use_confirmed_at !== null, 'test_status' => $s?->test_status, 'last_tested_at' => $s?->last_tested_at?->toIso8601String(),
                    'available_models' => $p->models->map(fn (AiModel $m): array => $m->only(['code', 'capability', 'is_default']))->values(),
                ];
            }),
            'voices' => VoiceProfile::query()->orderBy('name')->get(['id', 'name', 'provider', 'voice_id', 'language', 'is_default']),
            'styles' => (object) AiPromptTemplate::query()->pluck('instructions', 'key')->all(),
        ]);
    }

    public function update(Request $request, AiProvider $provider, ProviderSettingsService $service): RedirectResponse
    {
        $data = $request->validate([
            'mode' => ['required', 'in:platform,byok'], 'api_key' => ['nullable', 'string', 'min:10', 'max:300'], 'enabled' => ['required', 'boolean'], 'priority' => ['required', 'integer', 'between:1,99'],
            'commercial_use' => ['required', 'boolean'], 'models' => ['array:text,speech,image,video'], 'models.*' => ['string', Rule::exists('ai_models', 'code')->where('provider_id', $provider->id)],
        ]);
        $service->save($provider, $data['mode'], $data['api_key'] ?? null, (bool) $data['enabled'], (int) $data['priority'], $data['models'] ?? [], (bool) $data['commercial_use']);

        return back()->with('success', "{$provider->name} settings saved.");
    }

    public function test(AiProvider $provider, ProviderSettingsService $service): RedirectResponse
    {
        $error = $service->test(TenantAiSetting::query()->with('provider')->firstOrCreate(['provider_id' => $provider->id]));

        return $error === null ? back()->with('success', "{$provider->name} is working.") : back()->with('error', $error);
    }

    public function storeVoice(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'], 'provider' => ['required', Rule::in(['elevenlabs'])], 'voice_id' => ['required', 'regex:/^[A-Za-z0-9]{1,64}$/'], 'language' => ['required', 'regex:/^[a-z]{2}$/'], 'is_default' => ['required', 'boolean'],
        ]);
        if ($data['is_default'] || VoiceProfile::query()->doesntExist()) {
            VoiceProfile::query()->update(['is_default' => false]);
            $data['is_default'] = true;
        }
        VoiceProfile::query()->create($data);

        return back()->with('success', 'Voice added.');
    }

    public function destroyVoice(VoiceProfile $voice): RedirectResponse
    {
        $voice->delete();

        return back()->with('success', 'Voice removed.');
    }

    public function styles(Request $request): RedirectResponse
    {
        $data = $request->validate(['styles' => ['required', 'array:'.implode(',', self::STYLE_KEYS)], 'styles.*' => ['nullable', 'string', 'max:2000']]);
        foreach ($data['styles'] as $key => $text) {
            blank($text) ? AiPromptTemplate::query()->where('key', $key)->delete() : AiPromptTemplate::query()->updateOrCreate(['key' => $key], ['instructions' => $text, 'is_active' => true]);
        }

        return back()->with('success', 'Style notes saved.');
    }
}
