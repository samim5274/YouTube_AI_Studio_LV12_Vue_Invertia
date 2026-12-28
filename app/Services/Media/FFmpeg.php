<?php

declare(strict_types=1);

namespace App\Services\Media;

use Closure;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Support\Facades\Process;
use RuntimeException;

/** Runs FFmpeg with argument arrays only; nothing passes through a shell. */
class FFmpeg
{
    /**
     * @param  list<string>  $arguments
     * @param  (Closure(): void)|null  $heartbeat
     */
    public function run(array $arguments, string $directory, int $timeout = 1800, ?Closure $heartbeat = null): void
    {
        $result = $this->process([(string) config('automation.ffmpeg'), '-hide_banner', '-nostdin', '-y', '-loglevel', 'error', '-stats', ...$arguments], $directory, $timeout, $heartbeat);
        if ($result->failed()) {
            throw new RuntimeException('FFmpeg failed: '.mb_substr(trim($result->errorOutput()), -600));
        }
    }

    /** @return array{duration_ms: int, width: int|null, height: int|null, has_video: bool, has_audio: bool} */
    public function probe(string $path): array
    {
        $result = $this->process([(string) config('automation.ffprobe'), '-v', 'error', '-show_entries', 'format=duration:stream=codec_type,width,height', '-of', 'json', $path], dirname($path), 60);
        $data = json_decode($result->output(), true);
        if ($result->failed() || ! is_array($data)) {
            throw new RuntimeException('The media file could not be read.');
        }
        $streams = collect($data['streams'] ?? []);
        $video = $streams->firstWhere('codec_type', 'video');

        return [
            'duration_ms' => (int) round(((float) ($data['format']['duration'] ?? 0)) * 1000),
            'width' => $video['width'] ?? null, 'height' => $video['height'] ?? null,
            'has_video' => $video !== null, 'has_audio' => $streams->contains('codec_type', 'audio'),
        ];
    }

    /** Decodes the whole file. Returns decoder errors, or null when it is clean. */
    public function decodeErrors(string $path, ?Closure $heartbeat = null): ?string
    {
        $result = $this->process([(string) config('automation.ffmpeg'), '-hide_banner', '-nostdin', '-v', 'error', '-xerror', '-i', $path, '-f', 'null', '-'], dirname($path), 1800, $heartbeat);
        $errors = trim($result->errorOutput());

        return $result->successful() && $errors === '' ? null : mb_substr($errors ?: 'Decoding failed.', 0, 300);
    }

    /** @param list<string> $command */
    private function process(array $command, string $directory, int $timeout, ?Closure $heartbeat = null): ProcessResult
    {
        $last = time();

        return Process::path($directory)->timeout($timeout)->run($command, function () use (&$last, $heartbeat): void {
            if ($heartbeat !== null && time() - $last >= 15) {
                $last = time();
                $heartbeat();
            }
        });
    }
}
