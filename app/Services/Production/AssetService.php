<?php

declare(strict_types=1);

namespace App\Services\Production;

use App\Models\AiProvider;
use App\Models\TenantAiSetting;
use App\Models\VideoAsset;
use App\Models\VideoProject;
use App\Services\Ai\Data\MediaResult;
use App\Services\Ai\Data\ProviderCandidate;
use App\Services\Tenancy\TenantStorageService;
use Closure;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/** Stores media together with a record of where it came from and what licence covers it. */
final class AssetService
{
    private const TERMS = ['openai' => 'https://openai.com/policies/', 'elevenlabs' => 'https://elevenlabs.io/terms-of-use', 'replicate' => 'https://replicate.com/terms'];

    public function __construct(private readonly TenantStorageService $storage) {}

    /** @param array<string, mixed> $metadata */
    public function storeGenerated(VideoProject $project, string $kind, string $localPath, MediaResult $result, ProviderCandidate $candidate, array $metadata = []): VideoAsset
    {
        $asset = $project->assets()->create([
            ...$this->storage->putLocalFile($localPath, 'projects/'.$project->id.'/'.$kind, $result->extension, $result->mime),
            'kind' => $kind, 'source' => 'ai', 'provider' => $candidate->provider, 'model' => $candidate->model->code,
            'metadata' => [...$metadata, 'external_id' => $result->externalId],
        ]);
        $asset->license()->create([
            'license_type' => 'provider_terms', 'source_reference' => $candidate->provider.'/'.$candidate->model->code,
            'terms_url' => self::TERMS[$candidate->provider] ?? null, 'commercial_use' => $this->commercialUseConfirmed($candidate),
        ]);

        return $asset;
    }

    /** Output built only from this project's own assets; it inherits their licences. */
    public function storeDerived(VideoProject $project, string $kind, string $localPath, string $extension, string $mime, array $metadata = []): VideoAsset
    {
        $asset = $project->assets()->create([
            ...$this->storage->putLocalFile($localPath, 'projects/'.$project->id.'/'.$kind, $extension, $mime),
            'kind' => $kind, 'source' => 'derived', 'metadata' => $metadata,
        ]);
        $asset->license()->create(['license_type' => 'derived', 'source_reference' => 'project:'.$project->id, 'commercial_use' => true]);

        return $asset;
    }

    /**
     * @template T
     *
     * @param  Closure(string): T  $callback  receives a private directory that is removed afterwards
     * @return T
     */
    public function inWorkspace(Closure $callback): mixed
    {
        $directory = storage_path('app/work/'.Str::uuid()->toString());
        File::ensureDirectoryExists($directory, 0700);
        try {
            return $callback($directory);
        } finally {
            File::deleteDirectory($directory);
        }
    }

    /** Looked up live as well, so confirming an account later also covers earlier assets. */
    public function commercialUseConfirmed(ProviderCandidate $candidate): bool
    {
        return $this->providerConfirmed($candidate->provider, $candidate->mode);
    }

    public function providerConfirmed(string $code, string $mode): bool
    {
        $provider = AiProvider::query()->where('code', $code)->first();
        if ($provider === null) {
            return false;
        }

        return $mode === 'byok'
            ? TenantAiSetting::query()->where('provider_id', $provider->id)->whereNotNull('commercial_use_confirmed_at')->exists()
            : $provider->commercial_use_confirmed_at !== null;
    }
}
