<?php

declare(strict_types=1);

namespace App\Services\Tenancy;

use App\Exceptions\DomainException;
use App\Exceptions\TenantContextException;
use App\Models\VideoAsset;
use App\Services\Billing\EntitlementService;
use App\Tenancy\TenantContext;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The only way to read or write tenant files. Every path lives under tenants/{id}/. */
final class TenantStorageService
{
    public function __construct(private readonly TenantContext $context, private readonly EntitlementService $entitlements) {}

    /** Copies a local file into tenant storage and returns the asset attributes describing it. */
    public function putLocalFile(string $localPath, string $directory, string $extension, string $mime): array
    {
        $bytes = filesize($localPath);
        if ($bytes === false || $bytes === 0) {
            throw new RuntimeException('Refusing to store an empty file.');
        }
        $this->assertCapacity($bytes);

        $path = $this->path($directory, Str::uuid7()->toString().'.'.$extension);
        $stream = fopen($localPath, 'rb');
        if ($stream === false) {
            throw new RuntimeException('The file could not be opened.');
        }
        try {
            if (! $this->disk()->writeStream($path, $stream)) {
                throw new RuntimeException('The file could not be stored.');
            }
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        return [
            'disk' => $this->diskName(), 'path' => $path, 'mime' => $mime, 'bytes' => $bytes,
            'checksum' => (string) hash_file('sha256', $localPath),
        ];
    }

    public function copyToLocal(VideoAsset $asset, string $localPath): void
    {
        $this->assertOwned($asset->path);
        $source = $this->disk($asset->disk)->readStream($asset->path);
        $target = fopen($localPath, 'wb');
        if ($source === null || $target === false) {
            throw new RuntimeException('A stored file is missing or unreadable.');
        }
        stream_copy_to_stream($source, $target);
        fclose($source);
        fclose($target);

        if (! hash_equals($asset->checksum, (string) hash_file('sha256', $localPath))) {
            throw new RuntimeException('A stored file failed its integrity check.');
        }
    }

    public function download(VideoAsset $asset, bool $inline = true): StreamedResponse
    {
        $this->assertOwned($asset->path);
        $headers = ['Content-Type' => $asset->mime, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, max-age=300'];

        return $this->disk($asset->disk)->response($asset->path, basename($asset->path), $headers, $inline ? 'inline' : 'attachment');
    }

    public function usedBytes(): int
    {
        return (int) VideoAsset::query()->sum('bytes');
    }

    public function delete(VideoAsset $asset): void
    {
        $this->assertOwned($asset->path);
        $this->disk($asset->disk)->delete($asset->path);
        $asset->delete();
    }

    private function assertCapacity(int $bytes): void
    {
        $limit = $this->entitlements->plan()->storage_limit_mb * 1024 * 1024;
        if ($this->usedBytes() + $bytes > $limit) {
            throw new DomainException('Your workspace is out of storage. Delete old videos or upgrade your plan.', 'storage_limit');
        }
    }

    private function path(string $directory, string $file): string
    {
        $path = 'tenants/'.$this->context->id().'/'.trim($directory, '/').'/'.$file;
        $this->assertOwned($path);

        return $path;
    }

    private function assertOwned(string $path): void
    {
        if (! str_starts_with($path, 'tenants/'.$this->context->id().'/') || str_contains($path, '..')) {
            throw new TenantContextException('That file belongs to another workspace.');
        }
    }

    private function diskName(): string
    {
        return (string) config('automation.media_disk');
    }

    private function disk(?string $name = null): Filesystem
    {
        return Storage::disk($name ?? $this->diskName());
    }
}
