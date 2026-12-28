<?php

declare(strict_types=1);

namespace App\Services\Youtube;

use App\Models\YoutubeChannel;
use Closure;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class YoutubeClient
{
    private const API = 'https://www.googleapis.com/youtube/v3';

    private const UPLOAD = 'https://www.googleapis.com/upload/youtube/v3';

    /** Chunks must be a multiple of 256 KiB. */
    public const CHUNK = 8 * 1024 * 1024;

    public function __construct(private readonly GoogleOAuth $oauth) {}

    /** @return array{id: string, title: string, thumbnail: string|null} */
    public function ownChannel(string $accessToken): array
    {
        $response = Http::withToken($accessToken)->timeout(30)->get(self::API.'/channels', ['part' => 'snippet', 'mine' => 'true']);
        $this->check($response);
        $item = $response->json('items.0');
        if (! is_array($item)) {
            throw new YoutubeException('This Google account has no YouTube channel.', 'no_channel');
        }

        return ['id' => $item['id'], 'title' => $item['snippet']['title'] ?? 'YouTube channel', 'thumbnail' => $item['snippet']['thumbnails']['default']['url'] ?? null];
    }

    /** @param array<string, mixed> $resource */
    public function startUpload(YoutubeChannel $channel, array $resource, int $bytes, string $mime): string
    {
        $response = $this->http($channel)->withHeaders(['X-Upload-Content-Length' => (string) $bytes, 'X-Upload-Content-Type' => $mime])
            ->post(self::UPLOAD.'/videos?uploadType=resumable&part=snippet,status', $resource);
        $this->check($response);
        $session = $response->header('Location');
        if (preg_match('#^https://([a-z0-9-]+\.)*googleapis\.com/#', $session) !== 1) {
            throw new YoutubeException('YouTube did not open an upload session.', 'no_upload_session', true);
        }

        return $session;
    }

    public function uploadState(YoutubeChannel $channel, string $session, int $bytes): UploadState
    {
        return $this->stateFrom($this->http($channel)->withHeaders(['Content-Range' => "bytes */{$bytes}", 'Content-Length' => '0'])->send('PUT', $session));
    }

    /** @param Closure(int): void $progress receives the number of bytes stored so far */
    public function uploadBytes(YoutubeChannel $channel, string $session, string $path, string $mime, int $offset, Closure $progress): UploadState
    {
        $bytes = (int) filesize($path);
        $file = fopen($path, 'rb');
        if ($file === false) {
            throw new YoutubeException('The rendered video could not be read.', 'missing_render');
        }
        try {
            while ($offset < $bytes) {
                fseek($file, $offset);
                $chunk = (string) fread($file, min(self::CHUNK, $bytes - $offset));
                $end = $offset + strlen($chunk) - 1;
                $state = $this->stateFrom($this->http($channel, 600)->withHeaders(['Content-Range' => "bytes {$offset}-{$end}/{$bytes}"])
                    ->withBody($chunk, $mime)->put($session));
                if ($state->videoId !== null || $state->gone) {
                    return $state;
                }
                if ($state->offset <= $offset) {
                    throw new YoutubeException('YouTube did not accept the upload.', 'upload_stalled', true);
                }
                $offset = $state->offset;
                $progress($offset);
            }
        } finally {
            fclose($file);
        }

        throw new YoutubeException('YouTube has not confirmed the finished upload yet.', 'upload_unconfirmed', true);
    }

    public function setThumbnail(YoutubeChannel $channel, string $videoId, string $path, string $mime): void
    {
        $this->check($this->http($channel, 120)->withBody((string) file_get_contents($path), $mime)
            ->post(self::UPLOAD.'/thumbnails/set?'.http_build_query(['videoId' => $videoId])));
    }

    /** @return array<string, mixed>|null */
    public function video(YoutubeChannel $channel, string $videoId): ?array
    {
        $response = $this->http($channel)->get(self::API.'/videos', ['part' => 'status,processingDetails', 'id' => $videoId]);
        $this->check($response);

        return $response->json('items.0');
    }

    /**
     * @param  array<string, mixed>  $status
     * @return array<string, mixed> The status YouTube applied, which can differ from the one requested
     */
    public function updateStatus(YoutubeChannel $channel, string $videoId, array $status): array
    {
        $response = $this->http($channel)->put(self::API.'/videos?part=status', ['id' => $videoId, 'status' => $status]);
        $this->check($response);

        return (array) $response->json('status');
    }

    /**
     * @param  list<string>  $metrics
     * @return list<array<string, mixed>>
     */
    public function dailyReport(YoutubeChannel $channel, array $metrics, string $from, string $to, ?string $videoId = null): array
    {
        $response = $this->http($channel)->get('https://youtubeanalytics.googleapis.com/v2/reports', array_filter([
            'ids' => 'channel==MINE', 'startDate' => $from, 'endDate' => $to, 'metrics' => implode(',', $metrics), 'dimensions' => 'day', 'sort' => 'day',
            'filters' => $videoId === null ? null : 'video=='.$videoId,
        ]));
        $this->check($response);
        $columns = array_column((array) $response->json('columnHeaders'), 'name');

        return array_map(fn (array $row): array => array_combine($columns, $row), $response->json('rows') ?? []);
    }

    private function stateFrom(Response $response): UploadState
    {
        return match (true) {
            in_array($response->status(), [200, 201], true) && is_string($response->json('id')) => new UploadState(videoId: $response->json('id')),
            $response->status() === 308 => new UploadState(offset: preg_match('/bytes=0-(\d+)/', $response->header('Range'), $m) === 1 ? (int) $m[1] + 1 : 0),
            in_array($response->status(), [404, 410], true) => new UploadState(gone: true),
            default => throw YoutubeException::fromResponse('YouTube', $response),
        };
    }

    private function http(YoutubeChannel $channel, int $timeout = 60): PendingRequest
    {
        return Http::withToken($this->oauth->accessToken($channel))->acceptJson()->connectTimeout(10)->timeout($timeout)->withOptions(['allow_redirects' => false]);
    }

    private function check(Response $response): void
    {
        if ($response->successful()) {
            return;
        }
        $reason = $response->json('error.errors.0.reason');
        if (in_array($reason, ['quotaExceeded', 'uploadLimitExceeded', 'dailyLimitExceeded'], true)) {
            throw new YoutubeException('The YouTube daily quota is used up. It resets at midnight Pacific time.', 'quota_exceeded', true, 3600);
        }
        throw YoutubeException::fromResponse('YouTube', $response);
    }
}
